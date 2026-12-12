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

        $clients = $this->visible($user)
            ->withCount(['leads', 'leads as won_count' => fn ($q) => $q->where('status', 'ganado')])
            ->withMax('conversations', 'last_message_at')
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('phone', 'like', "%{$t}%")))
            ->when($request->calificacion, fn ($q, $r) => $r === 'sin' ? $q->whereNull('client_rating') : $q->where('client_rating', $r))
            ->orderByDesc('conversations_max_last_message_at')
            ->paginate(25)->withQueryString();

        $clients->getCollection()->transform(fn (Contact $c) => Present::client($c) + [
            'requests' => $c->leads_count,
            'won' => $c->won_count,
            'lastContact' => $c->conversations_max_last_message_at ? \Illuminate\Support\Carbon::parse($c->conversations_max_last_message_at)->diffForHumans() : null,
        ]);

        return Inertia::render('Clients/Index', [
            'clients' => $clients,
            'ratings' => Present::ratings(),
            'filters' => $request->only(['q', 'calificacion']),
            'total' => $this->visible($user)->count(),
        ]);
    }

    public function show(Request $request, Contact $contact)
    {
        abort_unless($contact->is_client && $this->canSee($request->user(), $contact), 404);
        $user = $request->user();

        $leads = $contact->leads()->with('line', 'assignee', 'profile')->latest('id')->get();
        $conversations = $contact->conversations()->visibleTo($user)->with('line', 'assignee')->orderByDesc('last_message_at')->get();

        return Inertia::render('Clients/Show', [
            'client' => Present::client($contact->load('markedBy')) + [
                'markedBy' => $contact->markedBy?->name,
                'channel' => $contact->channel,
            ],
            'leads' => $leads->map(fn (Lead $l) => [
                'id' => $l->id,
                'date' => $l->created_at?->format('d/m/Y'),
                'interest' => $l->interest,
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
