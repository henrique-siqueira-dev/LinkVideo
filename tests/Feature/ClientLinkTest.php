<?php

namespace Tests\Feature;

use App\Enums\AgeRating;
use App\Enums\Genre;
use App\Models\ClientLink;
use App\Models\User;
use App\Models\Video;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ClientLinkTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    private Video $video;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::disk('local')->put('videos/v.mp4', str_repeat('x', 1000));
        Storage::disk('local')->put('covers/c.png', 'png');

        $this->master = User::factory()->master()->create();
        $this->video = Video::create([
            'user_id' => $this->master->id,
            'title' => 'Amor em Paris',
            'genre' => Genre::Romance,
            'age_rating' => AgeRating::Doze,
            'cover_path' => 'covers/c.png',
            'video_path' => 'videos/v.mp4',
            'video_mime' => 'video/mp4',
            'video_size' => 1000,
        ]);
    }

    private function newLink(string $name = 'Ana Souza', ?string $phone = '(11) 98765-4321'): ClientLink
    {
        return ClientLink::generateFor($this->video, $this->master, ['client_name' => $name, 'client_phone' => $phone]);
    }

    /**
     * Requisição de um navegador "limpo" (sem login), opcionalmente com o segredo
     * do link no cookie, como o navegador de quem tocou em Assistir.
     */
    private function visit(string $method, string $uri, ?ClientLink $link = null, ?string $secret = null, array $server = []): TestResponse
    {
        $cookies = [];

        if ($link && $secret !== null) {
            $name = $link->cookieName();
            $cookies[$name] = encrypt(CookieValuePrefix::create($name, app('encrypter')->getKey()).$secret, false);
        }

        return $this->call($method, $uri, [], $cookies, [], $server);
    }

    /** Toca em "Assistir" como um visitante novo e devolve o segredo gravado no navegador dele. */
    private function claimAsVisitor(ClientLink $link): string
    {
        $response = $this->visit('POST', "/assistir/{$link->token}")->assertRedirect("/assistir/{$link->token}");
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === $link->cookieName());
        $this->assertNotNull($cookie, 'o navegador de quem tocou em Assistir deve receber o cookie do link');

        // A resposta sai criptografada; o navegador devolve o mesmo valor, aqui guardamos o segredo puro.
        return CookieValuePrefix::remove(decrypt($cookie->getValue(), false));
    }

    public function test_master_registers_client_and_regular_user_cannot(): void
    {
        $this->actingAs($this->master)->get('/videos')
            ->assertSee('Administrar clientes')->assertSee('Espaço');

        $this->actingAs($this->master)
            ->post("/videos/{$this->video->id}/clientes", [
                'client_name' => 'Ana Souza',
                'client_phone' => '(11) 98765-4321',
                'notes' => 'Pago via Pix',
            ])
            ->assertRedirect("/videos/{$this->video->id}/clientes");

        $link = ClientLink::sole();
        $this->assertSame('Ana Souza', $link->client_name);
        $this->assertSame(40, strlen($link->token));
        $this->assertStringEndsWith("/assistir/{$link->token}", $link->url());
        $this->assertStringStartsWith('https://wa.me/5511987654321?text=', $link->whatsappUrl());
        $this->assertStringContainsString(rawurlencode('Olá, Ana!'), $link->whatsappUrl());

        // A página mostra o link recém-gerado para copiar/enviar.
        $this->actingAs($this->master)->get("/videos/{$this->video->id}/clientes")
            ->assertOk()->assertSee('Ana Souza')->assertSee('(11) 98765-4321')->assertSee('Pago via Pix');

        $this->actingAs($this->master)->post("/videos/{$this->video->id}/clientes", ['client_name' => ''])
            ->assertSessionHasErrors('client_name');
        $this->actingAs($this->master)->post("/videos/{$this->video->id}/clientes", ['client_name' => 'X', 'client_phone' => 'abc'])
            ->assertSessionHasErrors('client_phone');

        $this->actingAs(User::factory()->create())
            ->post("/videos/{$this->video->id}/clientes", ['client_name' => 'Intruso'])->assertForbidden();
        $this->assertSame(1, ClientLink::count());
    }

    public function test_opening_the_page_does_not_consume_the_link(): void
    {
        $link = $this->newLink();

        // Robôs de prévia (WhatsApp etc.) só fazem GET.
        $this->visit('GET', "/assistir/{$link->token}", server: ['HTTP_USER_AGENT' => 'WhatsApp/2.23'])
            ->assertOk()->assertSee('Assistir')->assertSee('Amor em Paris');
        $this->visit('GET', "/assistir/{$link->token}")->assertOk();

        $this->assertFalse($link->fresh()->isClaimed());
    }

    public function test_first_person_keeps_the_link_and_others_are_blocked(): void
    {
        $link = $this->newLink();
        $secret = $this->claimAsVisitor($link);
        $this->assertTrue($link->fresh()->isClaimed());

        // Dono (mesmo navegador): vê o player sem opção de download e conta a exibição.
        $this->visit('GET', "/assistir/{$link->token}", $link, $secret)
            ->assertOk()->assertSee('controlslist="nodownload', false);
        $this->assertSame(1, $link->fresh()->views);

        // Outra pessoa: link já utilizado, e tocar em Assistir não tira o link do dono.
        $other = $this->visit('POST', "/assistir/{$link->token}");
        $this->assertNull(collect($other->headers->getCookies())->first(fn ($c) => $c->getName() === $link->cookieName()));
        $this->visit('GET', "/assistir/{$link->token}")->assertForbidden()->assertSee('Este link já foi utilizado');
        $this->visit('GET', "/assistir/{$link->token}", $link, 'segredo-falso')->assertForbidden();

        // O dono continua com acesso.
        $this->visit('GET', "/assistir/{$link->token}", $link, $secret)->assertOk();
    }

    public function test_video_stream_is_only_served_to_the_owner_and_never_as_a_page(): void
    {
        $link = $this->newLink();
        $secret = $this->claimAsVisitor($link);

        $this->visit('GET', "/assistir/{$link->token}/video", $link, $secret, ['HTTP_RANGE' => 'bytes=0-9', 'HTTP_SEC_FETCH_DEST' => 'video'])
            ->assertStatus(206)
            ->assertHeader('Content-Disposition', 'inline');

        // Abrir o endereço do vídeo direto numa aba (para baixar) é recusado.
        $this->visit('GET', "/assistir/{$link->token}/video", $link, $secret, ['HTTP_SEC_FETCH_DEST' => 'document'])
            ->assertForbidden();

        // Sem cookie e sem assinatura: recusado.
        $this->visit('GET', "/assistir/{$link->token}/video")->assertForbidden();
    }

    public function test_signed_media_url_works_without_cookie_only_from_same_ip(): void
    {
        $link = $this->newLink();
        $secret = $this->claimAsVisitor($link);

        $html = $this->visit('GET', "/assistir/{$link->token}", $link, $secret)->getContent();
        preg_match('/src="([^"]+\/video\?[^"]+)"/', $html, $m);
        $this->assertNotEmpty($m, 'o player deve receber a URL assinada do vídeo');
        $url = html_entity_decode($m[1]);
        $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

        // Player que não envia cookies (ex.: navegador interno de app no iPhone), mesmo IP: ok.
        $this->visit('GET', $path, server: ['HTTP_RANGE' => 'bytes=0-9'])->assertStatus(206);

        // A mesma URL copiada e aberta de outro IP: recusada.
        $this->visit('GET', $path, server: ['REMOTE_ADDR' => '203.0.113.9'])->assertForbidden();
    }

    public function test_master_preview_does_not_consume_the_link(): void
    {
        $link = $this->newLink();

        $this->actingAs($this->master)->get("/assistir/{$link->token}")
            ->assertOk()->assertSee('Pré-visualização do master');
        $this->actingAs($this->master)->post("/assistir/{$link->token}")->assertRedirect();

        $this->assertFalse($link->fresh()->isClaimed());
        $this->assertSame(0, $link->fresh()->views);
    }

    public function test_master_can_release_edit_with_new_link_and_delete(): void
    {
        $link = $this->newLink();
        $this->claimAsVisitor($link);

        $this->actingAs($this->master)->post("/clientes/{$link->id}/liberar")->assertRedirect();
        $this->assertFalse($link->fresh()->isClaimed());

        // Editar com "gerar link novo": o endereço antigo deixa de funcionar.
        $oldToken = $link->token;
        auth()->logout();
        $this->claimAsVisitor($link);
        $this->actingAs($this->master)->put("/clientes/{$link->id}", [
            'client_name' => 'Ana S. Lima', 'client_phone' => '', 'notes' => 'trocou de celular', 'new_link' => '1',
        ])->assertRedirect();
        $link->refresh();
        $this->assertSame('Ana S. Lima', $link->client_name);
        $this->assertNotSame($oldToken, $link->token);
        $this->assertFalse($link->isClaimed());
        auth()->logout();
        $this->visit('GET', "/assistir/{$oldToken}")->assertNotFound();
        $this->visit('GET', "/assistir/{$link->token}")->assertOk()->assertSee('Olá, Ana!');

        // Editar sem link novo mantém o endereço; erro de validação vai para a janela de edição.
        $this->actingAs($this->master)->put("/clientes/{$link->id}", ['client_name' => ''])
            ->assertSessionHasErrorsIn('edit', 'client_name');

        $this->actingAs($this->master)->delete("/clientes/{$link->id}")->assertRedirect();
        $this->assertNull($link->fresh());
        auth()->logout();
        $this->visit('GET', "/assistir/{$link->token}")->assertNotFound()->assertSee('Link indisponível');
    }

    public function test_clients_page_lists_status_device_and_search(): void
    {
        $claimed = $this->newLink('Bruno Lima', null);
        $this->visit('POST', "/assistir/{$claimed->token}", server: [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1',
        ]);
        $this->newLink('Carla Dias');

        $this->actingAs($this->master)->get("/videos/{$this->video->id}/clientes")
            ->assertOk()
            ->assertSee('Bruno Lima')->assertSee('Em uso')->assertSee('Safari · iPhone')
            ->assertSee('Carla Dias')->assertSee('Aguardando abrir')
            ->assertSee('2 clientes');

        $this->actingAs($this->master)->get("/videos/{$this->video->id}/clientes?q=carla")
            ->assertSee('Carla Dias')->assertDontSee('Bruno Lima');
    }

    public function test_watch_page_shows_who_the_link_belongs_to(): void
    {
        $link = $this->newLink();
        $secret = $this->claimAsVisitor($link);

        $this->visit('GET', "/assistir/{$link->token}", $link, $secret)
            ->assertOk()->assertSee('Exibição exclusiva para')->assertSee('Ana Souza');
    }

    public function test_deleting_video_removes_its_links(): void
    {
        $link = $this->newLink();
        $this->video->delete();

        $this->assertNull($link->fresh());
        $this->visit('GET', "/assistir/{$link->token}")->assertNotFound();
    }
}
