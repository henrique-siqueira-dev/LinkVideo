<?php

namespace Tests\Feature;

use App\Enums\AgeRating;
use App\Enums\Genre;
use App\Models\ClientLink;
use App\Models\Setting;
use App\Models\User;
use App\Models\Video;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    private Video $video;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::disk('local')->put('covers/c.png', 'png');
        Storage::disk('local')->put('videos/v.mp4', 'x');
        Setting::flushCache();

        $this->master = User::factory()->master()->create();
        $this->video = Video::create([
            'user_id' => $this->master->id, 'title' => 'Amor em Lisboa', 'genre' => Genre::Romance, 'age_rating' => AgeRating::Doze,
            'cover_path' => 'covers/c.png', 'video_path' => 'videos/v.mp4', 'video_mime' => 'video/mp4', 'video_size' => 1,
            'price_cents' => 4990,
        ]);
    }

    private function unlock(): void
    {
        $this->actingAs($this->master)->post('/valores/mostrar', ['password' => 'password'])->assertSessionHas('success');
    }

    public function test_money_parsing(): void
    {
        $this->assertSame(4990, Money::parse('49,90'));
        $this->assertSame(123456, Money::parse('R$ 1.234,56'));
        $this->assertSame(150000, Money::parse('1.500'));
        $this->assertNull(Money::parse(''));
        $this->assertSame('R$ 1.234,56', Money::format(123456));
    }

    public function test_video_price_and_client_price_default_and_override(): void
    {
        // Sem informar valor, o cliente herda o valor do vídeo.
        $this->actingAs($this->master)->post("/videos/{$this->video->id}/clientes", ['client_name' => 'Ana Souza']);
        // Com valor informado (desconto), vale o informado.
        $this->actingAs($this->master)->post('/clientes', ['video_id' => $this->video->id, 'client_name' => 'Bruno', 'price' => '39,90']);

        $this->assertSame(4990, ClientLink::where('client_name', 'Ana Souza')->value('price_cents'));
        $this->assertSame(3990, ClientLink::where('client_name', 'Bruno')->value('price_cents'));

        $this->actingAs($this->master)->post('/clientes', ['video_id' => $this->video->id, 'client_name' => 'X', 'price' => 'abc'])
            ->assertSessionHasErrors('price');
    }

    public function test_values_are_hidden_until_password_is_confirmed(): void
    {
        ClientLink::generateFor($this->video, $this->master, ['client_name' => 'Ana Souza', 'price_cents' => 4990]);

        // Oculto: nem aparece no HTML.
        $this->actingAs($this->master)->get('/financeiro')->assertOk()->assertSee('R$ ••••')->assertDontSee('49,90');
        $this->actingAs($this->master)->get('/dashboard')->assertOk()->assertDontSee('49,90');
        $this->actingAs($this->master)->get('/videos')->assertDontSee('49,90');

        // Senha errada não libera e fica registrada.
        $this->actingAs($this->master)->post('/valores/mostrar', ['password' => 'errada'])->assertSessionHas('finance_error');
        $this->actingAs($this->master)->get('/financeiro')->assertDontSee('49,90');
        $this->assertDatabaseHas('activity_logs', ['action' => 'finance.failed']);

        $this->unlock();
        $this->actingAs($this->master)->get('/financeiro')->assertSee('R$ 49,90')->assertSee('Amor em Lisboa');
        $this->actingAs($this->master)->get('/videos')->assertSee('R$ 49,90');
        $this->assertDatabaseHas('activity_logs', ['action' => 'finance.unlocked']);

        // Expira depois do tempo configurado.
        $this->travel(16)->minutes();
        $this->actingAs($this->master)->get('/financeiro')->assertDontSee('49,90');

        // Ocultar na hora.
        $this->unlock();
        $this->actingAs($this->master)->post('/valores/ocultar');
        $this->actingAs($this->master)->get('/financeiro')->assertDontSee('49,90');
    }

    public function test_editing_with_values_hidden_keeps_the_price(): void
    {
        $link = ClientLink::generateFor($this->video, $this->master, ['client_name' => 'Ana Souza', 'price_cents' => 4990]);

        $this->actingAs($this->master)->put("/clientes/{$link->id}", ['client_name' => 'Ana S.', 'price' => '']);
        $this->assertSame(4990, $link->fresh()->price_cents);

        $this->actingAs($this->master)->put("/videos/{$this->video->id}", [
            'title' => 'Amor em Lisboa', 'genre' => 'romance', 'age_rating' => '12', 'price' => '',
        ])->assertRedirect('/videos');
        $this->assertSame(4990, $this->video->fresh()->price_cents);
    }

    public function test_dashboard_and_finance_totals(): void
    {
        ClientLink::generateFor($this->video, $this->master, ['client_name' => 'Ana', 'price_cents' => 4990]);
        ClientLink::generateFor($this->video, $this->master, ['client_name' => 'Bruno', 'price_cents' => 3990]);
        $this->unlock();

        $this->actingAs($this->master)->get('/dashboard')
            ->assertOk()->assertSee('Faturamento total')->assertSee('R$ 89,80')->assertSee('R$ 44,90')
            ->assertSee('Links gerados por dia')->assertSee('Vídeos com mais clientes');
        $this->actingAs($this->master)->get('/financeiro')->assertSee('R$ 89,80')->assertSee('Vendas por mês');
    }

    public function test_whatsapp_message_uses_template_and_value(): void
    {
        $link = ClientLink::generateFor($this->video, $this->master, ['client_name' => 'Ana Souza', 'client_phone' => '11987654321', 'price_cents' => 4990]);
        $this->assertStringContainsString('Valor: R$ 49,90', $link->whatsappMessage());
        $this->assertStringContainsString('Olá, Ana!', $link->whatsappMessage());

        $this->actingAs($this->master)->put('/configuracoes', [
            'whatsapp_template' => "Oi {nome}, seu vídeo {video}: {link}\nValor {valor}", 'finance_minutes' => 30,
        ])->assertSessionHas('success');
        Setting::flushCache();
        $this->assertSame("Oi Ana, seu vídeo Amor em Lisboa: {$link->url()}\nValor R$ 49,90", $link->fresh()->whatsappMessage());

        // Sem valor, a linha do valor some.
        $free = ClientLink::generateFor($this->video, $this->master, ['client_name' => 'Carla', 'price_cents' => null]);
        $this->assertSame("Oi Carla, seu vídeo Amor em Lisboa: {$free->url()}", $free->whatsappMessage());

        $this->actingAs($this->master)->put('/configuracoes', ['whatsapp_template' => 'sem o link', 'finance_minutes' => 30])
            ->assertSessionHasErrors('whatsapp_template');
    }
}
