<?php

namespace App\Http\Controllers;

use App\Models\AiUsage;
use App\Models\BotProfile;
use App\Models\User;
use App\Models\WhatsAppLine;
use App\Services\Reassignment;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class LineController extends Controller
{
    public function index()
    {
        $lines = WhatsAppLine::with(['profile', 'returningProfile', 'users'])->withCount(['leads', 'conversations'])->orderBy('name')->get();

        $usage = AiUsage::where('date', '>=', now()->startOfMonth()->toDateString())
            ->selectRaw('whatsapp_line_id, sum(total_tokens) as tokens, sum(requests) as requests')
            ->groupBy('whatsapp_line_id')->get()->keyBy('whatsapp_line_id');

        return Inertia::render('Lines/Index', [
            'lines' => $lines->map(fn ($l) => [
                'id' => $l->id,
                'name' => $l->name,
                'display_phone' => $l->display_phone,
                'phone_number_id' => $l->phone_number_id,
                'hasToken' => (bool) $l->access_token,
                'bot_profile_id' => $l->bot_profile_id,
                'returning_profile_id' => $l->returning_profile_id,
                'returningProfile' => $l->returningProfile?->name,
                'profile' => $l->profile?->name,
                'bot_active' => $l->bot_active,
                'active' => $l->active,
                'connected' => $l->isConnected(),
                'users' => $l->users->pluck('id'),
                'userNames' => $l->users->pluck('name'),
                'leads' => $l->leads_count,
                'conversations' => $l->conversations_count,
                'tokens' => (int) ($usage[$l->id]->tokens ?? 0),
                'requests' => (int) ($usage[$l->id]->requests ?? 0),
            ]),
            'profiles' => BotProfile::orderBy('name')->get(['id', 'name']),
            'users' => User::where('active', true)->orderBy('name')->get()->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->roleLabel()]),
            'webhookUrl' => url('/webhook/whatsapp'),
            'defaultProfile' => BotProfile::fallback()?->id,
        ]);
    }

    public function store(Request $request)
    {
        $line = WhatsAppLine::create($this->validated($request));
        $line->users()->sync($request->input('users', []));

        return back()->with('ok', "Línea «{$line->name}» creada.");
    }

    public function update(Request $request, WhatsAppLine $line)
    {
        $line->update($this->validated($request, $line));
        $line->users()->sync($request->input('users', []));

        return back()->with('ok', "Línea «{$line->name}» actualizada.");
    }

    /** Elimina la línea pasando sus chats y leads a la línea que elija el admin. */
    public function destroy(Request $request, WhatsAppLine $line, Reassignment $reassign)
    {
        $hasHistory = $line->conversations()->exists() || $line->leads()->exists();

        if ($hasHistory) {
            $data = $request->validate([
                'target_id' => ['required', 'integer', Rule::exists('whatsapp_lines', 'id')->whereNull('deleted_at'), Rule::notIn([$line->id])],
            ], [
                'target_id.required' => 'Elige a qué línea pasan sus conversaciones y leads.',
                'target_id.not_in' => 'Elige otra línea como destino.',
            ]);
            $target = WhatsAppLine::findOrFail($data['target_id']);
            $moved = $reassign->deleteLine($line, $target, $request->boolean('move_sellers', true));

            return back()->with('ok', "Línea «{$line->name}» eliminada. {$moved['conversations']} conversaciones y {$moved['leads']} leads pasaron a «{$target->name}».");
        }

        $line->users()->detach();
        $line->forceFill(['phone_number_id' => null, 'access_token' => null, 'active' => false])->save();
        $line->delete();

        return back()->with('ok', "Línea «{$line->name}» eliminada.");
    }

    private function validated(Request $request, ?WhatsAppLine $line = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'display_phone' => ['nullable', 'string', 'max:30'],
            'phone_number_id' => ['nullable', 'string', 'max:50', Rule::unique('whatsapp_lines', 'phone_number_id')->ignore($line?->id)],
            'access_token' => ['nullable', 'string'],
            'bot_profile_id' => ['required', 'exists:bot_profiles,id'],
            'returning_profile_id' => ['nullable', 'exists:bot_profiles,id'],
            'users' => ['nullable', 'array'],
            'users.*' => ['integer', 'exists:users,id'],
        ], [
            'phone_number_id.unique' => 'Ese Phone Number ID ya está registrado en otra línea.',
            'bot_profile_id.required' => 'Elige el perfil de bot que usará esta línea.',
        ]);

        unset($data['users']);
        $data['bot_active'] = $request->boolean('bot_active');
        $data['active'] = $request->boolean('active');
        $data['phone_number_id'] = ($data['phone_number_id'] ?? null) ?: null;
        $data['returning_profile_id'] = $data['returning_profile_id'] ?? null ?: null;

        // Token vacío = conservar el actual (o borrarlo si se marcó la casilla)
        if (empty($data['access_token'])) {
            unset($data['access_token']);
            if ($request->boolean('clear_token')) {
                $data['access_token'] = null;
            }
        }

        return $data;
    }
}
