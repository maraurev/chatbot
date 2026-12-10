<?php

namespace Tests\Feature;

use App\Models\CatalogFile;
use App\Models\CatalogItem;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Fase 2: notas de voz, imágenes y archivos. WhatsApp y la IA se simulan. */
class Fase2MultimediaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $seller;
    private WhatsAppLine $line;

    /** Respuestas que dará la IA de chat (se consumen en orden; después responde "Listo"). */
    private array $chatScript = [];
    /** Lo que recibió la IA de chat, para revisar qué "vio". */
    private array $chatRequests = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');

        Setting::setMany([
            'ai_api_key' => 'test-key',
            'ai_model' => 'gemini-2.5-flash',
            'ai_base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
        ]);

        $this->admin = User::where('email', 'admin@admin.com')->first();
        $this->seller = User::create(['name' => 'Vendedor', 'email' => 'v@test.com', 'password' => 'secret123', 'role' => 'usuario', 'active' => true, 'permissions' => ['leads', 'conversations']]);
        $this->line = WhatsAppLine::first();
        $this->line->update(['phone_number_id' => '1001', 'access_token' => 'tok']);

        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_contains($url, 'lookaside.fbsbx.com')) {
                return Http::response('BYTES-DEL-ARCHIVO', 200, ['Content-Type' => 'audio/ogg']);
            }
            if (str_contains($url, 'graph.facebook.com') && str_ends_with($url, '/media')) {
                return Http::response(['id' => 'UPLOADED-' . uniqid()]);
            }
            if (str_contains($url, 'graph.facebook.com') && str_ends_with($url, '/messages')) {
                return Http::response(['messages' => [['id' => 'wamid.' . uniqid('', true)]]]);
            }
            if (str_contains($url, 'graph.facebook.com')) { // info del archivo entrante
                return Http::response(['url' => 'https://lookaside.fbsbx.com/file/123', 'mime_type' => 'audio/ogg']);
            }
            if (str_contains($url, ':generateContent')) { // Gemini nativo (audio)
                return Http::response([
                    'candidates' => [['content' => ['parts' => [['text' => 'Quiero alquilar una excavadora para el lunes']]]]],
                    'usageMetadata' => ['promptTokenCount' => 50, 'candidatesTokenCount' => 10, 'totalTokenCount' => 60],
                ]);
            }
            if (str_contains($url, '/chat/completions')) {
                $this->chatRequests[] = $request->data();
                $content = $request['messages'][0]['content'] ?? null;
                if (is_array($content)) { // descripción de imagen
                    return Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Una excavadora amarilla con el brazo roto']]]]);
                }

                return Http::response(['choices' => [['message' => array_shift($this->chatScript) ?? ['role' => 'assistant', 'content' => 'Listo']]]]);
            }

            return Http::response('no esperado', 500);
        });
    }

    private function webhook(array $message)
    {
        return $this->postJson('/webhook/whatsapp', ['entry' => [['changes' => [['value' => [
            'metadata' => ['phone_number_id' => '1001'],
            'contacts' => [['wa_id' => '51911111111', 'profile' => ['name' => 'Cliente']]],
            'messages' => [$message + ['from' => '51911111111']],
        ]]]]]]);
    }

    public function test_nota_de_voz_se_descarga_se_transcribe_y_el_bot_responde_a_lo_que_dijo(): void
    {
        $this->webhook(['id' => 'wamid.AUDIO', 'type' => 'audio', 'audio' => ['id' => 'MEDIA-1', 'mime_type' => 'audio/ogg; codecs=opus', 'voice' => true]])->assertOk();

        $audio = Message::where('type', 'audio')->firstOrFail();
        $this->assertNotNull($audio->media_path);
        Storage::disk('local')->assertExists($audio->media_path);
        $this->assertSame('Quiero alquilar una excavadora para el lunes', $audio->transcript);

        // La IA de chat recibió la transcripción como mensaje del cliente
        $userMessages = collect($this->chatRequests[0]['messages'])->where('role', 'user')->pluck('content')->implode(' ');
        $this->assertStringContainsString('Transcripción: Quiero alquilar una excavadora', $userMessages);

        // Gemini recibió el audio como audio/ogg (sin "; codecs=opus")
        Http::assertSent(fn ($r) => str_contains($r->url(), ':generateContent')
            && ($r['contents'][0]['parts'][1]['inline_data']['mime_type'] ?? null) === 'audio/ogg');

        $this->assertDatabaseHas('messages', ['direction' => 'out', 'body' => 'Listo', 'status' => 'enviado']);
        // El consumo de la transcripción también se registra en la línea
        $this->assertDatabaseHas('ai_usages', ['whatsapp_line_id' => $this->line->id, 'total_tokens' => 60]);
    }

    public function test_el_bot_envia_un_archivo_del_catalogo_despues_de_su_mensaje(): void
    {
        $item = CatalogItem::where('active', true)->firstOrFail();
        Storage::disk('local')->put('catalog/ficha.pdf', '%PDF-1.4 ficha');
        $file = CatalogFile::create(['catalog_item_id' => $item->id, 'title' => 'Ficha técnica', 'path' => 'catalog/ficha.pdf', 'mime' => 'application/pdf', 'original_name' => 'ficha-tecnica.pdf', 'size' => 14]);

        $this->chatScript = [
            ['role' => 'assistant', 'content' => null, 'tool_calls' => [[
                'id' => 'c1', 'type' => 'function',
                'function' => ['name' => 'enviar_archivo', 'arguments' => json_encode(['archivo_id' => $file->id])],
            ]]],
            ['role' => 'assistant', 'content' => 'Te envío la ficha técnica 👇'],
        ];

        $this->webhook(['id' => 'wamid.TXT', 'type' => 'text', 'text' => ['body' => '¿me pasas la ficha?']])->assertOk();

        // El prompt incluía la lista de archivos
        $this->assertStringContainsString("[Archivo {$file->id}] Ficha técnica", $this->chatRequests[0]['messages'][0]['content']);

        $out = Message::where('direction', 'out')->orderBy('id')->get();
        $this->assertSame(['text', 'document'], $out->pluck('type')->all());
        $this->assertSame(['enviado', 'enviado'], $out->pluck('status')->all());

        // Se subió y se envió como documento con su nombre
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/1001/media'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/1001/messages') && ($r['type'] ?? null) === 'document'
            && ($r['document']['filename'] ?? null) === 'ficha-tecnica.pdf');
    }

    public function test_no_puede_enviar_archivos_de_items_que_el_perfil_no_usa(): void
    {
        $item = CatalogItem::where('active', true)->firstOrFail();
        Storage::disk('local')->put('catalog/x.pdf', 'x');
        $file = CatalogFile::create(['catalog_item_id' => $item->id, 'title' => 'Ficha', 'path' => 'catalog/x.pdf', 'mime' => 'application/pdf', 'original_name' => 'x.pdf', 'size' => 1]);
        $this->line->profile->update(['catalog_mode' => 'none']);

        $this->chatScript = [['role' => 'assistant', 'content' => null, 'tool_calls' => [[
            'id' => 'c1', 'type' => 'function', 'function' => ['name' => 'enviar_archivo', 'arguments' => json_encode(['archivo_id' => $file->id])],
        ]]]];

        $this->webhook(['id' => 'wamid.T2', 'type' => 'text', 'text' => ['body' => 'hola']])->assertOk();

        $this->assertSame(0, Message::where('direction', 'out')->where('type', 'document')->count());
    }

    public function test_asesor_envia_un_archivo_con_pie_de_texto_desde_el_panel(): void
    {
        $this->webhook(['id' => 'wamid.T3', 'type' => 'text', 'text' => ['body' => 'hola']])->assertOk();
        $conversation = Conversation::firstOrFail();

        $this->actingAs($this->admin)->post("/conversaciones/{$conversation->id}/responder", [
            'body' => 'Aquí la cotización',
            'file' => UploadedFile::fake()->create('cotizacion.pdf', 50, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $msg = Message::where('sender', 'agente')->firstOrFail();
        $this->assertSame('document', $msg->type);
        $this->assertSame('Aquí la cotización', $msg->body);
        $this->assertSame('enviado', $msg->status);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/messages') && ($r['document']['caption'] ?? null) === 'Aquí la cotización');
    }

    public function test_simulador_acepta_una_imagen_y_la_ia_la_describe(): void
    {
        $this->actingAs($this->admin)->post('/simulador/enviar', [
            'linea' => $this->line->id,
            'message' => 'se rompió esto',
            'file' => UploadedFile::fake()->image('foto.jpg', 200, 200),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('incoming.type', 'image')
            ->assertJsonPath('incoming.transcript', 'Una excavadora amarilla con el brazo roto');

        $userMessages = collect(end($this->chatRequests)['messages'])->where('role', 'user')->pluck('content')->implode(' ');
        $this->assertStringContainsString('Descripción: Una excavadora amarilla', $userMessages);
        $this->assertStringContainsString('se rompió esto', $userMessages);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'graph.facebook.com'));
    }

    public function test_solo_quien_ve_la_conversacion_puede_abrir_sus_archivos(): void
    {
        $this->webhook(['id' => 'wamid.IMG', 'type' => 'image', 'image' => ['id' => 'MEDIA-2', 'mime_type' => 'image/jpeg', 'caption' => 'mira']])->assertOk();
        $image = Message::where('type', 'image')->firstOrFail();

        $this->actingAs($this->admin)->get("/media/{$image->id}")->assertOk();
        $this->actingAs($this->seller)->get("/media/{$image->id}")->assertForbidden(); // no atiende esta línea

        $this->line->users()->attach($this->seller->id);
        $this->actingAs(User::find($this->seller->id))->get("/media/{$image->id}")->assertOk(); // ahora la ve en la bolsa
    }

    public function test_subir_archivo_al_catalogo_y_verlo_en_el_panel(): void
    {
        $item = CatalogItem::firstOrFail();
        $this->actingAs($this->admin)->post("/catalogo/{$item->id}/archivos", [
            'title' => 'Ficha',
            'file' => UploadedFile::fake()->create('ficha.pdf', 20, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post('/catalogo-archivos', [
            'title' => 'Brochure',
            'file' => UploadedFile::fake()->create('brochure.pdf', 20, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, CatalogFile::count());
        $this->actingAs($this->admin)->get("/catalogo?editar={$item->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('editing.files.0.name', 'ficha.pdf'));
        $this->actingAs($this->admin)->get('/catalogo?vista=archivos')->assertOk()
            ->assertInertia(fn ($page) => $page->where('generalFiles.0.title', 'Brochure'));
    }
}
