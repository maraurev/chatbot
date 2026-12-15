<?php

namespace App\Http\Controllers;

use App\Models\ClientField;
use App\Models\Contact;
use App\Models\ContactMembership;
use App\Models\ContactType;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\User;
use App\Services\ClientProfile;
use App\Support\Present;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Contactos por pestañas (Clientes, Proveedores, Transportistas…). Cada pestaña es su propia tabla:
 * columnas, calificación, notas, gráficos y exportación. Un contacto puede estar en varias pestañas.
 * Los marca una persona del equipo; el historial sale de los leads que ya existen.
 */
class ClientController extends Controller
{
    public function index(Request $request, ClientProfile $profile)
    {
        $user = $request->user();
        $types = ContactType::ordered();
        $type = $this->currentType($request, $types);

        $members = $this->filtered($request, $type)->paginate(25)->withQueryString();
        $members->getCollection()->transform(fn (ContactMembership $m) => $this->row($m, $profile));

        return Inertia::render('Clients/Index', [
            'types' => $types->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'singular' => $t->singular(), 'isSystem' => $t->is_system,
                'count' => $this->visible($user, $t)->count(),
            ]),
            'type' => ['id' => $type->id, 'name' => $type->name, 'singular' => $type->singular(), 'isSystem' => $type->is_system, 'charts' => $this->chartsOf($type)],
            'clients' => $members,
            'ratings' => Present::ratings(),
            'filters' => $request->only(['tipo', 'q', 'calificacion', 'desde', 'hasta']),
            'total' => $this->visible($user, $type)->count(),
            'stats' => $this->stats($user, $type),
            'fields' => $this->fieldsForUi($type->id),
            'fieldTypes' => ClientField::TYPES,
            'chartOptions' => $this->chartOptions($type),
        ]);
    }

    private function row(ContactMembership $m, ClientProfile $profile): array
    {
        $c = $m->contact;

        return [
            'id' => $c->id,
            'membershipId' => $m->id,
            'name' => $c->name,
            'phone' => $c->phone,
            'rating' => $m->rating,
            'ratingLabel' => $m->ratingLabel(),
            'ratingTone' => Present::RATING_TONES[$m->rating] ?? 'quiet',
            'since' => $m->since?->format('d/m/Y'),
            'data' => $profile->values($m),
            'requests' => $m->leads_count ?? 0,
            'won' => $m->won_count ?? 0,
            'lastContact' => $m->last_message_at ? Carbon::parse($m->last_message_at)->diffForHumans() : null,
            'otherTypes' => $c->memberships->where('contact_type_id', '!=', $m->contact_type_id)->map(fn ($o) => $o->type?->singular())->filter()->values(),
        ];
    }

    /** Pestaña elegida (?tipo=) o la primera. */
    private function currentType(Request $request, $types): ContactType
    {
        return $types->firstWhere('id', (int) $request->query('tipo')) ?? $types->first() ?? ContactType::clients();
    }

    /** Excel (CSV) de la pestaña con los filtros actuales. */
    public function export(Request $request, ClientProfile $profile)
    {
        $type = $this->currentType($request, ContactType::ordered());
        $members = $this->filtered($request, $type)->get();
        $fields = ClientField::ordered($type->id);
        $name = Str::slug($type->name) . '-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($members, $fields) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM para que Excel lea tildes
            fputcsv($out, ['Nombre', 'Teléfono', ...$fields->pluck('label')->all(), 'Calificación', 'Desde', 'Pedidos', 'Concretados', 'Último pedido', 'Fecha último pedido', 'Último contacto', 'Notas'], ';');
            foreach ($members as $m) {
                $c = $m->contact;
                $last = $c->leads()->latest('id')->first(['interest', 'created_at']);
                fputcsv($out, [
                    $c->name, $c->phone, ...$fields->map(fn ($f) => $m->data[$f->key]['v'] ?? null)->all(), $m->ratingLabel() ?? 'Sin calificar',
                    $m->since?->format('d/m/Y'), $m->leads_count, $m->won_count,
                    $last?->interest, $last?->created_at?->format('d/m/Y'),
                    $m->last_message_at ? Carbon::parse($m->last_message_at)->format('d/m/Y H:i') : null,
                    $m->notes,
                ], ';');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Ficha del contacto: una sección por cada pestaña donde está. */
    public function show(Request $request, Contact $contact, ClientProfile $profile)
    {
        $user = $request->user();
        abort_unless($contact->memberships()->exists() && $this->canSee($user, $contact), 404);

        $leads = $contact->leads()->with('line', 'assignee', 'profile', 'category')->latest('id')->get();
        $conversations = $contact->conversations()->visibleTo($user)->with('line', 'assignee')->orderByDesc('last_message_at')->get();
        $memberships = $contact->memberships()->with('type', 'markedBy')->get()->sortBy(fn ($m) => [$m->type?->sort, $m->contact_type_id])->values();

        return Inertia::render('Clients/Show', [
            'client' => Present::client($contact) + ['channel' => $contact->channel],
            'sections' => $memberships->map(fn (ContactMembership $m) => [
                'typeId' => $m->contact_type_id,
                'type' => $m->type?->name,
                'singular' => $m->type?->singular(),
                'rating' => $m->rating,
                'ratingLabel' => $m->ratingLabel(),
                'ratingTone' => Present::RATING_TONES[$m->rating] ?? 'quiet',
                'notes' => $m->notes,
                'since' => $m->since?->format('d/m/Y'),
                'markedBy' => $m->markedBy?->name,
                'data' => $profile->values($m),
                'fields' => $this->fieldsForUi($m->contact_type_id),
            ]),
            'types' => ContactType::ordered()->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'singular' => $t->singular()]),
            'leads' => $leads->map(fn (Lead $l) => [
                'id' => $l->id,
                'date' => $l->created_at?->format('d/m/Y'),
                'interest' => $l->interest,
                'category' => $l->category?->fullName(),
                'summary' => $l->summary,
                'status' => $l->status,
                'line' => $l->line?->name,
                'assignee' => $l->assignee?->name,
                'canOpen' => $l->canBeSeenBy($user),
            ]),
            'conversations' => $conversations->map(fn (Conversation $c) => [
                'id' => $c->id,
                'line' => $c->line?->name,
                'assignee' => $c->assignee?->name,
                'when' => $c->last_message_at?->diffForHumans(),
            ]),
            'stats' => [
                'requests' => $leads->count(),
                'won' => $leads->where('status', 'ganado')->count(),
                'lost' => $leads->where('status', 'perdido')->count(),
                'complaints' => $leads->where('status', 'reclamo')->count(),
                'remarks' => $leads->where('status', 'observacion')->count(),
            ],
            'ratings' => Present::ratings(),
            'fieldTypes' => ClientField::TYPES,
        ]);
    }

    /** Guardar como… (cliente, proveedor…) o actualizar su calificación y notas en esa pestaña. */
    public function store(Request $request, Contact $contact, ClientProfile $profile)
    {
        abort_unless($this->canSee($request->user(), $contact), 403);

        $data = $request->validate([
            'type_id' => ['nullable', 'integer', 'exists:contact_types,id'],
            'rating' => ['nullable', Rule::in(array_keys(Contact::RATINGS))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);
        $type = ! empty($data['type_id']) ? ContactType::find($data['type_id']) : ContactType::clients();

        if (! empty($data['name'])) {
            $contact->update(['name' => $data['name']]);
        }
        $m = ContactMembership::firstOrNew(['contact_type_id' => $type->id, 'contact_id' => $contact->id]);
        $new = ! $m->exists;
        $m->fill(['rating' => $data['rating'] ?? null, 'notes' => $data['notes'] ?? null]);
        if ($new) {
            $m->since = now();
            $m->marked_by = $request->user()->id;
            // Si estaba como número personal, deja de estarlo
            if ($contact->personal_mode) {
                $contact->update(['personal_mode' => null]);
                $contact->syncPersonalConversations();
            }
        }
        $m->save();
        if ($new) {
            $profile->autofill($m->load('contact')); // correo, RUC… de sus pedidos y mensajes
        }

        return back()->with('ok', $new
            ? "Guardado en {$type->name}." . ($type->is_system ? ' El bot lo reconocerá cuando vuelva a escribir.' : '')
            : "{$type->singular()} actualizado.");
    }

    /** Quitar de una pestaña (sus conversaciones y leads se conservan). */
    public function destroy(Request $request, Contact $contact)
    {
        abort_unless($this->canSee($request->user(), $contact), 403);
        $type = $request->filled('type_id') ? ContactType::findOrFail($request->input('type_id')) : ContactType::clients();

        ContactMembership::where('contact_type_id', $type->id)->where('contact_id', $contact->id)->get()->each->delete();
        $msg = "Ya no figura en {$type->name}.";

        if ($request->boolean('stay') || $contact->memberships()->exists()) {
            return $request->boolean('stay') ? back()->with('ok', $msg) : redirect()->route('clients.show', $contact)->with('ok', $msg);
        }

        return redirect()->route('clients.index', ['tipo' => $type->id])->with('ok', $msg);
    }

    /** Pasar de una pestaña a otra (por si se registró por equivocación). */
    public function move(Request $request, Contact $contact, ClientProfile $profile)
    {
        abort_unless($this->canSee($request->user(), $contact), 403);
        $data = $request->validate([
            'from' => ['required', 'integer', 'exists:contact_types,id'],
            'to' => ['required', 'integer', 'different:from', 'exists:contact_types,id'],
        ], ['to.different' => 'Elige una pestaña distinta.']);

        $m = ContactMembership::where('contact_type_id', $data['from'])->where('contact_id', $contact->id)->firstOrFail();
        $to = ContactType::find($data['to']);
        if (ContactMembership::where('contact_type_id', $to->id)->where('contact_id', $contact->id)->exists()) {
            return back()->withErrors(['to' => "Ya está en {$to->name}. Si quieres, quítalo de esta pestaña."]);
        }
        $profile->autofill($profile->move($m, $to)->load('contact'));

        return back()->with('ok', "Movido a {$to->name}.");
    }

    /** Editar la ficha a mano en una pestaña (lo manual nunca se sobrescribe con lo detectado). */
    public function updateData(Request $request, Contact $contact, ClientProfile $profile)
    {
        $m = $this->membership($request, $contact);
        $input = (array) $request->input('data', []);
        $errors = [];

        foreach ($profile->fields($m->contact_type_id) as $f) {
            if (! array_key_exists($f->key, $input)) {
                continue;
            }
            $value = $input[$f->key];
            if (trim((string) $value) !== '' && $profile->normalize($f, $value) === null) {
                $errors["data.{$f->key}"] = match ($f->type) {
                    'email' => 'Escribe un correo válido.',
                    'document' => 'El RUC tiene 11 dígitos y el DNI 8.',
                    'phone' => 'Escribe un teléfono válido.',
                    'number' => 'Escribe un número.',
                    'date' => 'Escribe una fecha válida.',
                    'select' => 'Elige una de las opciones.',
                    default => 'Valor no válido.',
                };
                continue;
            }
            $profile->set($m, $f, $value, 'manual');
        }
        if ($errors) {
            return back()->withErrors($errors);
        }
        $m->save();
        if ($request->filled('name')) {
            $contact->update(['name' => Str::limit($request->input('name'), 255, '')]);
        }

        return back()->with('ok', 'Ficha guardada.');
    }

    /** Botón "Detectar con IA": completa las columnas vacías de esa pestaña leyendo la conversación. */
    public function detect(Request $request, Contact $contact, ClientProfile $profile)
    {
        $m = $this->membership($request, $contact)->load('contact');
        $free = $profile->autofill($m);
        try {
            $ai = $profile->detectWithAi($m->fresh('contact'));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'La IA no pudo revisar la conversación ahora. Inténtalo en un momento.' . ($free ? " Igual se completaron {$free} datos." : ''));
        }
        $n = $free + $ai;

        return back()->with($n ? 'ok' : 'error', $n
            ? "Se completaron {$n} " . ($n === 1 ? 'dato' : 'datos') . '. Revisa que estén bien.'
            : 'No encontré datos nuevos en la conversación. Puedes escribirlos a mano.');
    }

    private function membership(Request $request, Contact $contact): ContactMembership
    {
        abort_unless($this->canSee($request->user(), $contact), 404);
        $typeId = (int) ($request->input('type_id') ?: ContactType::clients()->id);

        return ContactMembership::where('contact_type_id', $typeId)->where('contact_id', $contact->id)->firstOrFail();
    }

    /** Lista de la pestaña con los filtros de la pantalla (la usan la tabla y la exportación). */
    private function filtered(Request $request, ContactType $type): Builder
    {
        $lastMessage = Conversation::selectRaw('max(last_message_at)')->whereColumn('conversations.contact_id', 'contact_memberships.contact_id');
        $leads = fn ($status = null) => Lead::selectRaw('count(*)')->whereColumn('leads.contact_id', 'contact_memberships.contact_id')->when($status, fn ($q) => $q->where('status', $status));

        return $this->visible($request->user(), $type)
            ->with(['contact.memberships.type'])
            ->select('contact_memberships.*')
            ->selectSub($lastMessage, 'last_message_at')
            ->selectSub($leads(), 'leads_count')
            ->selectSub($leads('ganado'), 'won_count')
            ->when($request->q, fn ($q, $t) => $q->whereHas('contact', fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('phone', 'like', "%{$t}%")))
            ->when($request->calificacion, fn ($q, $r) => $r === 'sin' ? $q->whereNull('rating') : $q->where('rating', $r))
            ->when($request->desde, fn ($q, $d) => $q->whereDate('since', '>=', $d))
            ->when($request->hasta, fn ($q, $d) => $q->whereDate('since', '<=', $d))
            ->orderByDesc('last_message_at')->orderByDesc('id');
    }

    /** Gráficos de la pestaña: los elegidos, o los de siempre. */
    private function chartsOf(ContactType $type): array
    {
        return $type->charts ?? ['kpis', 'ratings'];
    }

    /** Opciones para "Personalizar gráficos": las fijas + una por cada columna de tipo lista. */
    private function chartOptions(ContactType $type): array
    {
        $fixed = collect(ContactType::CHARTS)->map(fn ($label, $value) => compact('value', 'label'))->values();
        $byField = ClientField::ordered($type->id)->whereIn('type', ['select', 'text'])
            ->map(fn ($f) => ['value' => "field:{$f->id}", 'label' => "Por «{$f->label}»"]);

        return $fixed->concat($byField)->values()->all();
    }

    /**
     * Cuadro de la pestaña: según los gráficos elegidos. Cuenta a los contactos de esa pestaña
     * (si alguien está en dos pestañas, cuenta en las dos).
     */
    private function stats(User $user, ContactType $type): array
    {
        $members = $this->visible($user, $type)->get(['contact_id', 'rating', 'data']);
        $ids = $members->pluck('contact_id');
        $leads = Lead::whereIn('contact_id', $ids)->get(['id', 'contact_id', 'status', 'interest', 'category_id']);
        $wonBy = $leads->where('status', 'ganado')->countBy('contact_id');
        $won = $leads->where('status', 'ganado');

        $groups = [];
        foreach ($won as $l) {
            $key = $l->category_id ? 'c' . $l->category_id : 'i' . Str::of((string) $l->interest)->lower()->squish()->ascii()->limit(60, '');
            if ($key === 'i') {
                continue;
            }
            $groups[$key] ??= ['label' => null, 'category' => (bool) $l->category_id, 'id' => $l->category_id, 'count' => 0, 'sample' => $l->interest];
            $groups[$key]['count']++;
        }
        $top = collect($groups)->sortByDesc('count')->take(8)->map(function ($g) {
            $g['label'] = $g['category'] ? (\App\Models\Category::find($g['id'])?->fullName() ?? $g['sample']) : Str::ucfirst((string) $g['sample']);
            unset($g['sample'], $g['id']);

            return $g;
        })->values();

        // Gráficos por columna (cuántos tienen cada valor)
        $byField = [];
        foreach ($this->chartsOf($type) as $chart) {
            if (! str_starts_with($chart, 'field:') || ! ($f = ClientField::find((int) substr($chart, 6))) || $f->contact_type_id !== $type->id) {
                continue;
            }
            $counts = $members->map(fn ($m) => trim((string) ($m->data[$f->key]['v'] ?? '')))->filter()
                ->countBy(fn ($v) => mb_strtolower($v))->sortDesc()->take(8);
            $labels = $members->map(fn ($m) => trim((string) ($m->data[$f->key]['v'] ?? '')))->filter()->keyBy(fn ($v) => mb_strtolower($v));
            $byField[] = [
                'id' => "field:{$f->id}",
                'title' => "Por «{$f->label}»",
                'items' => $counts->map(fn ($n, $k) => ['label' => $labels[$k] ?? $k, 'count' => $n])->values(),
                'empty' => $members->count() - $counts->sum(),
            ];
        }

        return [
            'total' => $ids->count(),
            'buyers' => $wonBy->count(),
            'recurrent' => $wonBy->filter(fn ($n) => $n >= 2)->count(),
            'avgRequests' => $ids->count() ? round($leads->count() / $ids->count(), 1) : 0,
            'wonTotal' => $won->count(),
            'attentions' => collect(Lead::OUTCOMES)->keys()->map(fn ($s) => [
                'value' => $s, 'label' => Lead::STATUSES[$s], 'count' => $leads->where('status', $s)->count(),
            ])->values(),
            'ratings' => collect(Contact::RATINGS)->map(fn ($label, $value) => [
                'value' => $value, 'label' => $label, 'tone' => Present::RATING_TONES[$value],
                'count' => $members->where('rating', $value)->count(),
            ])->values()->push(['value' => 'sin', 'label' => 'Sin calificar', 'tone' => 'quiet', 'count' => $members->whereNull('rating')->count()]),
            'top' => $top,
            'topUncategorized' => $won->whereNull('category_id')->count(),
            'byField' => $byField,
        ];
    }

    private function fieldsForUi(int $typeId): array
    {
        return ClientField::ordered($typeId)->map(fn ($f) => $f->only('id', 'label', 'key', 'type', 'options', 'visible_to_bot'))->all();
    }

    /** Admin: todos. Asesor: los contactos con alguna conversación que él puede ver. */
    private function visible(User $user, ContactType $type): Builder
    {
        return ContactMembership::query()->where('contact_type_id', $type->id)
            ->when(! $user->isAdmin(), fn ($q) => $q->whereHas('contact.conversations', fn ($c) => $c->visibleTo($user)));
    }

    private function canSee(User $user, Contact $contact): bool
    {
        return $user->isAdmin() || $contact->conversations()->visibleTo($user)->exists();
    }
}
