<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\BusinessPresets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    /** Campos editables por sección. Los secretos vacíos no sobrescriben el valor guardado. */
    public const SECTIONS = [
        'empresa' => [
            'company_name', 'company_business', 'company_description', 'company_address',
            'company_city', 'company_hours', 'company_phone', 'company_email', 'company_website',
        ],
        'bot' => ['bot_enabled', 'bot_tone', 'bot_welcome', 'bot_instructions', 'bot_fallback_message'],
        'ia' => ['ai_base_url', 'ai_api_key', 'ai_model', 'ai_temperature'],
        'whatsapp' => ['wa_phone_number_id', 'wa_access_token', 'wa_verify_token', 'wa_app_secret', 'wa_api_version'],
    ];

    public function index()
    {
        $values = [];
        foreach (self::SECTIONS as $keys) {
            foreach ($keys as $k) {
                $values[$k] = in_array($k, Setting::SECRET_KEYS, true) ? null : Setting::get($k);
            }
        }
        $secretsSet = collect(Setting::SECRET_KEYS)->mapWithKeys(fn ($k) => [$k => (bool) Setting::get($k)]);

        return view('settings.index', [
            'v' => $values,
            'secretsSet' => $secretsSet,
            'presets' => BusinessPresets::all(),
            'webhookUrl' => url('/webhook/whatsapp'),
        ]);
    }

    public function update(Request $request, string $section)
    {
        abort_unless(isset(self::SECTIONS[$section]), 404);

        $request->validate([
            'company_name' => [Rule::requiredIf($section === 'empresa'), 'nullable', 'string', 'max:255'],
            'company_email' => ['nullable', 'email'],
            'company_website' => ['nullable', 'string', 'max:255'],
            'ai_base_url' => [Rule::requiredIf($section === 'ia'), 'nullable', 'url'],
            'ai_model' => [Rule::requiredIf($section === 'ia'), 'nullable', 'string', 'max:100'],
            'ai_temperature' => ['nullable', 'numeric', 'between:0,2'],
        ]);

        foreach (self::SECTIONS[$section] as $key) {
            if ($key === 'bot_enabled') {
                Setting::set($key, $request->boolean('bot_enabled') ? '1' : '0');
                continue;
            }
            $value = $request->input($key);
            if (in_array($key, Setting::SECRET_KEYS, true) && ($value === null || $value === '')) {
                if ($request->boolean("clear_{$key}")) {
                    Setting::set($key, null);
                }
                continue; // vacío = conservar el valor actual
            }
            Setting::set($key, is_string($value) ? trim($value) : $value);
        }

        return redirect()->route('settings.index', ['tab' => $section])->with('ok', 'Configuración guardada.');
    }

    /**
     * Consulta al proveedor la lista de modelos disponibles para tu API key.
     * Así el select siempre muestra los modelos vigentes, sin nombres escritos a mano.
     */
    public function models(Request $request)
    {
        $data = $request->validate([
            'base_url' => ['required', 'url'],
            'api_key' => ['nullable', 'string'],
        ]);

        $base = rtrim($data['base_url'], '/');
        $key = $data['api_key'] ?: Setting::get('ai_api_key', env('AI_API_KEY'));
        if (! $key) {
            return response()->json(['ok' => false, 'error' => 'Primero escribe la API key.'], 422);
        }

        // Anthropic usa otros encabezados para listar modelos
        $isAnthropic = str_contains($base, 'anthropic.com');
        $http = Http::acceptJson()->timeout(20);
        $http = $isAnthropic
            ? $http->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])
            : $http->withToken($key);

        try {
            $response = $http->get($base . '/models', $isAnthropic ? ['limit' => 100] : []);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => 'No se pudo conectar: ' . $e->getMessage()], 422);
        }

        if ($response->failed()) {
            $error = $response->json('error.message') ?? $response->json('0.error.message') ?? $response->body();
            return response()->json(['ok' => false, 'error' => 'Error ' . $response->status() . ': ' . mb_substr((string) $error, 0, 300)], 422);
        }

        // Solo modelos de texto/chat: se descartan los de imagen, audio, video, embeddings, etc.
        $exclude = '/embed|tts|audio|image|imagen|whisper|dall-e|realtime|transcri|moderation|live|veo|aqa|search|computer-use|robotics|omni|translate|banana|lyria|learnlm|gemma/i';

        $models = collect($response->json('data', []))
            ->pluck('id')
            ->filter()
            ->map(fn ($id) => preg_replace('#^models/#', '', $id))
            ->reject(fn ($id) => preg_match($exclude, $id))
            ->unique()
            ->sort(SORT_NATURAL)
            ->reverse()
            ->values();

        return response()->json(['ok' => true, 'models' => $models]);
    }

    public function applyPreset(Request $request)
    {
        $data = $request->validate(['preset' => ['required', Rule::in(array_keys(BusinessPresets::all()))]]);
        BusinessPresets::apply($data['preset'], $request->boolean('with_samples'));

        return redirect()->route('settings.index', ['tab' => 'plantillas'])
            ->with('ok', 'Plantilla aplicada. Revisa los campos del lead, el catálogo y las instrucciones del bot.');
    }
}