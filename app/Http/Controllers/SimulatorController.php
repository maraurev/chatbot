<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\WhatsAppLine;
use App\Services\ChatbotService;
use App\Services\MediaProcessor;
use App\Support\Media;
use App\Models\Setting;
use Illuminate\Http\Request;
use Inertia\Inertia;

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
            return Inertia::render('Simulator', ['line' => null, 'lines' => [], 'lead' => null, 'history' => [], 'botActive' => false]);
        }

        $conversation = $bot->conversationFor($this->phone($request), 'Cliente de prueba', $line, 'simulador', $request->user()->id);
        $conversation->load('messages');

        return Inertia::render('Simulator', [
            'history' => $conversation->messages->map(fn ($m) => $this->messagePayload($m))->values(),
            'line' => ['id' => $line->id, 'name' => $line->name, 'botActive' => (bool) $line->bot_active],
            'lines' => $this->linesFor($request)->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'profile' => $l->profile?->name]),
            'lead' => $this->leadPayload($bot->openLead($conversation)),
            'botActive' => (bool) $conversation->bot_active,
            'companyName' => Setting::get('company_name', 'Mi empresa'),
            'accept' => '.' . str_replace(',', ',.', Media::EXTENSIONS),
        ]);
    }

    public function send(Request $request, ChatbotService $bot, MediaProcessor $media)
    {
        $data = $request->validate([
            'message' => ['nullable', 'required_without_all:file,voice', 'string', 'max:2000'],
            'voice' => ['nullable', 'file', 'max:16384'],
            'file' => ['nullable', 'file', 'mimes:' . Media::EXTENSIONS, 'max:' . Media::MAX_KB],
        ]);

        $line = $this->currentLine($request);
        abort_unless($line, 422);

        $conversation = $bot->conversationFor($this->phone($request), 'Cliente de prueba', $line, 'simulador', $request->user()->id);

        $incoming = null;
        $upload = $request->file('file');
        if ($request->hasFile('voice')) {
            // Nota de voz grabada en el simulador: se convierte igual que en WhatsApp real (OGG/Opus)
            try {
                $upload = app(\App\Services\VoiceNote::class)->prepare($request->file('voice'));
            } catch (\RuntimeException $e) {
                return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
            }
        }
        if ($upload) {
            // El cliente de prueba "envía" una nota de voz, imagen o documento
            $incoming = $media->fromUpload($conversation, $upload, 'in', 'cliente', $data['message'] ?? null);
            $media->understand($incoming, $line->id);
            $incoming->refresh();
        } else {
            $bot->storeInbound($conversation, $data['message']);
        }

        $reply = $bot->reply($conversation);
        $batch = $reply ? $bot->outgoingBatch($reply) : collect();
        $batch->each->update(['status' => 'simulado']);

        $lead = $bot->openLead($conversation);

        return response()->json([
            'reply' => $batch->first(fn ($m) => ! $m->isMedia())?->body,
            'replies' => $batch->map(fn ($m) => $this->messagePayload($m))->values(),
            'incoming' => $incoming ? $this->messagePayload($incoming) : null,
            'bot_active' => $conversation->fresh()->bot_active,
            'lead' => $this->leadPayload($lead),
        ]);
    }

    private function leadPayload(?Lead $lead): ?array
    {
        return $lead ? [
            'id' => $lead->id,
            'name' => $lead->name,
            'interest' => $lead->interest,
            'status' => $lead->statusLabel(),
            'data' => (object) ($lead->data ?? []),
            'summary' => $lead->summary,
        ] : null;
    }

    /** Formato que entiende la vista del simulador. */
    private function messagePayload(Message $m): array
    {
        return [
            'id' => $m->id,
            'dir' => $m->direction,
            'type' => $m->type,
            'body' => $m->body,
            'url' => $m->url(),
            'name' => $m->media_name,
            'transcript' => $m->transcript,
            'error' => $m->media_error,
        ];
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
