<?php

namespace App\Services;

use App\Models\AiUsage;
use App\Models\ClientField;
use App\Models\Contact;
use App\Models\ContactMembership;
use App\Models\ContactType;
use App\Models\Message;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Ficha de un contacto en una pestaña (Clientes, Proveedores…): llena, valida y entrega los datos
 * de las columnas de esa pestaña. Cada pestaña tiene sus propias columnas y datos.
 * Orden de confianza: manual (lo escribió una persona; nunca se sobrescribe) > ia > lead > chat.
 */
class ClientProfile
{
    /** @var array<int, Collection> columnas por pestaña */
    private array $fields = [];

    public function __construct(private AiClient $ai) {}

    public function fields(?int $typeId = null): Collection
    {
        $typeId ??= ContactType::clients()->id;

        return $this->fields[$typeId] ??= ClientField::ordered($typeId);
    }

    /** {clave: {value, src}} solo con las columnas que existen en su pestaña. */
    public function values(ContactMembership $m): array
    {
        $data = (array) $m->data;
        $out = [];
        foreach ($this->fields($m->contact_type_id) as $f) {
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
    public function set(ContactMembership $m, ClientField $f, mixed $value, string $src): bool
    {
        $data = (array) $m->data;
        $current = $data[$f->key] ?? null;
        if ($src !== 'manual' && ($current['src'] ?? null) === 'manual' && ($current['v'] ?? '') !== '') {
            return false;
        }
        $norm = $this->normalize($f, $value);
        if ($norm === null) {
            if ($src === 'manual' && $current) {
                unset($data[$f->key]); // la persona lo borró
                $m->data = $data;

                return true;
            }

            return false;
        }
        if (($current['v'] ?? null) === $norm && ($current['src'] ?? null) === $src) {
            return false;
        }
        $data[$f->key] = ['v' => $norm, 'src' => $src];
        $m->data = $data;

        return true;
    }

    /**
     * Llenado automático y gratis (sin IA): primero de los datos de sus leads, después de los
     * mensajes del cliente por patrón (correo, RUC/DNI, teléfono). No toca lo que editó una persona.
     */
    public function autofill(ContactMembership $m): int
    {
        $contact = $m->contact;
        $changed = 0;
        $leads = $contact->leads()->latest('id')->get(['id', 'data']);
        $texts = null;

        foreach ($this->fields($m->contact_type_id) as $f) {
            $current = $m->data[$f->key] ?? null;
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
            if ($found !== null && $this->set($m, $f, $found, $src)) {
                $changed++;
            }
        }
        if ($changed) {
            $m->save();
        }

        return $changed;
    }

    /** Completa sus fichas en todas las pestañas donde está. */
    public function autofillContact(Contact $contact): int
    {
        return $contact->memberships()->with('contact')->get()->sum(fn ($m) => $this->autofill($m));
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
    public function detectWithAi(ContactMembership $m): int
    {
        $contact = $m->contact;
        $empty = $this->fields($m->contact_type_id)->filter(fn ($f) => empty($m->data[$f->key]['v'] ?? null));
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
            if (is_array($json) && isset($json[$f->key]) && is_scalar($json[$f->key]) && $this->set($m, $f, $json[$f->key], 'ia')) {
                $filled++;
            }
        }
        if ($filled) {
            $m->save();
        }

        return $filled;
    }

    /** Líneas para el bot (ficha de Clientes): solo columnas que el bot puede ver y que tienen valor. */
    public function forBot(Contact $contact): array
    {
        $m = $contact->clientMembership();
        if (! $m) {
            return [];
        }

        return $this->fields($m->contact_type_id)->filter->visible_to_bot
            ->map(fn ($f) => ($v = $m->data[$f->key]['v'] ?? null) ? "- {$f->label}: {$v}" : null)
            ->filter()->values()->all();
    }

    /**
     * Pasar un contacto de una pestaña a otra: se conservan los datos de las columnas que existen
     * en las dos (misma clave o mismo nombre); el resto se descarta.
     */
    public function move(ContactMembership $m, ContactType $to): ContactMembership
    {
        $from = $this->fields($m->contact_type_id)->keyBy('key');
        $targets = $this->fields($to->id);
        $data = [];
        foreach ((array) $m->data as $key => $entry) {
            $label = mb_strtolower(trim((string) $from->get($key)?->label));
            $target = $targets->first(fn ($f) => $f->key === $key || ($label !== '' && mb_strtolower(trim($f->label)) === $label));
            if ($target && $this->normalize($target, $entry['v'] ?? null) !== null) {
                $data[$target->key] = $entry;
            }
        }
        $m->update(['contact_type_id' => $to->id, 'data' => $data ?: null]);

        return $m->fresh();
    }
}
