<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Notas de voz grabadas en el panel (laptop o celular).
 * Cada navegador graba en un formato distinto (Chrome: WebM, Firefox: Ogg, iPhone: MP4).
 * WhatsApp muestra como nota de voz el audio OGG/Opus, así que todo se convierte a ese formato con ffmpeg.
 */
class VoiceNote
{
    /** Formatos que WhatsApp acepta tal cual (por si no hay ffmpeg). */
    private const WHATSAPP_AUDIO = ['audio/ogg', 'audio/mp4', 'audio/mpeg', 'audio/aac', 'audio/amr'];

    public function ffmpeg(): ?string
    {
        $configured = config('andeanbot.ffmpeg');
        if ($configured && is_executable($configured)) {
            return $configured;
        }

        return (new ExecutableFinder)->find($configured ?: 'ffmpeg');
    }

    /** Devuelve el audio listo para WhatsApp: nota de voz OGG/Opus, mono, liviana. */
    public function prepare(UploadedFile $upload): UploadedFile
    {
        $ffmpeg = $this->ffmpeg();
        $mime = strtolower(strtok((string) ($upload->getMimeType() ?: $upload->getClientMimeType()), ';'));

        if (! $ffmpeg) {
            if (in_array($mime, self::WHATSAPP_AUDIO, true)) {
                return $upload; // se envía como está (se verá como archivo de audio)
            }
            throw new RuntimeException('Para enviar notas de voz grabadas en este navegador, el servidor necesita ffmpeg instalado.');
        }

        $out = tempnam(sys_get_temp_dir(), 'voz') . '.ogg';
        $process = new Process([
            $ffmpeg, '-hide_banner', '-loglevel', 'error', '-y',
            '-i', $upload->getRealPath(),
            '-vn', '-ac', '1', '-ar', '48000',
            '-c:a', 'libopus', '-b:a', '32k', '-application', 'voip',
            $out,
        ]);
        $process->setTimeout(120)->run();

        if (! $process->isSuccessful() || ! is_file($out) || filesize($out) === 0) {
            throw new RuntimeException('No se pudo procesar la nota de voz: ' . trim($process->getErrorOutput() ?: 'formato no reconocido'));
        }

        return new UploadedFile($out, 'nota-de-voz-' . now()->format('Ymd-His') . '.ogg', 'audio/ogg', null, true);
    }
}
