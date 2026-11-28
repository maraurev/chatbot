<?php

namespace App\Services;

use App\Models\CatalogItem;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\LeadField;
use App\Models\Message;
use App\Models\Setting;
use Illuminate\Support\Facades\Log;

/**
 * Motor del chatbot: toma la conversación, consulta a la IA, ejecuta las herramientas
 * (guardar lead, derivar a humano, buscar en catálogo) y devuelve la respuesta.
 */
class ChatbotService
{
    private const HISTORY_LIMIT = 20;
    private const MAX_TOOL_ROUNDS = 5;
    private const OPEN_STATUSES = ['nuevo', 'en_proceso', 'requiere_atencion'];

    public function __construct(
        private AiClient $ai,
        private PromptBuilder $prompts,
    ) {}

    /** Busca o crea contacto + conversación. */
    public function conversationFor(string $phone, ?string $name = null, string $channel = 'whatsapp'): Conversation
    {
        $contact = Contact::firstOrCreate(['phone' => $phone], ['name' => $name, 'channel' => $channel]);
        if ($name && ! $contact->name) {
            $contact->update(['name' => $name]);
        }

        return Conversation::firstOrCreate(['contact_id' => $contact->id], ['bot_active' => true]);
    }

    public function storeInbound(Conversation $conversation, string $text, ?string $waId = null): Message
    {
        $conversation->update(['last_message_at' => now(), 'last_inbound_at' => now()]);

        return $conversation->messages()->create([
            'direction' => 'in',
            'sender' => 'cliente',
            'body' => $text,
            'wa_message_id' => $waId,
        ]);
    }

    public function storeOutbound(Conversation $conversation, string $text, string $sender = 'bot'): Message
    {
        $conversation->update(['last_message_at' => now()]);

        return $conversation->messages()->create([
            'direction' => 'out',
            'sender' => $sender,
            'body' => $text,
        ]);
    }

    /**
     * Genera y guarda la respuesta del bot. Devuelve null si el bot está desactivado
     * en esa conversación (la está atendiendo un humano).
     */
    public function reply(Conversation $conversation): ?Message
    {
        $conversation->refresh();
        if (! $conversation->bot_active || Setting::get('bot_enabled', '1') !== '1') {
            return null;
        }

        $contact = $conversation->contact;
        $lead = $this->openLead($contact);

        $messages = [['role' => 'system', 'content' => $this->prompts->build($contact, $lead)]];

        $history = $conversation->messages()->reorder()->orderByDesc('id')->limit(self::HISTORY_LIMIT)->get()->reverse();
        foreach ($history as $m) {
            $messages[] = [
                'role' => $m->direction === 'in' ? 'user' : 'assistant',
                'content' => $m->body,
            ];
        }

        $tools = $this->toolDefinitions();
        $text = null;

        try {
            for ($round = 0; $round < self::MAX_TOOL_ROUNDS; $round++) {
                $answer = $this->ai->chat($messages, $tools);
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
                    $result = $this->runTool($name, $args, $conversation);

                    $messages[] = [
                        'role' => 'tool',
                        'tool_call_id' => $call['id'],
                        'content' => json_encode($result, JSON_UNESCAPED_UNICODE),
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::error('Chatbot IA: ' . $e->getMessage());
            $text = Setting::get('bot_fallback_message', 'Disculpa, tuve un problema técnico. Un asesor te responderá en breve.');
            $this->storeError($conversation, $e->getMessage());
        }

        if (! $text) {
            $text = Setting::get('bot_fallback_message', 'Disculpa, ¿podrías repetir tu consulta?');
        }

        return $this->storeOutbound($conversation, $text, 'bot');
    }

    // ------------------------------------------------------------------ herramientas

    private function toolDefinitions(): array
    {
        $leadProps = [
            'nombre' => ['type' => 'string', 'description' => 'Nombre del cliente'],
            'interes' => ['type' => 'string', 'description' => 'Producto o servicio que le interesa (breve)'],
            'resumen' => ['type' => 'string', 'description' => 'Resumen de 1-2 líneas de lo que busca el cliente, para el equipo de ventas'],
        ];

        foreach (LeadField::where('active', true)->orderBy('sort')->get() as $f) {
            $leadProps[$f->key] = [
                'type' => $f->type === 'number' ? 'number' : 'string',
                'description' => $f->label . ($f->type === 'date' ? ' (formato AAAA-MM-DD)' : '') . ($f->ai_hint ? '. ' . $f->ai_hint : ''),
            ];
        }

        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'guardar_lead',
                    'description' => 'Guarda o actualiza los datos del cliente potencial. Llamar cada vez que se obtenga un dato nuevo. Enviar solo los datos conocidos.',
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
            [
                'type' => 'function',
                'function' => [
                    'name' => 'buscar_catalogo',
                    'description' => 'Busca ítems del catálogo por nombre, categoría o descripción.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => ['texto' => ['type' => 'string', 'description' => 'Texto a buscar']],
                        'required' => ['texto'],
                    ],
                ],
            ],
        ];
    }

    private function runTool(string $name, array $args, Conversation $conversation): array
    {
        try {
            return match ($name) {
                'guardar_lead' => $this->toolSaveLead($args, $conversation),
                'derivar_a_humano' => $this->toolHandoff($args, $conversation),
                'buscar_catalogo' => $this->toolSearchCatalog($args),
                default => ['ok' => false, 'error' => "Herramienta desconocida: {$name}"],
            };
        } catch (\Throwable $e) {
            Log::error("Chatbot herramienta {$name}: " . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo ejecutar la acción.'];
        }
    }

    private function toolSaveLead(array $args, Conversation $conversation): array
    {
        $contact = $conversation->contact;
        $lead = $this->openLead($contact) ?? new Lead(['contact_id' => $contact->id, 'status' => 'nuevo']);

        $fields = LeadField::where('active', true)->orderBy('sort')->get();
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
        $lead->data = $data;

        $missing = $fields->filter(fn ($f) => $f->required && empty($data[$f->key]))->pluck('label')->values()->all();
        if (! $lead->name) {
            array_unshift($missing, 'Nombre');
        }

        if ($lead->status === 'nuevo' && ! $missing) {
            $lead->status = 'en_proceso';
        }
        $lead->save();

        return ['ok' => true, 'lead_id' => $lead->id, 'datos_faltantes' => $missing];
    }

    private function toolHandoff(array $args, Conversation $conversation): array
    {
        $conversation->update(['bot_active' => false]);

        $contact = $conversation->contact;
        $lead = $this->openLead($contact) ?? new Lead(['contact_id' => $contact->id, 'name' => $contact->name]);
        $lead->status = 'requiere_atencion';
        $motivo = trim($args['motivo'] ?? 'Sin motivo');
        $lead->notes = trim(($lead->notes ? $lead->notes . "\n" : '') . '[' . now()->format('d/m H:i') . "] Derivado por el bot: {$motivo}");
        $lead->save();

        return ['ok' => true, 'mensaje' => 'Conversación derivada. Avisa al cliente que un asesor le escribirá pronto.'];
    }

    private function toolSearchCatalog(array $args): array
    {
        $q = trim($args['texto'] ?? '');
        $items = CatalogItem::where('active', true)
            ->where(function ($w) use ($q) {
                foreach (preg_split('/\s+/', $q) as $word) {
                    if (mb_strlen($word) < 2) {
                        continue;
                    }
                    $w->orWhere('name', 'like', "%{$word}%")
                        ->orWhere('category', 'like', "%{$word}%")
                        ->orWhere('description', 'like', "%{$word}%");
                }
            })
            ->limit(10)->get();

        return [
            'ok' => true,
            'resultados' => $items->isEmpty() ? 'Sin resultados' : $items->map->toPromptLine()->implode("\n"),
        ];
    }

    // ------------------------------------------------------------------ utilidades

    public function openLead(Contact $contact): ?Lead
    {
        return $contact->leads()->whereIn('status', self::OPEN_STATUSES)->latest('id')->first();
    }

    private function storeError(Conversation $conversation, string $error): void
    {
        $lead = $this->openLead($conversation->contact);
        if ($lead) {
            $lead->update(['notes' => trim(($lead->notes ? $lead->notes . "\n" : '') . '[' . now()->format('d/m H:i') . '] Error IA: ' . mb_substr($error, 0, 200))]);
        }
    }
}
