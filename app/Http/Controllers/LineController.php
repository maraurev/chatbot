<?php

namespace App\Http\Controllers;

use App\Models\AiUsage;
use App\Models\BotProfile;
use App\Models\User;
use App\Models\WhatsAppLine;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Números de WhatsApp de la empresa (solo administradores). */
class LineController extends Controller
{
    public function index()
    {
        $lines = WhatsAppLine::with(['profile', 'users'])->withCount('leads')->orderBy('name')->get();

        $usage = AiUsage::where('date', '>=', now()->startOfMonth()->toDateString())
            ->selectRaw('whatsapp_line_id, sum(total_tokens) as tokens, sum(requests) as requests')
            ->groupBy('whatsapp_line_id')->get()->keyBy('whatsapp_line_id');

        return view('lines.index', [
            'lines' => $lines,
            'usage' => $usage,
            'webhookUrl' => url('/webhook/whatsapp'),
        ]);
    }

    public function create()
    {
        return $this->form(new WhatsAppLine(['active' => true, 'bot_active' => true, 'bot_profile_id' => BotProfile::fallback()?->id]));
    }

    public function store(Request $request)
    {
        $line = WhatsAppLine::create($this->validated($request));
        $line->users()->sync($request->input('users', []));

        return redirect()->route('lines.index')->with('ok', "Línea «{$line->name}» creada.");
    }

    public function edit(WhatsAppLine $line)
    {
        return $this->form($line);
    }

    public function update(Request $request, WhatsAppLine $line)
    {
        $line->update($this->validated($request, $line));
        $line->users()->sync($request->input('users', []));

        return redirect()->route('lines.index')->with('ok', "Línea «{$line->name}» actualizada.");
    }

    public function destroy(WhatsAppLine $line)
    {
        if ($line->conversations()->exists()) {
            return back()->with('error', 'Esta línea ya tiene conversaciones y leads. En lugar de eliminarla, desactívala para conservar el historial.');
        }

        $line->delete();

        return back()->with('ok', 'Línea eliminada.');
    }

    private function form(WhatsAppLine $line)
    {
        return view('lines.form', [
            'line' => $line,
            'profiles' => BotProfile::orderBy('name')->get(),
            'users' => User::where('active', true)->orderBy('name')->get(),
            'lineUsers' => $line->exists ? $line->users()->pluck('users.id')->all() : [],
        ]);
    }

    private function validated(Request $request, ?WhatsAppLine $line = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'display_phone' => ['nullable', 'string', 'max:30'],
            'phone_number_id' => ['nullable', 'string', 'max:50', Rule::unique('whatsapp_lines', 'phone_number_id')->ignore($line?->id)],
            'access_token' => ['nullable', 'string'],
            'bot_profile_id' => ['required', 'exists:bot_profiles,id'],
            'users' => ['nullable', 'array'],
            'users.*' => ['integer', 'exists:users,id'],
        ], [
            'phone_number_id.unique' => 'Ese Phone Number ID ya está registrado en otra línea.',
            'bot_profile_id.required' => 'Elige el perfil de bot que usará esta línea.',
        ]);

        unset($data['users']);
        $data['bot_active'] = $request->boolean('bot_active');
        $data['active'] = $request->boolean('active');
        $data['phone_number_id'] = $data['phone_number_id'] ?: null;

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
