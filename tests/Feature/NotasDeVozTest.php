<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsAppLine;
use App\Services\VoiceNote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Notas de voz grabadas en el panel: se convierten a OGG/Opus y salen por WhatsApp como audio. */
class NotasDeVozTest extends TestCase
{
    use RefreshDatabase;

    private Conversation $conv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        $line = WhatsAppLine::first();
        $line->update(['phone_number_id' => '1001', 'access_token' => 'tok']);
        $this->conv = Conversation::create([
            'contact_id' => Contact::create(['phone' => '51911111111', 'channel' => 'whatsapp'])->id,
            'whatsapp_line_id' => $line->id, 'last_inbound_at' => now(), 'last_message_at' => now(),
        ]);
        $this->actingAs(User::where('email', 'admin@admin.com')->first());

        Http::fake(fn (Request $r) => str_ends_with($r->url(), '/media')
            ? Http::response(['id' => 'MEDIA-1'])
            : Http::response(['messages' => [['id' => 'wamid.voz']]]));
    }

    /** Graba un audio de prueba como lo haría un navegador (WebM de Chrome o MP4 de iPhone). */
    private function recording(string $ext, string $codec): UploadedFile
    {
        if (! app(VoiceNote::class)->ffmpeg()) {
            $this->markTestSkipped('ffmpeg no está instalado');
        }
        $path = sys_get_temp_dir() . '/grabacion-' . uniqid() . ".{$ext}";
        (new Process(['ffmpeg', '-loglevel', 'error', '-y', '-f', 'lavfi', '-i', 'sine=frequency=300:duration=2', '-c:a', $codec, $path]))->mustRun();

        return new UploadedFile($path, "nota-de-voz.{$ext}", null, null, true);
    }

    public function test_nota_de_voz_de_chrome_se_convierte_a_ogg_y_se_envia_como_audio(): void
    {
        $this->post("/conversaciones/{$this->conv->id}/responder", ['voice' => $this->recording('webm', 'libopus')])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        $msg = Message::where('direction', 'out')->latest('id')->firstOrFail();
        $this->assertSame('audio', $msg->type);
        $this->assertSame('audio/ogg', $msg->media_mime);
        $this->assertStringEndsWith('.ogg', $msg->media_path);
        $this->assertSame('enviado', $msg->status);
        $this->assertSame('OggS', substr(Storage::disk('local')->get($msg->media_path), 0, 4));

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/messages') && ($r['type'] ?? null) === 'audio' && ($r['audio']['id'] ?? null) === 'MEDIA-1');
        $this->assertFalse((bool) $this->conv->fresh()->bot_active, 'Al responder un humano, el bot se pausa');
    }

    public function test_nota_de_voz_de_iphone_tambien(): void
    {
        $this->post("/conversaciones/{$this->conv->id}/responder", ['voice' => $this->recording('m4a', 'aac')])->assertSessionMissing('error');
        $this->assertSame('audio/ogg', Message::where('direction', 'out')->latest('id')->value('media_mime'));
    }

    public function test_sin_ffmpeg_avisa_si_el_formato_no_lo_acepta_whatsapp(): void
    {
        $webm = $this->recording('webm', 'libopus');
        config(['andeanbot.ffmpeg' => 'no-existe-ffmpeg']);

        $this->post("/conversaciones/{$this->conv->id}/responder", ['voice' => $webm])->assertSessionHas('error');
        $this->assertSame(0, Message::where('direction', 'out')->count());
    }

    public function test_el_simulador_acepta_notas_de_voz_del_cliente(): void
    {
        \App\Models\Setting::setMany(['ai_api_key' => 'k', 'ai_model' => 'gemini-2.5-flash', 'ai_base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai']);
        Http::fake(['*' => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Entendido']]], 'candidates' => [['content' => ['parts' => [['text' => 'Hola, quiero una excavadora']]]]]])]);

        $res = $this->post('/simulador/enviar', ['linea' => WhatsAppLine::first()->id, 'voice' => $this->recording('webm', 'libopus')], ['Accept' => 'application/json']);
        $res->assertOk();
        $this->assertSame('audio', $res->json('incoming.type'));
    }
}
