<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente para cualquier API compatible con el formato "Chat Completions" de OpenAI.
 * Sirve para OpenAI, Google Gemini (endpoint compatible), Anthropic Claude (endpoint compatible),
 * DeepSeek, etc. Solo cambia la URL base, la API key y el modelo desde el panel.
 */
class AiClient
{
    /** Tokens consumidos en la última llamada (prompt_tokens, completion_tokens, total_tokens). */
    public ?array $lastUsage = null;

    public function isConfigured(): bool
    {
        return (bool) Setting::get('ai_api_key', env('AI_API_KEY')) && (bool) Setting::get('ai_model');
    }

    /**
     * @param  array  $messages  Mensajes en formato OpenAI (role/content/tool_calls...)
     * @param  array  $tools     Definiciones de herramientas (function calling)
     * @return array             El mensaje del asistente (content y/o tool_calls)
     */
    public function chat(array $messages, array $tools = []): array
    {
        $apiKey = Setting::get('ai_api_key', env('AI_API_KEY'));
        $model = Setting::get('ai_model');
        $baseUrl = rtrim(Setting::get('ai_base_url', 'https://api.openai.com/v1'), '/');

        if (! $apiKey || ! $model) {
            throw new RuntimeException('Falta configurar la API key o el modelo de IA en Configuración → Inteligencia artificial.');
        }

        $payload = [
            'model' => $model,
            'messages' => $messages,
        ];

        if ($tools) {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = 'auto';
        }

        // Algunos modelos (de razonamiento) no aceptan temperature: si se deja vacío no se envía.
        $temperature = Setting::get('ai_temperature');
        if ($temperature !== null && $temperature !== '') {
            $payload['temperature'] = (float) $temperature;
        }

        // Reintenta hasta 3 veces si el proveedor está saturado (429/500/503)
        $response = Http::withToken($apiKey)
            ->acceptJson()
            ->timeout(60)
            ->retry(3, 2000, function ($exception) {
                return $exception instanceof \Illuminate\Http\Client\RequestException
                    && in_array($exception->response->status(), [429, 500, 502, 503], true);
            }, throw: false)
            ->post($baseUrl . '/chat/completions', $payload);

        if ($response->failed()) {
            $error = $response->json('error.message') ?? $response->body();
            throw new RuntimeException('Error de la API de IA (' . $response->status() . '): ' . mb_substr((string) $error, 0, 500));
        }

        $this->lastUsage = $response->json('usage');

        $message = $response->json('choices.0.message');
        if (! is_array($message)) {
            throw new RuntimeException('Respuesta inesperada de la API de IA.');
        }

        return $message;
    }
}
