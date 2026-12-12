<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\User;
use App\Support\Present;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Clientes recurrentes: contactos que una persona del equipo marcó como clientes después de atenderlos.
 * Su historial se arma con los leads que ya existen (no se copia nada a otra tabla).
 */
class ClientController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $clients = $this->filtered($request)
            ->with('leads:id,contact_id,data')
            ->paginate(25)->withQueryString();

        $clients->getCollection()->transform(fn (Contact $c) => Present::client($c) + $c->leadDetails() + [
            'requests' => $c->leads_count,
            'won' => $c->won_count,
            'lastContact' => $c->conversations_max_last_message_at ? \Illuminate\Support\Carbon::parse($c->conversations_max_last_message_at)->diffForHumans() : null,
        ]);

        return Inertia::render('Clients/Index', [
            'clients' => $clients,
            'ratings' => Present::ratings(),
            'filters' => $request->only(['q', 'calificacion']),
            'total' => $this->visible($user)->count(),
            'stats' => $this->stats($user),
        ]);
    }

    /** Excel (CSV) con los clientes de los filtros actuales. */
    public function export(Request $request)
    {
        $clients = $this->filtered($request)->with('leads:id,contact_id,data,interest,status,created_at')->get();
        $name = 'clientes-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($clients) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM para que Excel lea tildes
            fputcsv($out, ['Nombre', 'Teléfono', 'Correo', 'RUC / DNI', 'Calificación', 'Cliente desde', 'Pedidos', 'Concretados', 'Último pedido', 'Fecha último pedido', 'Último contacto', 'Notas'], ';');
            foreach ($clients as $c) {
                $details = $c->leadDetails();
                $last = $c->leads->sortByDesc('id')->first();
                fputcsv($out, [
                    $c->name, $c->phone, $details['email'], $details['document'], $c->ratingLabel() ?? 'Sin calificar',
                    $c->client_since?->format('d/m/Y'), $c->leads_count, $c->won_count,
                    $last?->interest, $last?->created_at?->format('d/m/Y'),
                    $c->conversations_max_last_message_at ? \Illuminate\Support\Carbon::parse($c->conversations_max_last_message_at)->format('d/m/Y H:i') : null,
                    $c->client_notes,
                ], ';');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Lista con los filtros de la pantalla (la usan la tabla y la exportación). */
    private function filtered(Request $request): Builder
    {
        return $this->visible($request->user())
            ->withCount(['leads', 'leads as won_count' => fn ($q) => $q->where('status', 'ganado')])
            ->withMax('conversations', 'last_message_at')
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('phone', 'like', "%{$t}%")))
            ->when($request->calificacion, fn ($q, $r) => $r === 'sin' ? $q->whereNull('client_rating') : $q->where('client_rating', $r))
            ->orderByDesc('conversations_max_last_message_at');
    }

    /**
     * Cuadro de todos los clientes visibles: cuántos concretan, recurrentes, calificaciones
     * y lo más pedido entre los pedidos concretados (por categoría del catálogo; si no tiene, por el interés).
     */
    private function stats(User $user): array
    {
        $ids = $this->visible($user)->pluck('id');
        $leads = Lead::whereIn('contact_id', $ids)->get(['id', 'contact_id', 'status', 'interest', 'category_id']);
        $wonBy = $leads->where('status', 'ganado')->countBy('contact_id');

        $won = $leads->where('status', 'ganado');
        $groups = [];
        foreach ($won as $l) {
            $key = $l->category_id ? 'c' . $l->category_id : 'i' . \Illuminate\Support\Str::of((string) $l->interest)->lower()->squish()->ascii()->limit(60, '');
            if ($key === 'i') {
                continue;
            }
            $groups[$key] ??= ['label' => null, 'category' => (bool) $l->category_id, 'id' => $l->category_id, 'count' => 0, 'sample' => $l->interest];
            $groups[$key]['count']++;
        }
        $top = collect($groups)->sortByDesc('count')->take(8)->map(function ($g) {
            $g['label'] = $g['category'] ? (\App\Models\Category::find($g['id'])?->fullName() ?? $g['sample']) : \Illuminate\Support\Str::ucfirst((string) $g['sample']);
            unset($g['sample'], $g['id']);

            return $g;
        })->values();

        return [
            'total' => $ids->count(),
            'buyers' => $wonBy->count(),
            'recurrent' => $wonBy->filter(fn ($n) => $n >= 2)->count(),
            'avgRequests' => $ids->count() ? round($leads->count() / $ids->count(), 1) : 0,
            'wonTotal' => $won->count(),
            // Cómo terminaron sus atenciones (se registra al reactivar el bot o al cambiar el estado del lead)
            'attentions' => collect(\App\Models\Lead::OUTCOMES)->keys()->map(fn ($s) => [
                'value' => $s, 'label' => \App\Models\Lead::STATUSES[$s], 'count' => $leads->where('status', $s)->count(),
            ])->values(),
            'ratings' => collect(Contact::RATINGS)->map(fn ($label, $value) => [
                'value' => $value, 'label' => $label, 'tone' => Present::RATING_TONES[$value],
                'count' => Contact::whereIn('id', $ids)->where('client_rating', $value)->count(),
            ])->values()->push(['value' => 'sin', 'label' => 'Sin calificar', 'tone' => 'quiet', 'count' => Contact::whereIn('id', $ids)->whereNull('client_rating')->count()]),
            'top' => $top,
            'topUncategorized' => $won->whereNull('category_id')->count(),
        ];
    }

    public function show(Request $request, Contact $contact)
    {
        abort_unless($contact->is_client && $this->canSee($request->user(), $contact), 404);
        $user = $request->user();

        $leads = $contact->leads()->with('line', 'assignee', 'profile', 'category')->latest('id')->get();
        $conversations = $contact->conversations()->visibleTo($user)->with('line', 'assignee')->orderByDesc('last_message_at')->get();

        return Inertia::render('Clients/Show', [
            'client' => Present::client($contact->load('markedBy')) + $contact->leadDetails() + [
                'markedBy' => $contact->markedBy?->name,
                'channel' => $contact->channel,
            ],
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
        ]);
    }

    /** Guardar como cliente (o actualizar su calificación y notas). */
    public function store(Request $request, Contact $contact)
    {
        abort_unless($this->canSee($request->user(), $contact), 403);

        $data = $request->validate([
            'rating' => ['nullable', Rule::in(array_keys(Contact::RATINGS))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        $new = ! $contact->is_client;
        $contact->fill([
            'is_client' => true,
            'client_rating' => $data['rating'] ?? null,
            'client_notes' => $data['notes'] ?? null,
        ]);
        if (! empty($data['name'])) {
            $contact->name = $data['name'];
        }
        if ($new) {
            $contact->client_since = now();
            $contact->client_marked_by = $request->user()->id;
            // Si estaba como número personal, deja de estarlo: ahora es cliente
            $contact->personal_mode = null;
        }
        $contact->save();
        if ($new) {
            $contact->syncPersonalConversations();
        }

        return back()->with('ok', $new ? 'Guardado como cliente. El bot lo reconocerá cuando vuelva a escribir.' : 'Cliente actualizado.');
    }

    /** Quitar de clientes (sus conversaciones y leads se conservan). */
    public function destroy(Request $request, Contact $contact)
    {
        abort_unless($this->canSee($request->user(), $contact), 403);

        $contact->update([
            'is_client' => false, 'client_rating' => null, 'client_notes' => null,
            'client_since' => null, 'client_marked_by' => null,
        ]);

        return $request->boolean('stay')
            ? back()->with('ok', 'Ya no figura como cliente.')
            : redirect()->route('clients.index')->with('ok', 'Ya no figura como cliente.');
    }

    /** Admin: todos. Asesor: los clientes con alguna conversación que él puede ver. */
    private function visible(User $user): Builder
    {
        return Contact::clients()->when(! $user->isAdmin(), fn ($q) => $q->whereHas('conversations', fn ($c) => $c->visibleTo($user)));
    }

    private function canSee(User $user, Contact $contact): bool
    {
        return $user->isAdmin() || $contact->conversations()->visibleTo($user)->exists();
    }
}
