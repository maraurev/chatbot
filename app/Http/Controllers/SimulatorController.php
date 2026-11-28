<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\WhatsAppLine;
use App\Services\ChatbotService;
use Illuminate\Http\Request;

/**
 * Simulador: prueba el bot desde el panel sin WhatsApp, eligiendo la línea (y por lo tanto su perfil).
 * Usa exactamente la misma lógica (IA, herramientas, leads) que el webhook real.
 * Los leads de prueba quedan asignados a quien prueba, así no ensucian la bolsa.
 */
class SimulatorController extends Controller
{
    private function phone(Request $request): string
    {
        return 'SIM-' . $request->user()->id;
    }

    private function linesFor(Request $request)
    {
        $user = $request->user();

        return WhatsAppLine::with('profile')->where('active', true)
            ->when(! $user->isAdmin(), fn ($q) => $q->whereIn('id', $user->lineIds()))
            ->orderBy('name')->get();
    }

    private function currentLine(Request $request): ?WhatsAppLine
    {
        $lines = $this->linesFor($request);

        return $lines->firstWhere('id', (int) $request->input('linea')) ?? $lines->first();
    }

    public function index(Request $request, ChatbotService $bot)
    {
        $line = $this->currentLine($request);
        if (! $line) {
            return view('simulator.index', ['line' => null, 'lines' => collect(), 'conversation' => null, 'lead' => null]);
        }

        $conversation = $bot->conversationFor($this->phone($request), 'Cliente de prueba', $line, 'simulador', $request->user()->id);
        $conversation->load('messages');

        return view('simulator.index', [
            'line' => $line,
            'lines' => $this->linesFor($request),
            'conversation' => $conversation,
            'lead' => $bot->openLead($conversation),
        ]);
    }

    public function send(Request $request, ChatbotService $bot)
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:2000']]);

        $line = $this->currentLine($request);
        abort_unless($line, 422);

        $conversation = $bot->conversationFor($this->phone($request), 'Cliente de prueba', $line, 'simulador', $request->user()->id);
        $bot->storeInbound($conversation, $data['message']);
        $reply = $bot->reply($conversation);

        $lead = $bot->openLead($conversation);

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
        $line = $this->currentLine($request);
        $contact = Contact::where('phone', $this->phone($request))->first();

        if ($contact && $line) {
            Lead::where('contact_id', $contact->id)->where('whatsapp_line_id', $line->id)->delete();
            Conversation::where('contact_id', $contact->id)->where('whatsapp_line_id', $line->id)->delete();
            if (! $contact->conversations()->exists()) {
                $contact->delete();
            }
        }

        return redirect()->route('simulator.index', ['linea' => $line?->id])->with('ok', 'Simulación reiniciada.');
    }
}
