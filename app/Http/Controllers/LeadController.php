<?php

namespace App\Http\Controllers;

use App\Models\BotProfile;
use App\Models\Lead;
use App\Models\User;
use App\Models\WhatsAppLine;
use App\Services\LeadAssignment;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Validation\Rule;

class LeadController extends Controller
{
    /** Perfiles que este usuario puede ver como pestañas. */
    private function profilesFor(User $user)
    {
        if ($user->isAdmin()) {
            return BotProfile::orderBy('name')->get();
        }

        $ids = WhatsAppLine::whereIn('id', $user->lineIds())->pluck('bot_profile_id')
            ->merge(Lead::visibleTo($user)->distinct()->pluck('bot_profile_id'))
            ->filter()->unique();

        return BotProfile::whereIn('id', $ids)->orderBy('name')->get();
    }

    /** Líneas que el usuario puede usar como filtro. */
    private function linesFor(User $user)
    {
        return $user->isAdmin()
            ? WhatsAppLine::orderBy('name')->get()
            : WhatsAppLine::whereIn('id', $user->lineIds())->orderBy('name')->get();
    }

    /** Estados elegidos con los botones (status=ganado,reclamo). */
    private function statusesFrom(Request $request): array
    {
        return array_values(array_intersect(
            array_filter(explode(',', (string) $request->query('status'))),
            array_keys(Lead::STATUSES)
        ));
    }

    private function filtered(Request $request, ?BotProfile $profile, bool $withStatus = true)
    {
        $user = $request->user();
        $statuses = $withStatus ? $this->statusesFrom($request) : [];

        return Lead::with(['contact', 'line', 'assignee', 'profile'])
            ->visibleTo($user)
            ->when($profile, fn ($q) => $q->where('bot_profile_id', $profile->id))
            ->when($request->vista === 'mios', fn ($q) => $q->where('assigned_user_id', $user->id))
            ->when($request->vista === 'bolsa', fn ($q) => $q->whereNull('assigned_user_id'))
            ->when($request->linea, fn ($q, $l) => $q->where('whatsapp_line_id', $l))
            ->when($user->isAdmin() && $request->vendedor, fn ($q) => $q->where('assigned_user_id', $request->vendedor))
            ->when($statuses, fn ($q) => $q->whereIn('status', $statuses))
            ->when($request->q, function ($q, $term) {
                $q->where(function ($w) use ($term) {
                    $w->where('name', 'like', "%{$term}%")
                        ->orWhere('interest', 'like', "%{$term}%")
                        ->orWhere('summary', 'like', "%{$term}%")
                        ->orWhereHas('contact', fn ($c) => $c->where('phone', 'like', "%{$term}%"));
                });
            })
            ->when($request->desde, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->hasta, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest();
    }

    /** Pestaña activa: id de perfil o "todos". */
    private function currentProfile(Request $request, $profiles): ?BotProfile
    {
        $tab = $request->query('perfil');
        if ($tab === 'todos') {
            return null;
        }

        return $profiles->firstWhere('id', (int) $tab) ?? ($tab === null ? $profiles->first() : null);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $profiles = $this->profilesFor($user);
        $profile = $this->currentProfile($request, $profiles);

        $counts = Lead::visibleTo($user)->selectRaw('bot_profile_id, count(*) as total')->groupBy('bot_profile_id')->pluck('total', 'bot_profile_id');
        $poolCount = Lead::visibleTo($user)->whereNull('assigned_user_id')
            ->when($profile, fn ($q) => $q->where('bot_profile_id', $profile->id))->count();

        $leads = $this->filtered($request, $profile)->paginate(20)->withQueryString();
        // Cuántos hay de cada estado con los demás filtros (para los botones de estado)
        $statusCounts = $this->filtered($request, $profile, false)->reorder()->getQuery()
            ->select('status')->selectRaw('count(*) as n')->groupBy('status')->pluck('n', 'status');
        $leads->getCollection()->transform(fn ($l) => Present::lead($l));

        return Inertia::render('Leads/Index', [
            'leads' => $leads,
            'profiles' => $profiles->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'count' => (int) ($counts[$p->id] ?? 0)]),
            'tab' => $profile ? $profile->id : 'todos',
            'fields' => $profile ? $profile->activeFields()->get(['key', 'label']) : [],
            'totalCount' => (int) $counts->sum(),
            'poolCount' => $poolCount,
            'lines' => $this->linesFor($user)->map->only('id', 'name'),
            'sellers' => $user->isAdmin() ? User::where('active', true)->orderBy('name')->get(['id', 'name']) : [],
            'filters' => $request->only(['vista', 'q', 'linea', 'vendedor', 'status', 'desde', 'hasta']),
            'statusCounts' => $statusCounts,
        ]);
    }

    public function show(Request $request, Lead $lead)
    {
        abort_unless($lead->canBeSeenBy($request->user()), 403);

        $lead->load('contact', 'line', 'assignee', 'profile.fields');
        $conversation = $lead->conversation()?->load('messages.user');

        $fields = $lead->profile?->fields ?? collect();
        $known = $fields->pluck('key')->all();

        return Inertia::render('Leads/Show', [
            'lead' => Present::lead($lead) + [
                'notes' => $lead->notes,
                'channel' => $lead->contact?->channel,
                'profileId' => $lead->bot_profile_id,
                'taken' => $lead->taken_at?->diffForHumans(),
                'updated' => $lead->updated_at?->diffForHumans(),
            ],
            'contact' => $lead->contact ? Present::client($lead->contact) : null,
            // Para eliminar (solo admin): el lead va amarrado a su conversación
            'removal' => $request->user()->isAdmin() ? app(\App\Services\ConversationRemover::class)->preview($lead->contact_id, $lead->whatsapp_line_id) : null,
            'ratings' => Present::ratings(),
            'conversation' => $conversation ? [
                'id' => $conversation->id,
                'messages' => $conversation->messages->map(fn ($m) => Present::message($m)),
            ] : null,
            'fields' => $fields->map->only('key', 'label', 'type', 'active')->values(),
            // Datos que vienen de otro perfil (por ejemplo, tras eliminar el perfil original)
            'otherData' => (object) collect((array) $lead->data)->except($known)->all(),
            'canManage' => $this->canManage($request->user(), $lead),
            'sellers' => $this->sellersFor($lead)->map->only('id', 'name'),
        ]);
    }

    public function update(Request $request, Lead $lead)
    {
        abort_unless($this->canManage($request->user(), $lead), 403);

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'interest' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(array_keys(Lead::STATUSES))],
            'notes' => ['nullable', 'string'],
            'summary' => ['nullable', 'string'],
            'data' => ['nullable', 'array'],
        ]);

        $validated['data'] = array_filter($validated['data'] ?? [], fn ($v) => $v !== null && $v !== '');
        $lead->update($validated);

        return back()->with('ok', 'Lead actualizado.');
    }

    /** Cambia solo el estado desde la tabla de leads. */
    public function updateStatus(Request $request, Lead $lead)
    {
        if (! $this->canManage($request->user(), $lead)) {
            return back()->with('error', 'Primero toma este lead.');
        }

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Lead::STATUSES))],
        ]);
        $lead->update($data);

        return back()->with('ok', 'Estado: ' . $lead->statusLabel());
    }

    /** El asesor toma un lead de la bolsa. */
    public function take(Request $request, Lead $lead, LeadAssignment $assignment)
    {
        abort_unless($lead->canBeSeenBy($request->user()), 403);

        if (! $assignment->takeLead($lead, $request->user())) {
            return back()->with('error', 'Otro asesor ya tomó este lead.');
        }

        return back()->with('ok', 'Lead tomado: ahora es tuyo.');
    }

    /** Solo admin: reasignar o devolver a la bolsa. */
    public function assign(Request $request, Lead $lead, LeadAssignment $assignment)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate(['user_id' => ['nullable', 'exists:users,id']]);
        $user = ! empty($data['user_id']) ? User::find($data['user_id']) : null;
        $assignment->assignLead($lead, $user);

        return back()->with('ok', $user ? "Lead asignado a {$user->name}." : 'Lead devuelto a la bolsa.');
    }

    /** Exporta los leads de la pestaña y filtros actuales a CSV (se abre en Excel). */
    public function export(Request $request)
    {
        $user = $request->user();
        $profiles = $this->profilesFor($user);
        $profile = $this->currentProfile($request, $profiles);
        $fields = $profile ? $profile->fields()->get() : collect();
        $leads = $this->filtered($request, $profile)->get();

        $name = 'leads-' . ($profile ? \Illuminate\Support\Str::slug($profile->name) : 'todos') . '-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($leads, $fields, $profile) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM para que Excel lea tildes
            fputcsv($out, array_merge(
                ['ID', 'Fecha', 'Línea', 'Perfil', 'Asesor', 'Teléfono', 'Nombre', 'Interés', 'Estado'],
                $profile ? $fields->pluck('label')->all() : ['Datos'],
                ['Resumen', 'Notas']
            ), ';');

            foreach ($leads as $l) {
                $row = [
                    $l->id, $l->created_at->format('Y-m-d H:i'), $l->line?->name, $l->profile?->name,
                    $l->assignee?->name ?? 'Bolsa', $l->contact?->phone, $l->name, $l->interest, $l->statusLabel(),
                ];
                if ($profile) {
                    foreach ($fields as $f) {
                        $row[] = $l->data[$f->key] ?? '';
                    }
                } else {
                    $row[] = collect((array) $l->data)->map(fn ($v, $k) => "{$k}: {$v}")->implode(' | ');
                }
                $row[] = $l->summary;
                $row[] = $l->notes;
                fputcsv($out, $row, ';');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function canManage(User $user, Lead $lead): bool
    {
        return $user->isAdmin() || (int) $lead->assigned_user_id === (int) $user->id;
    }

    /** Asesores que pueden recibir el lead: los de su línea y los administradores. */
    private function sellersFor(Lead $lead)
    {
        return User::where('active', true)
            ->where(fn ($q) => $q->where('role', 'admin')
                ->orWhereHas('lines', fn ($l) => $l->where('whatsapp_lines.id', $lead->whatsapp_line_id)))
            ->orderBy('name')->get();
    }
}
