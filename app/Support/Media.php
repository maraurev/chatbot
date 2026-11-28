<?php

namespace App\Support;

/** Reglas de archivos que acepta WhatsApp Cloud API. */
class Media
{
    /** Extensiones permitidas para subir (panel, catálogo y simulador). */
    public const EXTENSIONS = 'jpg,jpeg,png,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,mp3,ogg,opus,m4a,aac,amr,mp4,3gp';

    /** Tamaño máximo general en KB (WhatsApp permite más en documentos, pero PHP/XAMPP suele limitar la subida). */
    public const MAX_KB = 16384;

    /** Las imágenes en WhatsApp no pueden pasar de 5 MB. */
    public const MAX_IMAGE_BYTES = 5 * 1024 * 1024;

    /** Tipo de mensaje de WhatsApp según el MIME. */
    public static function kind(?string $mime): string
    {
        $mime = self::baseMime($mime);

        return match (true) {
            in_array($mime, ['image/jpeg', 'image/png'], true) => 'image',
            $mime === 'image/webp' => 'sticker',
            str_starts_with($mime, 'image/') => 'document',
            str_starts_with($mime, 'audio/') => 'audio',
            in_array($mime, ['video/mp4', 'video/3gpp'], true) => 'video',
            default => 'document',
        };
    }

    /** "audio/ogg; codecs=opus" → "audio/ogg" */
    public static function baseMime(?string $mime): string
    {
        return strtolower(trim(explode(';', (string) $mime)[0]));
    }

    public static function extension(?string $mime): string
    {
        return match (self::baseMime($mime)) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'audio/ogg', 'audio/opus' => 'ogg',
            'audio/mpeg', 'audio/mp3' => 'mp3',
            'audio/mp4', 'audio/x-m4a' => 'm4a',
            'audio/aac' => 'aac',
            'audio/amr' => 'amr',
            'audio/wav', 'audio/x-wav' => 'wav',
            'video/mp4' => 'mp4',
            'video/3gpp' => '3gp',
            'application/pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.ms-excel' => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.ms-powerpoint' => 'ppt',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
            'text/plain' => 'txt',
            default => 'bin',
        };
    }

    public static function icon(string $kind): string
    {
        return match ($kind) {
            'image' => '🖼️',
            'audio' => '🎤',
            'video' => '🎬',
            'sticker' => '🏷️',
            default => '📄',
        };
    }

    public static function humanSize(?int $bytes): string
    {
        if (! $bytes) {
            return '';
        }

        return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, round($bytes / 1024)) . ' KB';
    }
}
