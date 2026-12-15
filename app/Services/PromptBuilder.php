<?php

namespace App\Services;

use App\Models\BotProfile;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Setting;

/**
 * Arma el "system prompt" a partir de los datos de la empresa (globales)
 * y del perfil de bot asignado a la línea (tono, instrucciones, campos, catálogo, información).
 */
class PromptBuilder
{
    /** Catálogos pequeños van completos en el prompt (sale más barato que una búsqueda extra). */
    public const INLINE_CATALOG_ITEMS = 15;
    public const INLINE_CATALOG_CHARS = 4000;
    /** La información adicional va completa solo si es corta; si no, solo los títulos. */
    public const INLINE_KNOWLEDGE_CHARS = 2500;
    /** Archivos generales (sin ítem) que se listan; los de cada ítem aparecen al buscarlo. */
    public const GENERAL_FILES = 15;

    /** Pedidos anteriores que se le muestran a la IA de un cliente recurrente. */
    public const CLIENT_HISTORY = 5;

    public function __construct(private CatalogSearch $catalog) {}

    /**
     * El orden importa: primero lo fijo (empresa, reglas, catálogo) y al final lo que cambia
     * (resumen, fecha, datos del cliente). Así Gemini reutiliza en caché el inicio del prompt.
     */
    public function build(Contact $contact, ?Lead $lead, BotProfile $profile, ?string $summary = null, ?string $previous = null): string
    {
        $company = Setting::get('company_name', 'la empresa');
        $p = [];

        $p[] = "Eres el asistente virtual de *{$company}* y atiendes a clientes por WhatsApp.";

        if ($business = Setting::get('company_business')) {
            $p[] = "Rubro del negocio: {$business}.";
        }
        if ($desc = Setting::get('company_description')) {
            $p[] = "Sobre la empresa: {$desc}";
        }

        $datos = array_filter([
            'Dirección' => Setting::get('company_address'),
            'Ciudad' => Setting::get('company_city'),
            'Horario de atención' => Setting::get('company_hours'),
            'Teléfono' => Setting::get('company_phone'),
            'Correo' => Setting::get('company_email'),
            'Web' => Setting::get('company_website'),
        ]);
        if ($datos) {
            $p[] = "Datos de contacto:\n" . collect($datos)->map(fn ($v, $k) => "- {$k}: {$v}")->implode("\n");
        }

        $tone = $profile->tone ?: 'amable, cercano y profesional';
        $p[] = "Tono: {$tone}. Respondes siempre en el idioma del cliente (por defecto español).";

        $fields = $profile->activeFields()->get();
        $fieldList = $fields->isEmpty()
            ? '   (sin datos adicionales)'
            : $fields->map(fn ($f) => "- {$f->label}" . ($f->required ? ' (obligatorio)' : '') . ($f->ai_hint ? " — {$f->ai_hint}" : ''))->implode("\n");

        $usesCatalog = $profile->catalog_mode !== 'none';
        $sourceRule = $usesCatalog
            ? 'NUNCA inventes precios, disponibilidad, características ni promociones. Usa únicamente el CATÁLOGO (o lo que devuelva buscar_catalogo / ver_item) y la INFORMACIÓN ADICIONAL. Si algo no está, di que un asesor lo confirmará.'
            : 'No des precios ni cotizaciones: esta línea no atiende ventas. Si el cliente quiere comprar o cotizar, indícale amablemente que un asesor de ventas lo contactará.';

        $p[] = <<<TXT
OBJETIVO: atender las consultas de los clientes de {$company} según las instrucciones de esta línea y registrar sus datos.

REGLAS:
1. Solo hablas de temas relacionados con {$company} y sus productos/servicios. Si te preguntan algo ajeno, redirige con amabilidad.
2. {$sourceRule}
3. Escribe mensajes cortos y naturales, aptos para WhatsApp (máx. 2-3 párrafos breves). Puedes usar *negrita* y listas con guiones. No uses tablas ni títulos con #.
4. Pide los datos del cliente de forma natural, uno o dos por mensaje, nunca todos de golpe. Datos a obtener:
{$fieldList}
   Además, siempre intenta obtener su nombre y el motivo de su consulta o lo que le interesa.
5. Cada vez que obtengas un dato nuevo del cliente, llama a la herramienta guardar_lead (incluye solo los datos que ya conoces).
6. Llama a derivar_a_humano si el cliente pide hablar con una persona, quiere pagar/cerrar, tiene un reclamo que no puedes resolver, o no puedes ayudarlo. Después avísale que un asesor le escribirá pronto.
7. No pidas datos sensibles (contraseñas, tarjetas, documentos completos).
8. El cliente puede enviarte notas de voz e imágenes: te llegan transcritas o descritas entre corchetes. Respóndelas con naturalidad, como si las hubieras escuchado o visto.
TXT;

        if ($profile->welcome) {
            $p[] = "Cuando el cliente escriba por primera vez, salúdalo con un mensaje similar a este (adaptado a lo que pregunte): \"{$profile->welcome}\"";
        }

        if ($profile->instructions) {
            $p[] = "INSTRUCCIONES DE ESTA LÍNEA:\n{$profile->instructions}";
        }

        if ($usesCatalog) {
            $p[] = $this->catalogSection($profile);
        }

        $general = $profile->filesQuery()->whereNull('catalog_item_id')->limit(self::GENERAL_FILES + 1)->get();
        if ($general->isNotEmpty() || $profile->filesQuery()->exists()) {
            $p[] = "ARCHIVOS: puedes enviar archivos con la herramienta enviar_archivo, solo cuando el cliente los pida o le sean claramente útiles (máximo 3 por respuesta). Los archivos de cada producto aparecen al buscarlo."
                . ($general->isNotEmpty() ? "
Archivos generales:
" . $general->take(self::GENERAL_FILES)->map->toPromptLine()->implode("\n") : '');
        }

        $knowledge = $profile->knowledgeQuery()->orderBy('sort')->get();
        if ($knowledge->isNotEmpty()) {
            $chars = $knowledge->sum(fn ($k) => mb_strlen($k->title . $k->content));
            $p[] = $chars <= self::INLINE_KNOWLEDGE_CHARS
                ? "INFORMACIÓN ADICIONAL:\n" . $knowledge->map(fn ($k) => "## {$k->title}\n{$k->content}")->implode("\n\n")
                : "INFORMACIÓN ADICIONAL (no está en este mensaje; léela con leer_info cuando el tema salga en la conversación):\n"
                    . $knowledge->map(fn ($k) => "- [Info {$k->id}] {$k->title}")->implode("\n");
        }

        // Nota que deja la reactivación del bot (ver ChatbotService::reactivate)
        if ($previous) {
            $p[] = $previous;
        }

        if ($summary) {
            $p[] = "RESUMEN DE LA CONVERSACIÓN ANTERIOR (los mensajes más recientes vienen a continuación):\n{$summary}";
        }

        $p[] = 'Fecha actual: ' . now()->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY, HH:mm') . '. Úsala para interpretar fechas como "mañana" o "el próximo sábado".';

        if ($contact->is_client) {
            $p[] = $this->clientSection($contact, $lead, $company);
            // Permiso del perfil: ficha completa (datos, historial en números y calificación)
            if ($profile->use_client_profile) {
                $p[] = $this->clientProfileSection($contact);
            }
        }

        if ($lead) {
            $known = array_filter(array_merge(
                ['nombre' => $lead->name, 'interes' => $lead->interest],
                (array) $lead->data
            ), fn ($v) => $v !== null && $v !== '');
            if ($known) {
                $p[] = "DATOS QUE YA TIENES DE ESTE CLIENTE (no los vuelvas a pedir):\n" .
                    collect($known)->map(fn ($v, $k) => "- {$k}: {$v}")->implode("\n");
            }
        } elseif ($contact->name && ! $contact->is_client) {
            $p[] = "El nombre de perfil de WhatsApp del cliente es \"{$contact->name}\" (confírmalo si lo necesitas).";
        }

        return implode("\n\n", $p);
    }

    /**
     * Cliente que vuelve: lo justo para reconocerlo (nombre, desde cuándo, pedidos anteriores y datos conocidos).
     * La calificación y las notas internas del equipo NUNCA van a la IA: el bot trata bien a todos.
     */
    private function clientSection(Contact $contact, ?Lead $lead, string $company): string
    {
        $previous = $contact->leads()->when($lead, fn ($q) => $q->where('id', '!=', $lead->id))
            ->latest('id')->limit(self::CLIENT_HISTORY)->get();
        $name = $contact->name ?: $previous->firstWhere('name')?->name;

        $lines = $previous->map(function (Lead $l) {
            $what = $l->interest ?: ($l->summary ? \Illuminate\Support\Str::limit($l->summary, 120) : 'consulta');
            $done = $l->status === 'ganado' ? ' (concretado)' : '';

            return '- ' . $l->created_at->locale('es')->isoFormat('MMM YYYY') . ": {$what}{$done}";
        });

        // Datos de sus pedidos anteriores (lo más reciente gana)
        $data = [];
        foreach ($previous->reverse() as $l) {
            $data = array_merge($data, array_filter((array) $l->data, fn ($v) => $v !== null && $v !== ''));
        }

        $since = $contact->clientMembership()?->since?->locale('es')->isoFormat('MMMM [de] YYYY');
        $txt = 'CLIENTE RECURRENTE: ' . ($name ? "*{$name}*" : 'esta persona') . " ya es cliente de {$company}" . ($since ? " desde {$since}" : '') . '.'
            . "\nSalúdalo por su nombre con calidez, como a alguien conocido, y agradécele que vuelva a escribir. No le vuelvas a pedir datos que ya tienes; si algo pudo cambiar (dirección, obra, cantidad), confírmalo en lugar de preguntarlo desde cero. Menciona sus pedidos anteriores solo si viene al caso.";
        if ($lines->isNotEmpty()) {
            $txt .= "\nPedidos anteriores:\n" . $lines->implode("\n");
        }
        if ($data) {
            $txt .= "\nDatos de pedidos anteriores (confírmalos si aplican al nuevo pedido):\n" . collect($data)->take(12)->map(fn ($v, $k) => "- {$k}: {$v}")->implode("\n");
        }

        return $txt;
    }

    /**
     * Ficha del cliente (solo si el perfil tiene el permiso). La calificación va con la instrucción
     * de no mencionarla nunca al cliente; las notas internas del equipo no se envían.
     */
    private function clientProfileSection(Contact $contact): string
    {
        $data = app(\App\Services\ClientProfile::class)->forBot($contact);
        $counts = $contact->leads()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $total = $counts->sum();
        $parts = array_filter([
            'atenciones: ' . $total,
            ($counts['ganado'] ?? 0) ? 'concretadas: ' . $counts['ganado'] : null,
            ($counts['perdido'] ?? 0) ? 'no concretadas: ' . $counts['perdido'] : null,
            ($counts['reclamo'] ?? 0) ? 'reclamos: ' . $counts['reclamo'] : null,
            ($counts['observacion'] ?? 0) ? 'observaciones: ' . $counts['observacion'] : null,
        ]);

        $txt = "FICHA DEL CLIENTE (confidencial, para atenderlo mejor):\nHistorial: " . implode(', ', $parts) . '.';
        if ($data) {
            $txt .= "\nDatos registrados (úsalos; no se los vuelvas a pedir, salvo para confirmar si cambiaron):\n" . implode("\n", $data);
        }
        $membership = $contact->clientMembership();
        if ($rating = $membership?->ratingLabel()) {
            $txt .= "\nCalificación interna: {$rating}.";
            $txt .= $membership->rating === 'malo'
                ? ' Trátalo con la misma amabilidad, pero no ofrezcas crédito, descuentos ni condiciones especiales: si los pide, deriva a un asesor.'
                : ($membership->rating === 'bueno' ? ' Es un cliente valioso: atiéndelo con prioridad y cercanía.' : '');
        }
        $txt .= "\nNunca menciones al cliente su calificación, sus estadísticas ni que tienes una ficha suya.";

        return $txt;
    }

    private function catalogSection(BotProfile $profile): string
    {
        $total = $profile->catalogQuery()->count();
        if ($total === 0) {
            return 'CATÁLOGO: aún no hay ítems cargados. Si preguntan precios, indica que un asesor les enviará la información.';
        }

        if ($total <= self::INLINE_CATALOG_ITEMS) {
            $lines = $profile->catalogQuery()->with(['files' => fn ($f) => $f->where('active', true)])
                ->orderBy('sort')->orderBy('name')->get()
                ->map(fn ($item) => $item->toPromptLine() . ($item->files->isNotEmpty()
                    ? "\n  Archivos: " . $item->files->map(fn ($f) => "[Archivo {$f->id}] {$f->title}")->implode(', ')
                    : ''))
                ->implode("\n");
            if (mb_strlen($lines) <= self::INLINE_CATALOG_CHARS) {
                return "CATÁLOGO ({$total} ítems):\n{$lines}";
            }
        }

        return "CATÁLOGO: {$total} ítems, organizados en categorías y subcategorías. NO está en este mensaje: antes de dar precios, características o disponibilidad "
            . "usa buscar_catalogo (palabras clave, categoria_id o etiqueta). Si el cliente pregunta de forma general (\"¿qué tienen?\"), baja por el árbol con ver_categoria "
            . "en vez de listar todo. Si se interesa en un ítem concreto y necesitas más detalle, usa ver_item.\n"
            . $this->catalog->index($profile);
    }
}
