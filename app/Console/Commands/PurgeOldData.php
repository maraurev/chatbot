<?php

namespace App\Console\Commands;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Setting;
use App\Tenancy\Tenancy;
use App\Tenancy\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Limpieza automática (corre cada madrugada). Los contactos guardados en alguna pestaña nunca se tocan.
 * - Archivos (audios, fotos, documentos) de quien no es cliente: después de N días.
 * - Conversaciones completas de quien no es cliente: después de N días sin mensajes, con sus leads (salvo los ganados).
 * - Conversaciones personales (familiares): después de unos pocos días.
 * - Historial de conversaciones eliminadas (motivos): después de N días.
 * Cada plazo se cambia en Configuración › Limpieza; 0 = no borrar nunca.
 */
class PurgeOldData extends Command
{
    public const DEFAULT_MEDIA_DAYS = 90;
    public const DEFAULT_CHAT_DAYS = 180;
    public const DEFAULT_PERSONAL_DAYS = 7;
    public const DEFAULT_DELETIONS_DAYS = 120;

    protected $signature = 'app:limpiar {--tenant= : Solo una empresa (subdominio)} {--dry-run : Solo contar, sin borrar}';

    protected $description = 'Borra archivos y conversaciones antiguas de quienes no son clientes, y las conversaciones personales';

    public function handle(Tenancy $tenancy): int
    {
        if (! Tenancy::enabled()) {
            $this->purge();

            return self::SUCCESS;
        }

        $tenants = Tenant::query()->where('status', 'active')
            ->when($this->option('tenant'), fn ($q, $s) => $q->where('slug', $s))->orderBy('id')->get();
        foreach ($tenants as $tenant) {
            $this->line("<info>{$tenant->slug}</info>");
            try {
                $tenancy->run($tenant, fn () => $this->purge());
            } catch (\Throwable $e) {
                $this->error('  ' . $e->getMessage());
            }
        }

        return self::SUCCESS;
    }

    private function purge(): void
    {
        $dry = (bool) $this->option('dry-run');
        $days = fn (string $key, int $default) => max(0, (int) Setting::get($key, $default));
        $mediaDays = $days('retention_media_days', self::DEFAULT_MEDIA_DAYS);
        $chatDays = $days('retention_chat_days', self::DEFAULT_CHAT_DAYS);
        $personalDays = $days('retention_personal_days', self::DEFAULT_PERSONAL_DAYS);
        $deletionDays = $days('retention_deletions_days', self::DEFAULT_DELETIONS_DAYS);

        // Quien está en alguna pestaña (Clientes, Proveedores…) nunca se limpia
        $notClient = fn ($q) => $q->whereHas('contact', fn ($c) => $c->whereDoesntHave('memberships'));
        $removed = ['archivos' => 0, 'conversaciones' => 0, 'personales' => 0, 'historial de eliminadas' => 0];

        // 0) Historial de conversaciones eliminadas
        if ($deletionDays) {
            $old = \App\Models\ConversationDeletion::where('created_at', '<', now()->subDays($deletionDays));
            $removed['historial de eliminadas'] = $dry ? $old->count() : $old->delete();
        }

        // 1) Conversaciones personales viejas
        if ($personalDays) {
            $removed['personales'] = $this->deleteConversations(
                Conversation::where('is_personal', true)->where('last_message_at', '<', now()->subDays($personalDays)), $dry);
            // y los mensajes viejos dentro de las personales que siguen activas
            if (! $dry) {
                $old = Message::whereIn('conversation_id', Conversation::where('is_personal', true)->select('id'))
                    ->where('created_at', '<', now()->subDays($personalDays));
                $this->deleteFiles((clone $old)->whereNotNull('media_path')->pluck('media_path'));
                $old->delete();
            }
        }

        // 2) Conversaciones de quien no es cliente, sin movimiento hace mucho
        if ($chatDays) {
            $removed['conversaciones'] = $this->deleteConversations(
                Conversation::where('is_personal', false)->where($notClient)->where('last_message_at', '<', now()->subDays($chatDays)), $dry);
        }

        // 3) Archivos de quien no es cliente (el mensaje queda, sin el archivo)
        if ($mediaDays) {
            $messages = Message::whereNotNull('media_path')->where('created_at', '<', now()->subDays($mediaDays))
                ->whereIn('conversation_id', Conversation::where($notClient)->select('id'));
            $removed['archivos'] = $messages->count();
            if (! $dry) {
                $messages->chunkById(200, function ($chunk) {
                    $this->deleteFiles($chunk->pluck('media_path'));
                    Message::whereIn('id', $chunk->pluck('id'))->update([
                        'media_path' => null, 'media_size' => null,
                        'media_error' => 'Archivo eliminado por la limpieza automática',
                    ]);
                });
            }
        }

        $this->line(($dry ? '  (simulación) ' : '  ') . collect($removed)->map(fn ($n, $k) => "{$k}: {$n}")->implode(', '));
    }

    private function deleteConversations($query, bool $dry): int
    {
        $count = (clone $query)->count();
        if ($dry || ! $count) {
            return $count;
        }
        $query->chunkById(100, function ($conversations) {
            $ids = $conversations->pluck('id');
            // Conversación y leads van amarrados: se van sus leads, salvo los ganados (son ventas registradas)
            foreach ($conversations as $c) {
                \App\Models\Lead::where('contact_id', $c->contact_id)->where('whatsapp_line_id', $c->whatsapp_line_id)
                    ->where('status', '!=', 'ganado')->delete();
            }
            $this->deleteFiles(Message::whereIn('conversation_id', $ids)->whereNotNull('media_path')->pluck('media_path'));
            foreach ($ids as $id) {
                Storage::disk('local')->deleteDirectory("media/{$id}");
            }
            Message::whereIn('conversation_id', $ids)->delete();
            Conversation::whereIn('id', $ids)->delete();
        });

        return $count;
    }

    private function deleteFiles($paths): void
    {
        $paths = collect($paths)->filter()->values()->all();
        if ($paths) {
            Storage::disk('local')->delete($paths);
        }
    }
}
