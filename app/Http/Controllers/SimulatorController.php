<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Services\ChatbotService;
use Illuminate\Http\Request;

/**
 * Simulador: prueba el bot desde el panel sin WhatsApp.
 * Usa exactamente la misma lógica (IA, herramientas, leads) que el webhook real.
 */
class SimulatorController extends Controller
{
    private function phone(Request $request): string
    {
        return 'SIM-' . $request->user()->id;
    }

    public function index(Request $request, ChatbotService $bot)
    {
        $conversation = $bot->conversationFor($this->phone($request), 'Cliente de prueba', 'simulador');
        $conversation->load('messages');

        return view('simulator.index', [
            'conversation' => $conversation,
            'lead' => $bot->openLead($conversation->contact),
        ]);
    }

    public function send(Request $request, ChatbotService $bot)
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:2000']]);

        $conversation = $bot->conversationFor($this->phone($request), 'Cliente de prueba', 'simulador');
        $bot->storeInbound($conversation, $data['message']);
        $reply = $bot->reply($conversation);

        $lead = $bot->openLead($conversation->contact->fresh());

        return response()->json([
            'reply' => $reply?->body,
            'bot_active' => $conversation->fresh()->bot_active,
            'lead' => $lead ? [
                'id' => $lead->id,
                'name' => $lead->name,
                'interest' => $lead->interest,
                'status' => $lead->statusLabel(),
                'data' => $lead->data,
                'summary' => $lead->summary,
            ] : null,
        ]);
    }

    public function reset(Request $request)
    {
        Contact::where('phone', $this->phone($request))->delete(); // borra conversación y leads de prueba en cascada

        return redirect()->route('simulator.index')->with('ok', 'Simulación reiniciada.');
    }
}
