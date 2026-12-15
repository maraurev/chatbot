<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\WhatsAppLine;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Números personales (familiares, conocidos): el bot no los atiende.
 * - silenciar: el mensaje llega a la bandeja "Personales" del panel, sin IA, sin lead, sin bolsa.
 * - ignorar: no se guarda nada (spam, gente que molesta).
 * Solo administradores.
 */
class PersonalNumberController extends Controller
{
    public function index()
    {
        $numbers = Contact::personal()->withMax('conversations', 'last_message_at')->orderBy('personal_note')->orderBy('phone')->get();

        return Inertia::render('PersonalNumbers/Index', [
            'numbers' => $numbers->map(fn (Contact $c) => [
                'id' => $c->id,
                'phone' => $c->phone,
                'note' => $c->personal_note,
                'name' => $c->name,
                'mode' => $c->personal_mode,
                'lines' => array_map('intval', $c->personal_lines ?? []),
                'lastMessage' => $c->conversations_max_last_message_at ? \Illuminate\Support\Carbon::parse($c->conversations_max_last_message_at)->diffForHumans() : null,
            ]),
            'lines' => WhatsAppLine::orderBy('name')->get(['id', 'name']),
            'modes' => collect(Contact::PERSONAL_MODES)->map(fn ($label, $value) => compact('value', 'label'))->values(),
            'retentionDays' => (int) \App\Models\Setting::get('retention_personal_days', \App\Console\Commands\PurgeOldData::DEFAULT_PERSONAL_DAYS),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $phone = Contact::normalizePhone($data['phone']);

        $contact = Contact::firstOrNew(['phone' => $phone], ['channel' => 'whatsapp']);
        if ($contact->exists && $contact->personal_mode) {
            return back()->withErrors(['phone' => 'Ese número ya está en la lista.']);
        }
        $this->apply($contact, $data);

        return back()->with('ok', 'Número agregado: el bot ya no lo atenderá.');
    }

    public function update(Request $request, Contact $contact)
    {
        abort_unless($contact->isPersonal(), 404);
        $data = $this->validated($request, $contact);
        $this->apply($contact, $data);

        return back()->with('ok', 'Número actualizado.');
    }

    public function destroy(Contact $contact)
    {
        $contact->update(['personal_mode' => null, 'personal_note' => null, 'personal_lines' => null]);
        $contact->syncPersonalConversations();

        return back()->with('ok', 'El bot volverá a atender este número.');
    }

    /** Desde una conversación: "No atender con el bot" (silenciar en todas las líneas) o deshacerlo. */
    public function fromConversation(Request $request, Conversation $conversation)
    {
        $contact = $conversation->contact;

        if ($request->boolean('undo')) {
            return $this->destroy($contact);
        }

        $contact->fill([
            'personal_mode' => 'silenciar',
            'personal_note' => $request->input('note') ?: $contact->personal_note,
            'personal_lines' => null,
        ])->save();
        $contact->memberships()->get()->each->delete(); // un familiar no es cliente ni proveedor
        $contact->syncPersonalConversations();

        return back()->with('ok', 'Listo: el bot no atenderá este número. Sus mensajes quedan en Conversaciones › Personales.');
    }

    private function validated(Request $request, ?Contact $contact = null): array
    {
        return $request->validate([
            'phone' => [$contact ? 'nullable' : 'required', 'string', 'max:30', 'regex:/^[+\d\s().-]{6,}$/'],
            'note' => ['nullable', 'string', 'max:255'],
            'mode' => ['required', Rule::in(array_keys(Contact::PERSONAL_MODES))],
            'lines' => ['nullable', 'array'],
            'lines.*' => ['integer', 'exists:whatsapp_lines,id'],
        ], [
            'phone.required' => 'Escribe el número.',
            'phone.regex' => 'Escribe un número válido, con código de país (ej. 51 987 654 321).',
        ]);
    }

    private function apply(Contact $contact, array $data): void
    {
        $contact->fill([
            'personal_mode' => $data['mode'],
            'personal_note' => $data['note'] ?? null,
            'personal_lines' => ! empty($data['lines']) ? array_values(array_map('intval', $data['lines'])) : null,
        ])->save();
        $contact->memberships()->get()->each->delete();
        $contact->syncPersonalConversations();
    }
}
