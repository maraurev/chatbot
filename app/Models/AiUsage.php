<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Tokens de IA consumidos por día y por línea (base para cobrar el servicio). */
class AiUsage extends Model
{
    protected $fillable = ['date', 'whatsapp_line_id', 'requests', 'prompt_tokens', 'completion_tokens', 'total_tokens'];

    public static function record(?int $lineId, array $usage): void
    {
        $prompt = (int) ($usage['prompt_tokens'] ?? 0);
        $completion = (int) ($usage['completion_tokens'] ?? 0);
        $total = (int) ($usage['total_tokens'] ?? ($prompt + $completion));

        $today = today()->toDateString();
        $row = static::where('whatsapp_line_id', $lineId)->whereDate('date', $today)->first()
            ?? static::create(['date' => $today, 'whatsapp_line_id' => $lineId]);
        static::whereKey($row->id)->update([
            'requests' => DB::raw('requests + 1'),
            'prompt_tokens' => DB::raw('prompt_tokens + ' . $prompt),
            'completion_tokens' => DB::raw('completion_tokens + ' . $completion),
            'total_tokens' => DB::raw('total_tokens + ' . $total),
        ]);
    }
}
