<?php

namespace App\Services;

use App\Models\Setting;
use App\Support\Media;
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
        return (bool) Setting::get('ai_api_key', config('andeanbot.ai_api_key')) && (bool) Setting::get('ai_model');
    }

    /**
     * @param  array  $messages  Mensajes en formato OpenAI (role/content/tool_calls...)
     * @param  array  $tools     Definiciones de herramientas (function calling)
     * @return array             El mensaje del asistente (content y/o tool_calls)
     */
    public function chat(array $messages, array $tools = []): array
    {
        $apiKey = Setting::get('ai_api_key', config('andeanbot.ai_api_key'));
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

    /**
     * Transcribe una nota de voz o describe una imagen.
     * - Imágenes: formato estándar (image_url) que aceptan OpenAI, Gemini y Claude.
     * - Audio con Gemini: API nativa de Gemini (acepta audio/ogg de WhatsApp directamente).
     * - Audio con otros proveedores: formato input_audio de OpenAI.
     */
    public function understandMedia(string $kind, string $bytes, string $mime): string
    {
        $mime = Media::baseMime($mime);

        if ($kind === 'audio') {
            $prompt = 'Transcribe literalmente esta nota de voz de un cliente (normalmente en español). '
                . 'Devuelve solo la transcripción, sin comentarios. Si no se entiende nada, responde exactamente: [inaudible]';

            if ($this->isGemini()) {
                return $this->geminiNative($prompt, $bytes, $mime === 'audio/opus' ? 'audio/ogg' : $mime);
            }

            $answer = $this->chat([['role' => 'user', 'content' => [
                ['type' => 'text', 'text' => $prompt],
                ['type' => 'input_audio', 'input_audio' => ['data' => base64_encode($bytes), 'format' => Media::extension($mime)]],
            ]]]);

            return trim((string) ($answer['content'] ?? ''));
        }

        $prompt = 'Un cliente envió esta imagen por WhatsApp a una empresa. Descríbela en español en 1 a 3 frases, '
            . 'con los detalles útiles para atenderlo (qué producto, máquina, lugar, documento o problema se ve, y cualquier texto legible).';

        $answer = $this->chat([['role' => 'user', 'content' => [
            ['type' => 'text', 'text' => $prompt],
            ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $mime . ';base64,' . base64_encode($bytes)]],
        ]]]);

        return trim((string) ($answer['content'] ?? ''));
    }

    private function isGemini(): bool
    {
        return str_contains((string) Setting::get('ai_base_url', ''), 'generativelanguage.googleapis.com');
    }

    /** Llamada a la API nativa de Gemini con un archivo en línea. */
    private function geminiNative(string $prompt, string $bytes, string $mime): string
    {
        $apiKey = Setting::get('ai_api_key', config('andeanbot.ai_api_key'));
        $model = preg_replace('#^models/#', '', (string) Setting::get('ai_model'));
        $root = preg_replace('#/openai/?$#', '', rtrim((string) Setting::get('ai_base_url'), '/'));

        if (! $apiKey || ! $model) {
            throw new RuntimeException('Falta configurar la API key o el modelo de IA.');
        }

        $response = Http::withHeaders(['x-goog-api-key' => $apiKey])
            ->acceptJson()
            ->timeout(90)
            ->retry(3, 2000, function ($exception) {
                return $exception instanceof \Illuminate\Http\Client\RequestException
                    && in_array($exception->response->status(), [429, 500, 502, 503], true);
            }, throw: false)
            ->post("{$root}/models/{$model}:generateContent", [
                'contents' => [[
                    'role' => 'user',
                    'parts' => [
                        ['text' => $prompt],
                        ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode($bytes)]],
                    ],
                ]],
            ]);

        if ($response->failed()) {
            $error = $response->json('error.message') ?? $response->body();
            throw new RuntimeException('Error de Gemini (' . $response->status() . '): ' . mb_substr((string) $error, 0, 500));
        }

        $usage = $response->json('usageMetadata', []);
        $this->lastUsage = [
            'prompt_tokens' => $usage['promptTokenCount'] ?? 0,
            'completion_tokens' => $usage['candidatesTokenCount'] ?? 0,
            'total_tokens' => $usage['totalTokenCount'] ?? 0,
        ];

        return trim(collect($response->json('candidates.0.content.parts', []))->pluck('text')->filter()->implode(''));
    }
}
