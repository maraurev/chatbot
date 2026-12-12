<?php

namespace App\Services;

use App\Models\BotProfile;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\WhatsAppLine;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Eliminar líneas y perfiles sin perder nada: sus chats, leads y líneas pasan a un destino que elige el admin.
 */
class Reassignment
{
    /**
     * Las conversaciones y leads de la línea pasan a la línea destino.
     * Si el cliente ya tenía conversación en el destino, los mensajes se juntan en esa.
     *
     * @return array{conversations:int, leads:int}
     */
    public function deleteLine(WhatsAppLine $line, WhatsAppLine $target, bool $moveSellers = true): array
    {
        if ($line->is($target)) {
            throw new RuntimeException('Elige otra línea como destino.');
        }

        return DB::transaction(function () use ($line, $target, $moveSellers) {
            $moved = 0;
            foreach (Conversation::where('whatsapp_line_id', $line->id)->get() as $conv) {
                $existing = Conversation::where('contact_id', $conv->contact_id)->where('whatsapp_line_id', $target->id)->first();
                if ($existing) {
                    $conv->messages()->update(['conversation_id' => $existing->id]);
                    $existing->update([
                        'last_message_at' => max($existing->last_message_at, $conv->last_message_at),
                        'last_inbound_at' => max($existing->last_inbound_at, $conv->last_inbound_at),
                        'assigned_user_id' => $existing->assigned_user_id ?? $conv->assigned_user_id,
                    ]);
                    $conv->delete();
                } else {
                    $conv->update(['whatsapp_line_id' => $target->id]);
                }
                $moved++;
            }

            $leads = Lead::where('whatsapp_line_id', $line->id)->update(['whatsapp_line_id' => $target->id]);

            if ($moveSellers) {
                $target->users()->syncWithoutDetaching($line->users()->pluck('users.id'));
            }
            $line->users()->detach();

            // Se archiva (conserva su consumo de IA) y libera el número para poder conectarlo de nuevo
            $line->forceFill(['phone_number_id' => null, 'access_token' => null, 'active' => false, 'bot_active' => false])->save();
            $line->delete();

            return ['conversations' => $moved, 'leads' => $leads];
        });
    }

    /**
     * Las líneas que usaban el perfil y sus leads pasan al perfil destino.
     * Los datos de los leads se conservan; los campos que el destino no tiene se ven como "otro perfil".
     *
     * @return array{lines:int, leads:int}
     */
    public function deleteProfile(BotProfile $profile, BotProfile $target): array
    {
        if ($profile->is($target)) {
            throw new RuntimeException('Elige otro perfil como destino.');
        }

        return DB::transaction(function () use ($profile, $target) {
            $lines = WhatsAppLine::withTrashed()->where('bot_profile_id', $profile->id)->update(['bot_profile_id' => $target->id]);
            $leads = Lead::where('bot_profile_id', $profile->id)->update(['bot_profile_id' => $target->id]);
            WhatsAppLine::withTrashed()->where('returning_profile_id', $profile->id)->update(['returning_profile_id' => $target->id]);
            \App\Models\Conversation::where('bot_profile_id', $profile->id)->update(['bot_profile_id' => $target->id]);
            $profile->delete();

            return ['lines' => $lines, 'leads' => $leads];
        });
    }
}
