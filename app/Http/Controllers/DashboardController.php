<?php

namespace App\Http\Controllers;

use App\Models\AiUsage;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Services\AiClient;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, AiClient $ai, WhatsAppService $wa)
    {
        $user = $request->user();
        $leads = fn () => Lead::visibleTo($user);

        $stats = [
            'leads_total' => $leads()->count(),
            'leads_hoy' => $leads()->whereDate('created_at', today())->count(),
            'bolsa' => $leads()->whereNull('assigned_user_id')->whereIn('status', ['nuevo', 'en_proceso', 'requiere_atencion'])->count(),
            'atencion' => $leads()->where('status', 'requiere_atencion')->count(),
            'ganados' => $leads()->where('status', 'ganado')->count(),
            'conversaciones' => Conversation::visibleTo($user)->count(),
        ];

        $porEstado = $leads()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $recientes = $leads()->with('contact', 'line', 'assignee')->latest()->limit(8)->get();

        // Clientes esperando en la bolsa (los más antiguos primero)
        $pool = $leads()->with('contact', 'line')->whereNull('assigned_user_id')
            ->whereIn('status', ['nuevo', 'en_proceso', 'requiere_atencion'])
            ->oldest()->limit(6)->get();

        $usage = $user->isAdmin()
            ? AiUsage::where('date', '>=', now()->startOfMonth()->toDateString())
                ->selectRaw('coalesce(sum(total_tokens),0) as tokens, coalesce(sum(requests),0) as requests')->first()
            : null;

        return view('dashboard', [
            'stats' => $stats,
            'porEstado' => $porEstado,
            'recientes' => $recientes,
            'pool' => $pool,
            'aiOk' => $ai->isConfigured(),
            'waOk' => $wa->anyLineConnected(),
            'usage' => $usage,
            'mensajesHoy' => $user->isAdmin() ? Message::whereDate('created_at', today())->count() : null,
        ]);
    }
}
