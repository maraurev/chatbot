<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class SettingsController extends Controller
{
    /** Campos editables por sección. Los secretos vacíos no sobrescriben el valor guardado. */
    public const SECTIONS = [
        'empresa' => [
            'company_name', 'company_business', 'company_description', 'company_address',
            'company_city', 'company_hours', 'company_phone', 'company_email', 'company_website',
        ],
        'bot' => ['bot_enabled'],
        'ia' => ['ai_base_url', 'ai_api_key', 'ai_model', 'ai_temperature'],
        // El Phone Number ID y el token ahora son de cada línea (módulo Líneas)
        'whatsapp' => ['wa_verify_token', 'wa_app_secret', 'wa_api_version'],
        // Limpieza automática (días; 0 = nunca). Los clientes no se borran.
        'limpieza' => ['retention_media_days', 'retention_chat_days', 'retention_personal_days', 'retention_deletions_days'],
    ];

    private const RETENTION_DEFAULTS = [
        'retention_media_days' => \App\Console\Commands\PurgeOldData::DEFAULT_MEDIA_DAYS,
        'retention_chat_days' => \App\Console\Commands\PurgeOldData::DEFAULT_CHAT_DAYS,
        'retention_personal_days' => \App\Console\Commands\PurgeOldData::DEFAULT_PERSONAL_DAYS,
        'retention_deletions_days' => \App\Console\Commands\PurgeOldData::DEFAULT_DELETIONS_DAYS,
    ];

    public function index()
    {
        $values = [];
        foreach (self::SECTIONS as $keys) {
            foreach ($keys as $k) {
                $values[$k] = in_array($k, Setting::SECRET_KEYS, true) ? null : Setting::get($k, self::RETENTION_DEFAULTS[$k] ?? null);
            }
        }
        $secretsSet = collect(Setting::SECRET_KEYS)->mapWithKeys(fn ($k) => [$k => (bool) Setting::get($k)]);

        return Inertia::render('Settings', [
            'values' => $values,
            'secretsSet' => $secretsSet,
            'webhookUrl' => url('/webhook/whatsapp'),
            'tab' => request('tab', 'empresa'),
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
            'retention_media_days' => [Rule::requiredIf($section === 'limpieza'), 'nullable', 'integer', 'between:0,3650'],
            'retention_chat_days' => [Rule::requiredIf($section === 'limpieza'), 'nullable', 'integer', 'between:0,3650'],
            'retention_personal_days' => [Rule::requiredIf($section === 'limpieza'), 'nullable', 'integer', 'between:0,3650'],
            'retention_deletions_days' => [Rule::requiredIf($section === 'limpieza'), 'nullable', 'integer', 'between:0,3650'],
        ], [
            'between' => 'Escribe un número de días entre 0 y 3650.',
            'required' => 'Escribe un número de días (0 = no borrar nunca).',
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

        return back()->with('ok', 'Configuración guardada.');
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
        $key = $data['api_key'] ?: Setting::get('ai_api_key', config('andeanbot.ai_api_key'));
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
}
