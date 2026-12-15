<?php

namespace App\Services;

use App\Models\AiUsage;
use App\Models\BotProfile;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Setting;
use App\Models\WhatsAppLine;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Motor del chatbot: toma la conversación, usa el perfil de la línea, consulta a la IA,
 * ejecuta las herramientas (guardar lead, derivar a humano, buscar en catálogo) y devuelve la respuesta.
 */
class ChatbotService
{
    /** Mensajes recientes que van completos; lo anterior va resumido. */
    public const HISTORY_LIMIT = 10;
    /** Cuántos mensajes fuera de la ventana se acumulan antes de actualizar el resumen. */
    public const SUMMARY_BATCH = 10;
    /** Largo máximo de cada mensaje del historial (transcripciones largas, textos pegados...). */
    public const MESSAGE_CHARS = 700;
    private const MAX_TOOL_ROUNDS = 5;
    public const OPEN_STATUSES = ['nuevo', 'en_proceso', 'requiere_atencion'];

    /** Archivos que el bot pidió enviar en la respuesta actual (IDs de catalog_files). */
    private array $pendingFiles = [];

    public function __construct(
        private AiClient $ai,
        private PromptBuilder $prompts,
        private MediaProcessor $media,
        private CatalogSearch $catalog,
    ) {}

    /** Busca o crea el contacto y su conversación en esa línea. */
    public function conversationFor(string $phone, ?string $name, WhatsAppLine $line, string $channel = 'whatsapp', ?int $assignTo = null): Conversation
    {
        $contact = Contact::firstOrCreate(['phone' => $phone], ['name' => $name, 'channel' => $channel]);
        if ($name && ! $contact->name) {
            $contact->update(['name' => $name]);
        }

        $existing = Conversation::where('contact_id', $contact->id)->where('whatsapp_line_id', $line->id)->first();
        if ($existing) {
            return $existing;
        }

        $personal = $contact->personalModeFor($line->id) !== null;
        // Un cliente que vuelve (o escribe a otra línea) va directo al asesor que lo atendió antes
        if (! $assignTo && ! $personal && $contact->is_client) {
            $assignTo = $this->previousAdvisor($contact, $line)?->id;
        }

        return Conversation::create([
            'contact_id' => $contact->id,
            'whatsapp_line_id' => $line->id,
            // Cliente que vuelve: lo atiende el perfil para clientes de la línea (si tiene uno)
            'bot_profile_id' => $contact->is_client && ! $personal ? $line->returning_profile_id : null,
            'bot_active' => true,
            'assigned_user_id' => $personal ? null : $assignTo,
            'is_personal' => $personal,
        ]);
    }

    /** Último asesor activo que atendió a este cliente y que puede atender esta línea. */
    public function previousAdvisor(Contact $contact, WhatsAppLine $line): ?\App\Models\User
    {
        $ids = Lead::where('contact_id', $contact->id)->whereNotNull('assigned_user_id')->latest('id')->pluck('assigned_user_id')
            ->merge(Conversation::where('contact_id', $contact->id)->whereNotNull('assigned_user_id')->latest('last_message_at')->pluck('assigned_user_id'))
            ->unique();

        foreach ($ids as $id) {
            $user = \App\Models\User::find($id);
            if ($user && $user->active && ($user->isAdmin() || in_array((int) $line->id, $user->lineIds(), true))) {
                return $user;
            }
        }

        return null;
    }

    /**
     * @param  array|null  $media  ['type' => image|audio|video|document|sticker, 'id' => media id de WhatsApp, 'mime' => ..., 'filename' => ...]
     */
    public function storeInbound(Conversation $conversation, ?string $text, ?string $waId = null, ?array $media = null): Message
    {
        $conversation->update(['last_message_at' => now(), 'last_inbound_at' => now()]);

        return $conversation->messages()->create([
            'direction' => 'in',
            'sender' => 'cliente',
            'type' => $media['type'] ?? 'text',
            'body' => (string) $text,
            'media_wa_id' => $media['id'] ?? null,
            'media_mime' => $media['mime'] ?? null,
            'media_name' => $media['filename'] ?? null,
            'wa_message_id' => $waId,
        ]);
    }

    /** Mensajes del bot de esta respuesta (texto + archivos), en orden, para enviarlos. */
    public function outgoingBatch(Message $first)
    {
        return Message::where('conversation_id', $first->conversation_id)
            ->where('id', '>=', $first->id)
            ->where('direction', 'out')->where('sender', 'bot')
            ->whereNull('status')
            ->orderBy('id')->get();
    }

    public function storeOutbound(Conversation $conversation, string $text, string $sender = 'bot', ?int $userId = null): Message
    {
        $conversation->update(['last_message_at' => now()]);

        return $conversation->messages()->create([
            'direction' => 'out',
            'sender' => $sender,
            'user_id' => $userId,
            'body' => $text,
        ]);
    }

    /**
     * Genera y guarda la respuesta del bot. Devuelve null si el bot está apagado
     * (global, en la línea o en esta conversación porque la atiende un humano).
     */
    public function reply(Conversation $conversation): ?Message
    {
        $conversation->refresh()->load('contact', 'line.profile', 'profile');
        $line = $conversation->line;

        // Números personales (familiares, conocidos): el bot no interviene
        if (! $line || $conversation->is_personal || ! $line->bot_active || ! $conversation->bot_active || Setting::get('bot_enabled', '1') !== '1') {
            return null;
        }

        $profile = $conversation->effectiveProfile();
        $fallback = $profile?->fallback_message ?: 'Disculpa, tuve un problema técnico. Un asesor te responderá en breve.';

        if (! $profile) {
            return $this->storeOutbound($conversation, $fallback, 'bot');
        }

        $contact = $conversation->contact;
        $lead = $this->openLead($conversation);

        // Solo el capítulo actual: lo anterior a una reactivación llega como nota corta, no como mensajes
        $history = $conversation->messages()->reorder()
            ->when($conversation->context_from_id, fn ($q, $id) => $q->where('id', '>', $id))
            ->orderByDesc('id')->limit(self::HISTORY_LIMIT)->get()->reverse()->values();
        $summary = $this->summarizeOlder($conversation, $history->first()?->id);

        $messages = [['role' => 'system', 'content' => $this->prompts->build($contact, $lead, $profile, $summary, $conversation->previous_context)]];
        foreach ($history as $m) {
            $messages[] = [
                'role' => $m->direction === 'in' ? 'user' : 'assistant',
                'content' => Str::limit($m->forAi(), self::MESSAGE_CHARS, ' […]'),
            ];
        }

        $this->pendingFiles = [];
        $tools = $this->toolDefinitions($profile);
        $text = null;

        try {
            for ($round = 0; $round < self::MAX_TOOL_ROUNDS; $round++) {
                $answer = $this->ai->chat($messages, $tools);
                $this->recordUsage($conversation);

                $toolCalls = $answer['tool_calls'] ?? [];
                if (! $toolCalls) {
                    $text = trim((string) ($answer['content'] ?? ''));
                    break;
                }

                $messages[] = [
                    'role' => 'assistant',
                    'content' => $answer['content'] ?? null,
                    'tool_calls' => $toolCalls,
                ];

                foreach ($toolCalls as $call) {
                    $name = $call['function']['name'] ?? '';
                    $args = json_decode($call['function']['arguments'] ?? '{}', true) ?: [];
                    $result = $this->runTool($name, $args, $conversation, $profile);

                    $messages[] = [
                        'role' => 'tool',
                        'tool_call_id' => $call['id'],
                        'content' => json_encode($result, JSON_UNESCAPED_UNICODE),
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::error('Chatbot IA: ' . $e->getMessage());
            $text = $fallback;
            $this->appendNote($this->openLead($conversation), 'Error IA: ' . mb_substr($e->getMessage(), 0, 200));
        }

        // Texto primero y luego los archivos que pidió enviar
        $first = null;
        if ($text || ! $this->pendingFiles) {
            $first = $this->storeOutbound($conversation, $text ?: $fallback, 'bot');
        }
        foreach ($profile->filesQuery()->whereIn('id', $this->pendingFiles)->get() as $file) {
            try {
                $msg = $this->media->outboundFromCatalog($conversation, $file);
                $first ??= $msg;
            } catch (\Throwable $e) {
                Log::error('No se pudo preparar el archivo ' . $file->id . ': ' . $e->getMessage());
            }
        }

        return $first ?? $this->storeOutbound($conversation, $fallback, 'bot');
    }

    // ------------------------------------------------------------------ herramientas

    private function toolDefinitions(BotProfile $profile): array
    {
        $leadProps = [
            'nombre' => ['type' => 'string', 'description' => 'Nombre del cliente'],
            'interes' => ['type' => 'string', 'description' => 'Producto, servicio o motivo de la consulta (breve)'],
            'resumen' => ['type' => 'string', 'description' => 'Resumen de 1-2 líneas de lo que necesita el cliente, para el equipo'],
        ];

        // Qué pide, según el catálogo (para saber qué se vende más). Solo si el perfil tiene catálogo.
        if ($profile->catalogQuery()->exists()) {
            $leadProps['item_id'] = ['type' => 'integer', 'description' => 'ID del ítem del catálogo que le interesa ([ID N]), si ya lo identificaste'];
            $leadProps['categoria_id'] = ['type' => 'integer', 'description' => 'ID de la categoría del catálogo de lo que pide ([Cat N]), la más específica que conozcas, si aún no hay un ítem'];
        }

        foreach ($profile->activeFields()->get() as $f) {
            $leadProps[$f->key] = [
                'type' => $f->type === 'number' ? 'number' : 'string',
                'description' => $f->label . ($f->type === 'date' ? ' (formato AAAA-MM-DD)' : '') . ($f->ai_hint ? '. ' . $f->ai_hint : ''),
            ];
        }

        $tools = [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'guardar_lead',
                    'description' => 'Guarda o actualiza los datos del cliente. Llamar cada vez que se obtenga un dato nuevo. Enviar solo los datos conocidos.',
                    'parameters' => ['type' => 'object', 'properties' => $leadProps],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'derivar_a_humano',
                    'description' => 'Pasa la conversación a un asesor humano y deja de responder automáticamente.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => ['motivo' => ['type' => 'string', 'description' => 'Por qué se deriva']],
                        'required' => ['motivo'],
                    ],
                ],
            ],
        ];

        if ($profile->filesQuery()->exists()) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'enviar_archivo',
                    'description' => 'Envía al cliente un archivo (ficha técnica, itinerario, brochure...) por su número de [Archivo N]. Se envía después de tu mensaje.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => ['archivo_id' => ['type' => 'integer', 'description' => 'Número del archivo']],
                        'required' => ['archivo_id'],
                    ],
                ],
            ];
        }

        if ($profile->catalog_mode !== 'none') {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'buscar_catalogo',
                    'description' => 'Busca en el catálogo. Devuelve los ítems más relevantes en formato corto (nombre, precio, disponibilidad).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'texto' => ['type' => 'string', 'description' => 'Palabras clave de lo que busca el cliente (ej. "excavadora 20 toneladas")'],
                            'categoria_id' => ['type' => 'integer', 'description' => 'Opcional: número [Cat N] para buscar solo en esa categoría y sus subcategorías'],
                            'categoria' => ['type' => 'string', 'description' => 'Opcional: nombre de una categoría, si no tienes su número'],
                            'etiqueta' => ['type' => 'string', 'description' => 'Opcional: una de las etiquetas del catálogo'],
                            'precio_max' => ['type' => 'number', 'description' => 'Opcional: presupuesto máximo del cliente'],
                        ],
                    ],
                ],
            ];
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'ver_categoria',
                    'description' => 'Abre una categoría del catálogo por su número [Cat N]: muestra su ruta, sus subcategorías y, si son pocos, sus ítems. Úsala para bajar por el árbol hasta lo que busca el cliente.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => ['categoria_id' => ['type' => 'integer', 'description' => 'Número de la categoría']],
                        'required' => ['categoria_id'],
                    ],
                ],
            ];
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'ver_item',
                    'description' => 'Ficha completa de un ítem del catálogo (descripción, características, archivos). Úsala solo cuando el cliente se interese en ese ítem.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => ['item_id' => ['type' => 'integer', 'description' => 'Número [ID N] del ítem']],
                        'required' => ['item_id'],
                    ],
                ],
            ];
        }

        if ($profile->knowledgeQuery()->exists()) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'leer_info',
                    'description' => 'Lee un tema de la INFORMACIÓN ADICIONAL por su número [Info N].',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => ['info_id' => ['type' => 'integer', 'description' => 'Número del tema']],
                        'required' => ['info_id'],
                    ],
                ],
            ];
        }

        return $tools;
    }

    private function runTool(string $name, array $args, Conversation $conversation, BotProfile $profile): array
    {
        try {
            return match ($name) {
                'guardar_lead' => $this->toolSaveLead($args, $conversation, $profile),
                'derivar_a_humano' => $this->toolHandoff($args, $conversation, $profile),
                'buscar_catalogo' => $this->toolSearchCatalog($args, $profile),
                'ver_item' => $this->toolShowItem($args, $profile),
                'ver_categoria' => $this->toolShowCategory($args, $profile),
                'leer_info' => $this->toolReadInfo($args, $profile),
                'enviar_archivo' => $this->toolSendFile($args, $profile),
                default => ['ok' => false, 'error' => "Herramienta desconocida: {$name}"],
            };
        } catch (\Throwable $e) {
            Log::error("Chatbot herramienta {$name}: " . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo ejecutar la acción.'];
        }
    }

    private function toolSaveLead(array $args, Conversation $conversation, BotProfile $profile): array
    {
        $contact = $conversation->contact;
        $lead = $this->openLead($conversation) ?? $this->newLead($conversation, $profile);

        $fields = $profile->activeFields()->get();
        $data = (array) $lead->data;
        foreach ($fields as $f) {
            if (array_key_exists($f->key, $args) && $args[$f->key] !== '' && $args[$f->key] !== null) {
                $data[$f->key] = $args[$f->key];
            }
        }

        if (! empty($args['nombre'])) {
            $lead->name = $args['nombre'];
            if (! $contact->name || $contact->channel === 'simulador') {
                $contact->update(['name' => $args['nombre']]);
            }
        }
        if (! empty($args['interes'])) {
            $lead->interest = $args['interes'];
        }
        if (! empty($args['resumen'])) {
            $lead->summary = $args['resumen'];
        }
        // Ítem / categoría del catálogo (solo si existen y están en el catálogo de este perfil)
        if (! empty($args['item_id']) && ($item = $profile->catalogQuery()->find((int) $args['item_id']))) {
            $lead->catalog_item_id = $item->id;
            $lead->category_id = $item->category_id ?? $lead->category_id;
        } elseif (! empty($args['categoria_id']) && \App\Models\Category::whereKey((int) $args['categoria_id'])->exists()) {
            $lead->category_id = (int) $args['categoria_id'];
        }
        $lead->data = $data;

        $missing = $fields->filter(fn ($f) => $f->required && empty($data[$f->key]))->pluck('label')->values()->all();
        if (! $lead->name) {
            array_unshift($missing, 'Nombre');
        }

        if ($lead->status === 'nuevo' && ! $missing) {
            $lead->status = 'en_proceso';
        }
        $lead->save();

        // Cliente guardado: lo que dio en el pedido completa su ficha (sin pisar lo que editó una persona)
        if ($contact->memberships()->exists()) {
            app(\App\Services\ClientProfile::class)->autofillContact($contact->fresh());
        }

        return ['ok' => true, 'lead_id' => $lead->id, 'datos_faltantes' => $missing];
    }

    private function toolHandoff(array $args, Conversation $conversation, BotProfile $profile): array
    {
        $conversation->update(['bot_active' => false]);

        $lead = $this->openLead($conversation) ?? $this->newLead($conversation, $profile);
        if (! $lead->name && $conversation->contact->name) {
            $lead->name = $conversation->contact->name;
        }
        $lead->status = 'requiere_atencion';
        $lead->save();
        $this->appendNote($lead, 'Derivado por el bot: ' . trim($args['motivo'] ?? 'Sin motivo'));

        return ['ok' => true, 'mensaje' => 'Conversación derivada. Avisa al cliente que un asesor le escribirá pronto.'];
    }

    private function toolSendFile(array $args, BotProfile $profile): array
    {
        $id = (int) ($args['archivo_id'] ?? 0);
        $file = $profile->filesQuery()->whereKey($id)->first();
        if (! $file) {
            return ['ok' => false, 'error' => 'Ese archivo no existe o no está disponible en esta línea.'];
        }
        if (count($this->pendingFiles) >= 3) {
            return ['ok' => false, 'error' => 'Máximo 3 archivos por respuesta.'];
        }

        $this->pendingFiles[] = $file->id;
        $this->pendingFiles = array_values(array_unique($this->pendingFiles));

        return ['ok' => true, 'mensaje' => "Se enviará «{$file->title}» después de tu mensaje. Menciónalo brevemente en tu respuesta."];
    }

    private function toolSearchCatalog(array $args, BotProfile $profile): array
    {
        $found = $this->catalog->search(
            $profile,
            $args['texto'] ?? null,
            $args['categoria'] ?? null,
            array_filter([$args['etiqueta'] ?? null]),
            isset($args['precio_max']) ? (float) $args['precio_max'] : null,
            CatalogSearch::RESULTS,
            isset($args['categoria_id']) ? (int) $args['categoria_id'] : null,
        );

        $result = ['ok' => true, 'resultados' => $this->catalog->forAi($found['items'], $found['total'])];
        if ($found['total'] === 0) {
            $result['sugerencia'] = 'No hay coincidencias. Prueba con otras palabras o una categoría. ' . $this->catalog->index($profile);
        }
        return $result;
    }

    private function toolShowCategory(array $args, BotProfile $profile): array
    {
        $view = $this->catalog->categoryView($profile, (int) ($args['categoria_id'] ?? 0));

        return $view ? ['ok' => true, 'categoria' => $view] : ['ok' => false, 'error' => 'Esa categoría no existe o no está disponible en esta línea.'];
    }

    private function toolShowItem(array $args, BotProfile $profile): array
    {
        $detail = $this->catalog->detail($profile, (int) ($args['item_id'] ?? 0));

        return $detail ? ['ok' => true, 'item' => $detail] : ['ok' => false, 'error' => 'Ese ítem no existe o no está disponible en esta línea.'];
    }

    private function toolReadInfo(array $args, BotProfile $profile): array
    {
        $info = $this->catalog->knowledge($profile, (int) ($args['info_id'] ?? 0));

        return $info ? ['ok' => true, 'titulo' => $info->title, 'contenido' => $info->content] : ['ok' => false, 'error' => 'Ese tema no existe.'];
    }

    // ------------------------------------------------------------------ ahorro de tokens

    /**
     * Resumen de los mensajes que ya no entran en la ventana del historial.
     * Se actualiza cada SUMMARY_BATCH mensajes, con una llamada corta y sin herramientas.
     */
    private function summarizeOlder(Conversation $conversation, ?int $firstInWindow): ?string
    {
        if (! $firstInWindow) {
            return $conversation->summary;
        }

        $pending = $conversation->messages()->reorder()
            ->where('id', '<', $firstInWindow)
            ->when($conversation->context_from_id, fn ($q, $id) => $q->where('id', '>', $id))
            ->when($conversation->summary_until_id, fn ($q, $id) => $q->where('id', '>', $id))
            ->orderBy('id')->get();

        if ($pending->count() < self::SUMMARY_BATCH) {
            return $conversation->summary;
        }

        $transcript = $pending->map(fn ($m) => ($m->direction === 'in' ? 'Cliente: ' : 'Empresa: ') . Str::limit($m->forAi(), 400))->implode("\n");

        try {
            $answer = $this->ai->chat([
                ['role' => 'system', 'content' => 'Resume en español, en máximo 80 palabras y en viñetas cortas, lo importante de esta conversación de WhatsApp entre un cliente y una empresa: qué busca el cliente, datos que dio, productos y precios mencionados, acuerdos y pendientes. Sin saludos ni relleno.'],
                ['role' => 'user', 'content' => ($conversation->summary ? "Resumen previo:\n{$conversation->summary}\n\nMensajes nuevos:\n" : '') . $transcript],
            ]);
            $this->recordUsage($conversation);

            $text = trim((string) ($answer['content'] ?? ''));
            if ($text !== '') {
                $conversation->update(['summary' => Str::limit($text, 1200), 'summary_until_id' => $pending->last()->id]);
            }
        } catch (\Throwable $e) {
            Log::warning('No se pudo resumir la conversación ' . $conversation->id . ': ' . $e->getMessage());
        }

        return $conversation->summary;
    }

    private function recordUsage(Conversation $conversation): void
    {
        $usage = $this->ai->lastUsage;
        if (! $usage) {
            return;
        }
        AiUsage::record($conversation->whatsapp_line_id, $usage);
        $tokens = (int) ($usage['total_tokens'] ?? (($usage['prompt_tokens'] ?? 0) + ($usage['completion_tokens'] ?? 0)));
        Conversation::whereKey($conversation->id)->update([
            'ai_requests' => \DB::raw('ai_requests + 1'),
            'ai_tokens' => \DB::raw('ai_tokens + ' . $tokens),
        ]);
    }

    // ------------------------------------------------------------------ utilidades

    /** Lead abierto de este cliente en esta línea. */
    /**
     * Reactivar el bot después de que lo atendió una persona = cerrar el capítulo anterior.
     * outcome (siempre se pregunta): ganado | perdido | reclamo | observacion, o "abierto" si sigue el mismo pedido.
     * Queda registrado en el lead de esta atención (si no hubo lead, se crea uno para que cuente en las estadísticas).
     * El bot deja de leer los mensajes anteriores: recibe solo una nota corta de cómo terminó y los mensajes nuevos.
     */
    public function reactivate(Conversation $conversation, ?BotProfile $profile = null, ?string $outcome = null): void
    {
        $open = $this->openLead($conversation);
        $lead = $open ?? $this->chapterLead($conversation);

        if ($outcome === 'abierto' && $open) {
            if ($open->status === 'requiere_atencion') {
                $open->update(['status' => 'en_proceso']); // ya lo atendió una persona
            }
        } elseif (isset(Lead::OUTCOMES[$outcome])) {
            if (! $lead) {
                // Atención sin lead del bot (ej. un reclamo que el asesor atendió directo): se registra igual
                $lead = Lead::create([
                    'contact_id' => $conversation->contact_id,
                    'whatsapp_line_id' => $conversation->whatsapp_line_id,
                    'bot_profile_id' => $conversation->effectiveProfile()?->id,
                    'assigned_user_id' => $conversation->assigned_user_id,
                    'name' => $conversation->contact?->name,
                    'status' => $outcome,
                ]);
            } elseif ($lead->status !== $outcome) {
                $lead->update(['status' => $outcome]);
            }
            $this->appendNote($lead, 'Cierre de la atención al reactivar el bot: ' . Lead::OUTCOMES[$outcome]);
            $open = null;
        }

        $about = $lead ? trim(($lead->interest ?: ($lead->status === 'reclamo' ? 'reclamo' : 'consulta')) . ($lead->summary ? ': ' . Str::limit($lead->summary, 200) : '')) : null;

        $note = $open
            ? 'UN ASESOR YA ATENDIÓ A ESTE CLIENTE y ahora vuelves tú a continuar el mismo pedido' . ($about ? " ({$about})" : '') . '. '
              . 'Ya fue atendido por una persona: no lo derives otra vez por lo mismo; ayúdalo con lo que pida y deriva solo si surge algo nuevo que lo requiera.'
            : 'ATENCIÓN ANTERIOR (YA TERMINADA, la atendió un asesor)' . ($about ? ": {$about}" : '') . (isset(Lead::OUTCOMES[$outcome]) ? ' — ' . Lead::OUTCOMES[$outcome] : '') . '.'
              . "\nLo que el cliente escriba ahora es una consulta nueva: atiéndelo desde cero con tus instrucciones (puedes mencionar lo anterior si viene al caso). No lo derives por el tema anterior; deriva solo si lo nuevo lo requiere.";

        $conversation->update([
            'bot_active' => true,
            'bot_profile_id' => $profile?->id ?? $conversation->bot_profile_id,
            'context_from_id' => $conversation->messages()->max('id'),
            // los leads que vengan después son de la nueva atención
            'context_lead_id' => Lead::where('contact_id', $conversation->contact_id)->where('whatsapp_line_id', $conversation->whatsapp_line_id)->max('id'),
            'previous_context' => $note,
            'summary' => null,
            'summary_until_id' => null,
        ]);
    }

    /** Lead de la atención actual (creado después de la última reactivación), aunque ya esté cerrado. */
    public function chapterLead(Conversation $conversation): ?Lead
    {
        return Lead::where('contact_id', $conversation->contact_id)
            ->where('whatsapp_line_id', $conversation->whatsapp_line_id)
            ->when($conversation->context_lead_id, fn ($q, $id) => $q->where('id', '>', $id))
            ->latest('id')->first();
    }

    public function openLead(Conversation $conversation): ?Lead
    {
        return Lead::where('contact_id', $conversation->contact_id)
            ->where('whatsapp_line_id', $conversation->whatsapp_line_id)
            ->whereIn('status', self::OPEN_STATUSES)
            ->latest('id')->first();
    }

    /**
     * Lead nuevo. Si el cliente ya tiene un asesor en esta conversación, se le asigna a él;
     * si no, entra a la bolsa de la línea.
     */
    private function newLead(Conversation $conversation, BotProfile $profile): Lead
    {
        // Cliente recurrente: ya sabemos su nombre
        $contact = $conversation->contact;
        $name = $contact?->is_client ? ($contact->name ?: $contact->leads()->whereNotNull('name')->latest('id')->value('name')) : null;

        return new Lead([
            'name' => $name,
            'contact_id' => $conversation->contact_id,
            'whatsapp_line_id' => $conversation->whatsapp_line_id,
            'bot_profile_id' => $profile->id,
            'assigned_user_id' => $conversation->assigned_user_id,
            'taken_at' => $conversation->assigned_user_id ? now() : null,
            'status' => 'nuevo',
        ]);
    }

    private function appendNote(?Lead $lead, string $note): void
    {
        if (! $lead) {
            return;
        }
        $lead->notes = trim(($lead->notes ? $lead->notes . "\n" : '') . '[' . now()->format('d/m H:i') . "] {$note}");
        $lead->save();
    }
}
