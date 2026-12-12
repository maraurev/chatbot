<?php

namespace App\Services;

use App\Models\AiUsage;
use App\Models\ClientField;
use App\Models\Contact;
use App\Models\Message;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Ficha del cliente: llena, valida y entrega los datos de las columnas que define el administrador.
 * Orden de confianza: manual (lo escribió una persona; nunca se sobrescribe) > ia > lead > chat.
 */
class ClientProfile
{
    private ?Collection $fields = null;

    public function __construct(private AiClient $ai) {}

    public function fields(): Collection
    {
        return $this->fields ??= ClientField::ordered();
    }

    /** {clave: {value, src}} solo con las columnas que existen. */
    public function values(Contact $contact): array
    {
        $data = (array) $contact->client_data;
        $out = [];
        foreach ($this->fields() as $f) {
            $out[$f->key] = isset($data[$f->key]['v']) && $data[$f->key]['v'] !== '' ? ['value' => $data[$f->key]['v'], 'src' => $data[$f->key]['src'] ?? 'manual'] : null;
        }

        return $out;
    }

    /** Valida y normaliza un valor según el tipo de columna. Devuelve null si no es válido. */
    public function normalize(ClientField $f, mixed $value): ?string
    {
        $v = trim((string) $value);
        if ($v === '') {
            return null;
        }

        return match ($f->type) {
            'email' => filter_var(mb_strtolower($v), FILTER_VALIDATE_EMAIL) ?: null,
            'document' => preg_match('/^\d{8}$|^\d{11}$/', $d = preg_replace('/\D/', '', $v)) ? $d : null,
            'phone' => strlen($d = preg_replace('/\D/', '', $v)) >= 6 && strlen($d) <= 15 ? $d : null,
            'number' => is_numeric(str_replace(',', '.', $v)) ? str_replace(',', '.', $v) : null,
            'date' => ($t = strtotime($v)) ? date('Y-m-d', $t) : null,
            'select' => in_array($v, (array) $f->options, true) ? $v : null,
            default => Str::limit($v, 500, ''),
        };
    }

    /**
     * Guarda un valor. Lo manual siempre gana; lo detectado nunca pisa lo manual.
     * Devuelve true si cambió algo.
     */
    public function set(Contact $contact, ClientField $f, mixed $value, string $src): bool
    {
        $data = (array) $contact->client_data;
        $current = $data[$f->key] ?? null;
        if ($src !== 'manual' && ($current['src'] ?? null) === 'manual' && ($current['v'] ?? '') !== '') {
            return false;
        }
        $norm = $this->normalize($f, $value);
        if ($norm === null) {
            if ($src === 'manual' && $current) {
                unset($data[$f->key]); // la persona lo borró
                $contact->client_data = $data;

                return true;
            }

            return false;
        }
        if (($current['v'] ?? null) === $norm && ($current['src'] ?? null) === $src) {
            return false;
        }
        $data[$f->key] = ['v' => $norm, 'src' => $src];
        $contact->client_data = $data;

        return true;
    }

    /**
     * Llenado automático y gratis (sin IA): primero de los datos de sus leads, después de los
     * mensajes del cliente por patrón (correo, RUC/DNI, teléfono). No toca lo que editó una persona.
     */
    public function autofill(Contact $contact): int
    {
        $changed = 0;
        $leads = $contact->leads()->latest('id')->get(['id', 'data']);
        $texts = null;

        foreach ($this->fields() as $f) {
            $current = $contact->client_data[$f->key] ?? null;
            if (($current['src'] ?? null) === 'manual' || ($current['src'] ?? null) === 'ia') {
                continue;
            }

            $found = $this->fromLeads($f, $leads);
            $src = 'lead';
            if ($found === null && in_array($f->type, ClientField::PATTERN_TYPES, true)) {
                $texts ??= Message::whereIn('conversation_id', $contact->conversations()->select('id'))
                    ->where('direction', 'in')->whereNotNull('body')->latest('id')->limit(200)->pluck('body');
                $found = $this->fromChat($f, $texts);
                $src = 'chat';
            }
            if ($found !== null && $this->set($contact, $f, $found, $src)) {
                $changed++;
            }
        }
        if ($changed) {
            $contact->save();
        }

        return $changed;
    }

    private function fromLeads(ClientField $f, Collection $leads): ?string
    {
        $label = Str::slug($f->label, '_');
        foreach ($leads as $lead) {
            foreach ((array) $lead->data as $key => $value) {
                if (! is_scalar($value) || trim((string) $value) === '') {
                    continue;
                }
                $k = mb_strtolower($key);
                $match = $k === $f->key || $k === $label || match ($f->type) {
                    'email' => (bool) preg_match('/correo|e-?mail|mail/', $k),
                    'document' => (bool) preg_match('/(^|_)ruc($|_)|dni|documento|(^|_)doc($|_)|carnet/', $k),
                    'phone' => (bool) preg_match('/telefono|tel(e|é)fono|celular|movil|m(o|ó)vil|whatsapp/', $k),
                    default => false,
                };
                if ($match && $this->normalize($f, $value) !== null) {
                    return (string) $value;
                }
            }
        }

        return null;
    }

    private function fromChat(ClientField $f, Collection $texts): ?string
    {
        foreach ($texts as $text) {
            $text = (string) $text;
            if ($f->type === 'email' && preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $text, $m)) {
                return $m[0];
            }
            if ($f->type === 'document') {
                // RUC: 11 dígitos que empiezan con 10, 15, 17 o 20. DNI: 8 dígitos solo si se menciona "DNI".
                if (preg_match('/(?<!\d)(10|15|17|20)\d{9}(?!\d)/', $text, $m)) {
                    return $m[0];
                }
                if (preg_match('/dni\D{0,20}(\d{8})(?!\d)/i', $text, $m)) {
                    return $m[1];
                }
            }
            if ($f->type === 'phone' && preg_match('/(tel(e|é)fono|celular|n(u|ú)mero)\D{0,20}(\+?\d[\d\s-]{6,14}\d)/iu', $text, $m)) {
                return $m[4];
            }
        }

        return null;
    }

    /**
     * Botón "Detectar con IA": la IA lee la conversación y propone las columnas que siguen vacías.
     * Devuelve cuántas llenó. Nunca toca lo que editó una persona.
     */
    public function detectWithAi(Contact $contact): int
    {
        $empty = $this->fields()->filter(fn ($f) => empty($contact->client_data[$f->key]['v'] ?? null));
        if ($empty->isEmpty()) {
            return 0;
        }

        $messages = Message::whereIn('conversation_id', $contact->conversations()->select('id'))
            ->latest('id')->limit(80)->get()->reverse();
        $transcript = Str::limit($messages->map(fn ($m) => ($m->direction === 'in' ? 'Cliente: ' : 'Empresa: ') . Str::limit($m->forAi(), 300))->implode("\n"), 8000);
        $leads = $contact->leads()->latest('id')->limit(5)->get(['interest', 'summary', 'data'])
            ->map(fn ($l) => trim(($l->interest ?? '') . ' ' . ($l->summary ?? '') . ' ' . json_encode((array) $l->data, JSON_UNESCAPED_UNICODE)))->implode("\n");
        if (trim($transcript . $leads) === '') {
            return 0;
        }

        $spec = $empty->map(fn ($f) => "- {$f->key}: {$f->label} (" . ClientField::TYPES[$f->type] . ($f->type === 'select' ? ': ' . implode(' | ', (array) $f->options) : '') . ')')->implode("\n");
        $answer = $this->ai->chat([
            ['role' => 'system', 'content' => "Extrae datos del cliente de una conversación de WhatsApp con una empresa. Responde SOLO un objeto JSON con estas claves y el valor encontrado, o null si el cliente no lo dijo. No inventes ni deduzcas: solo lo que aparezca claramente.\nClaves:\n{$spec}"],
            ['role' => 'user', 'content' => ($leads ? "Pedidos registrados:\n{$leads}\n\n" : '') . "Conversación:\n{$transcript}"],
        ]);
        $lineId = $contact->conversations()->latest('last_message_at')->value('whatsapp_line_id');
        if ($this->ai->lastUsage) {
            AiUsage::record($lineId, $this->ai->lastUsage);
        }

        $json = json_decode(trim(preg_replace('/^```(json)?|```$/m', '', (string) ($answer['content'] ?? ''))), true);
        $filled = 0;
        foreach ($empty as $f) {
            if (is_array($json) && isset($json[$f->key]) && is_scalar($json[$f->key]) && $this->set($contact, $f, $json[$f->key], 'ia')) {
                $filled++;
            }
        }
        if ($filled) {
            $contact->save();
        }

        return $filled;
    }

    /** Líneas para el bot: solo columnas que el bot puede ver y que tienen valor. */
    public function forBot(Contact $contact): array
    {
        return $this->fields()->filter->visible_to_bot
            ->map(fn ($f) => ($v = $contact->client_data[$f->key]['v'] ?? null) ? "- {$f->label}: {$v}" : null)
            ->filter()->values()->all();
    }
}
