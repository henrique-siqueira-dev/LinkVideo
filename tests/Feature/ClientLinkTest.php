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

    private function newLink(): ClientLink
    {
        return ClientLink::generateFor($this->video, $this->master);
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

    public function test_master_generates_link_and_regular_user_cannot(): void
    {
        $this->actingAs($this->master)->get('/videos')->assertSee('Gerar link do cliente');

        $this->actingAs($this->master)
            ->postJson("/videos/{$this->video->id}/links")
            ->assertCreated()
            ->assertJsonStructure(['url', 'list_url']);

        $link = ClientLink::sole();
        $this->assertSame(40, strlen($link->token));
        $this->assertStringEndsWith("/assistir/{$link->token}", $link->url());

        $this->actingAs(User::factory()->create())->postJson("/videos/{$this->video->id}/links")->assertForbidden();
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

    public function test_master_can_release_and_revoke(): void
    {
        $link = $this->newLink();
        $this->claimAsVisitor($link);

        $this->actingAs($this->master)->post("/links/{$link->id}/liberar")->assertRedirect();
        $this->assertFalse($link->fresh()->isClaimed());

        $this->actingAs($this->master)->delete("/links/{$link->id}")->assertRedirect();
        auth()->logout();
        $this->visit('GET', "/assistir/{$link->token}")->assertNotFound()->assertSee('Link indisponível');
        $this->visit('POST', "/assistir/{$link->token}")->assertNotFound();
    }

    public function test_links_page_lists_status(): void
    {
        $claimed = $this->newLink();
        $this->claimAsVisitor($claimed);
        $this->newLink();

        $this->actingAs($this->master)->get("/videos/{$this->video->id}/links")
            ->assertOk()->assertSee('Em uso')->assertSee('Aguardando o cliente abrir');
    }

    public function test_deleting_video_removes_its_links(): void
    {
        $link = $this->newLink();
        $this->video->delete();

        $this->assertNull($link->fresh());
        $this->visit('GET', "/assistir/{$link->token}")->assertNotFound();
    }
}
