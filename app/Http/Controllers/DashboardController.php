<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Services\AiClient;
use App\Services\WhatsAppService;

class DashboardController extends Controller
{
    public function index(AiClient $ai, WhatsAppService $wa)
    {
        $stats = [
            'leads_total' => Lead::count(),
            'leads_hoy' => Lead::whereDate('created_at', today())->count(),
            'atencion' => Lead::where('status', 'requiere_atencion')->count(),
            'ganados' => Lead::where('status', 'ganado')->count(),
            'conversaciones' => Conversation::count(),
            'mensajes_hoy' => Message::whereDate('created_at', today())->count(),
        ];

        $porEstado = Lead::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $recientes = Lead::with('contact')->latest()->limit(8)->get();

        return view('dashboard', [
            'stats' => $stats,
            'porEstado' => $porEstado,
            'recientes' => $recientes,
            'aiOk' => $ai->isConfigured(),
            'waOk' => $wa->isConfigured(),
        ]);
    }
}
