<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Video;
use App\Support\Noxem\NoxemPlayback;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class NoxemTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://noxem.test/api';

    private const REMOTE_ID = 'c3a1b2d4-1111-4abc-9def-0123456789ab';

    private const SESSION_ID = 'e7f1a2b3-4444-4abc-9def-0123456789ab';

    private const CDN_URL = 'https://cdn.noxem.test/playback.mp4?assinatura=1';

    private User $master;

    private array $responses = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config([
            'linkvideo.video_storage' => 'noxem',
            'services.noxem.url' => self::API,
            'services.noxem.key' => 'INSECURE-teste',
        ]);
        $this->master = User::factory()->master()->create();
        $this->responses = [
            'POST /streaming/videos' => ['id' => self::REMOTE_ID, 'status' => 'uploading'],
            'POST /streaming/videos/'.self::REMOTE_ID.'/uploads' => [
                'session' => ['id' => self::SESSION_ID, 'partSize' => 600, 'partCount' => 2],
                'parts' => [$this->part(1, 600), $this->part(2, 400)],
                'expiresIn' => 7200,
            ],
            'POST /streaming/uploads/'.self::SESSION_ID.'/parts' => ['parts' => [$this->part(2, 400)], 'expiresIn' => 7200],
            'POST /streaming/uploads/'.self::SESSION_ID.'/complete' => ['video' => ['id' => self::REMOTE_ID, 'status' => 'processing']],
            'POST /streaming/uploads/'.self::SESSION_ID.'/abort' => [],
            'GET /streaming/videos/'.self::REMOTE_ID => ['id' => self::REMOTE_ID, 'status' => 'processing'],
            'PATCH /streaming/videos/'.self::REMOTE_ID => ['id' => self::REMOTE_ID],
            'DELETE /streaming/videos/'.self::REMOTE_ID => [],
            'POST /streaming/videos/'.self::REMOTE_ID.'/playback' => [
                'url' => self::CDN_URL,
                'thumbnailUrl' => 'https://cdn.noxem.test/capa.jpg',
                'expiresAt' => now()->addHours(2)->toIso8601String(),
                'durationSec' => 60,
            ],
            'GET /streaming/contract' => ['active' => true, 'usage' => ['usedBytes' => 1024, 'capBytes' => 2048, 'videoCount' => 1]],
        ];
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $path = Str::after(Str::before($request->url(), '?'), self::API);
            $response = $this->responses[$request->method().' '.$path] ?? null;

            if (is_int($response)) {
                return Http::response(['message' => 'erro'], $response);
            }

            return $response === null ? null : Http::response(['success' => true, 'data' => $response]);
        });
    }

    private function part(int $number, int $size): array
    {
        return ['partNumber' => $number, 'size' => $size, 'url' => "https://r2.test/parte-{$number}"];
    }

    private function startUpload(): string
    {
        return $this->actingAs($this->master)
            ->postJson('/uploads/noxem', ['filename' => 'filme.mp4', 'filesize' => 1000, 'content_type' => 'video/mp4'])
            ->assertOk()
            ->assertJsonPath('partCount', 2)
            ->json('token');
    }

    private function completedUpload(): string
    {
        $token = $this->startUpload();
        $this->postJson("/uploads/noxem/{$token}/complete")->assertOk()->assertJson(['done' => true, 'token' => $token]);

        return $token;
    }

    private function fields(array $extra = []): array
    {
        return $extra + ['title' => 'Amor em Lisboa', 'genre' => 'drama', 'age_rating' => '12', 'duration' => 60];
    }

    private function remoteVideo(array $extra = []): Video
    {
        return Video::create($extra + [
            'user_id' => $this->master->id,
            'title' => 'Amor em Lisboa',
            'genre' => 'drama',
            'age_rating' => '12',
            'cover_path' => UploadedFile::fake()->image('capa.jpg')->store('covers', 'local'),
            'noxem_video_id' => self::REMOTE_ID,
            'noxem_status' => 'ready',
            'video_original_name' => 'filme.mp4',
            'video_mime' => 'video/mp4',
            'video_size' => 1000,
        ]);
    }

    private function assertCalled(string $method, string $path, int $times = 1): void
    {
        $calls = Http::recorded(fn (Request $request) => $request->method() === $method && Str::before($request->url(), '?') === self::API.$path);
        $this->assertCount($times, $calls, "{$method} {$path}");
    }

    public function test_upload_goes_to_noxem_and_film_is_registered_without_local_file(): void
    {
        $token = $this->completedUpload();

        $this->postJson('/videos', $this->fields(['video_token' => $token, 'cover' => UploadedFile::fake()->image('capa.jpg')]))->assertCreated();

        $video = Video::sole();
        $this->assertNull($video->video_path);
        $this->assertSame(self::REMOTE_ID, $video->noxem_video_id);
        $this->assertSame('processing', $video->noxem_status);
        $this->assertSame('processing', $video->playbackState());
        $this->assertSame([], Storage::disk('local')->files('videos'));
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === self::API.'/streaming/videos'
            && $request->hasHeader('Authorization', 'Bearer INSECURE-teste')
            && $request['sizeBytes'] === 1000
            && $request['visibility'] === 'private');
    }

    public function test_api_key_never_reaches_the_browser(): void
    {
        $this->actingAs($this->master)->get('/videos/create')->assertOk()->assertSee('noxem')->assertDontSee('INSECURE-teste');
    }

    public function test_expired_part_urls_are_signed_again(): void
    {
        $token = $this->startUpload();

        $this->postJson("/uploads/noxem/{$token}/parts", ['part_numbers' => [2, 99]])->assertOk()->assertJsonPath('parts.0.partNumber', 2);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/parts') && $request['partNumbers'] === [2]);
    }

    public function test_upload_belongs_to_who_started_it(): void
    {
        $token = $this->startUpload();
        $this->actingAs(User::factory()->master()->create());

        $this->postJson("/uploads/noxem/{$token}/parts", ['part_numbers' => [1]])->assertUnprocessable();
        $this->postJson("/uploads/noxem/{$token}/complete")->assertUnprocessable();
        $this->postJson("/uploads/noxem/{$token}/abort")->assertOk();
        $this->assertCalled('DELETE', '/streaming/videos/'.self::REMOTE_ID, 0);
    }

    public function test_completing_twice_is_safe(): void
    {
        $token = $this->completedUpload();

        $this->postJson("/uploads/noxem/{$token}/complete")->assertOk()->assertJson(['done' => true]);
        $this->assertCalled('POST', '/streaming/uploads/'.self::SESSION_ID.'/complete');
    }

    public function test_completion_with_lost_answer_is_recognized(): void
    {
        $token = $this->startUpload();
        $this->responses['POST /streaming/uploads/'.self::SESSION_ID.'/complete'] = 409;

        $this->postJson("/uploads/noxem/{$token}/complete")->assertOk()->assertJson(['done' => true]);
    }

    public function test_temporary_failure_lets_the_browser_continue(): void
    {
        $token = $this->startUpload();
        $this->responses['POST /streaming/uploads/'.self::SESSION_ID.'/parts'] = 500;

        $this->postJson("/uploads/noxem/{$token}/parts", ['part_numbers' => [1]])->assertStatus(503)->assertJson(['retry' => true]);
    }

    public function test_inactive_contract_is_explained(): void
    {
        $this->responses['POST /streaming/videos'] = 403;

        $this->actingAs($this->master)->postJson('/uploads/noxem', ['filename' => 'filme.mp4', 'filesize' => 1000])
            ->assertUnprocessable()
            ->assertJsonPath('errors.chunk.0', 'A Noxem Cloud recusou o pedido (contrato de streaming inativo ou chave sem permissão).');
    }

    public function test_discarded_upload_is_removed_from_noxem(): void
    {
        $open = $this->startUpload();
        $this->postJson("/uploads/noxem/{$open}/abort")->assertOk();
        $this->assertCalled('POST', '/streaming/uploads/'.self::SESSION_ID.'/abort');
        $this->assertCalled('DELETE', '/streaming/videos/'.self::REMOTE_ID);

        $completed = $this->completedUpload();
        $this->postJson("/uploads/noxem/{$completed}/abort")->assertOk();
        $this->assertCalled('POST', '/streaming/uploads/'.self::SESSION_ID.'/abort');
        $this->assertCalled('DELETE', '/streaming/videos/'.self::REMOTE_ID, 2);
    }

    public function test_upload_routes_are_closed_for_local_storage_and_common_users(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/uploads/noxem')->assertForbidden();

        config(['linkvideo.video_storage' => 'local']);
        $this->actingAs($this->master)->postJson('/uploads/noxem')->assertNotFound();
        $this->post('/videos/importar-noxem')->assertNotFound();
    }

    public function test_ready_film_plays_from_the_cdn_even_if_the_ip_changes(): void
    {
        $video = $this->remoteVideo();
        $page = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->get("/filme/{$video->slug}")->assertOk();
        preg_match('#<video[^>]+src="([^"]+)"#', $page->getContent(), $match);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->get(html_entity_decode($match[1]), ['Sec-Fetch-Dest' => 'video'])
            ->assertRedirect(self::CDN_URL)
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get("/filme/{$video->slug}/video")->assertForbidden();
    }

    public function test_panel_preview_plays_from_the_cdn(): void
    {
        $video = $this->remoteVideo();

        $this->get("/videos/{$video->id}/stream")->assertRedirect('/login');
        $this->actingAs($this->master)->get("/videos/{$video->id}/stream")->assertRedirect(self::CDN_URL);
    }

    public function test_playback_url_is_reused_until_it_gets_old(): void
    {
        $video = $this->remoteVideo();
        $this->actingAs($this->master);

        $this->get("/videos/{$video->id}/stream");
        $this->get("/videos/{$video->id}/stream");
        $this->assertCalled('POST', '/streaming/videos/'.self::REMOTE_ID.'/playback');

        $this->travel(90)->minutes();
        $this->get("/videos/{$video->id}/stream");
        $this->assertCalled('POST', '/streaming/videos/'.self::REMOTE_ID.'/playback', 2);
    }

    public function test_film_shows_notice_while_preparing_and_opens_when_ready(): void
    {
        $video = $this->remoteVideo(['noxem_status' => 'processing']);

        $this->get("/filme/{$video->slug}")->assertOk()->assertSee('Este filme está sendo preparado.')->assertDontSee('<video', false);
        $this->actingAs($this->master)->get("/videos/{$video->id}/stream")->assertStatus(503);

        $this->travel(1)->minutes();
        $this->responses['GET /streaming/videos/'.self::REMOTE_ID] = [
            'status' => 'ready', 'storageBytes' => 900, 'durationSec' => 59.6, 'width' => 720, 'height' => 1280,
        ];
        $this->get("/filme/{$video->slug}")->assertOk()->assertSee('<video', false);
        $video->refresh();
        $this->assertSame(['ready', 900, 60, 720, 1280], [$video->noxem_status, $video->video_size, $video->duration, $video->video_width, $video->video_height]);
    }

    public function test_failed_preparation_is_shown(): void
    {
        $this->responses['GET /streaming/videos/'.self::REMOTE_ID] = ['status' => 'failed', 'failureReason' => 'Codec inválido'];
        $video = $this->remoteVideo(['noxem_status' => 'processing']);

        $this->get("/filme/{$video->slug}")->assertSee('Este filme não está disponível no momento.');
        $this->actingAs($this->master)->get('/videos')->assertOk()->assertSee('Noxem · falhou')->assertSee('Codec inválido');
    }

    public function test_replacing_the_file_removes_the_old_copy(): void
    {
        $oldId = (string) Str::uuid();
        $this->responses["DELETE /streaming/videos/{$oldId}"] = [];
        $video = $this->remoteVideo(['noxem_video_id' => $oldId]);

        $this->actingAs($this->master)->put("/videos/{$video->id}", $this->fields(['video_token' => $this->completedUpload()]))->assertRedirect('/videos');

        $this->assertSame(self::REMOTE_ID, $video->refresh()->noxem_video_id);
        $this->assertCalled('DELETE', "/streaming/videos/{$oldId}");
        $this->assertCalled('DELETE', '/streaming/videos/'.self::REMOTE_ID, 0);
    }

    public function test_new_title_goes_to_noxem(): void
    {
        $video = $this->remoteVideo();

        $this->actingAs($this->master)->put("/videos/{$video->id}", $this->fields(['title' => 'Outro nome']))->assertRedirect('/videos');

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && $request->data() === ['title' => 'Outro nome']);
    }

    public function test_deleting_removes_from_noxem(): void
    {
        $video = $this->remoteVideo();

        $this->actingAs($this->master)->delete("/videos/{$video->id}")->assertRedirect('/videos');

        $this->assertCalled('DELETE', '/streaming/videos/'.self::REMOTE_ID);
    }

    public function test_import_registers_missing_films_once_and_keeps_remote_file_outside_production(): void
    {
        $this->responses['GET /streaming/videos'] = ['items' => [[
            'id' => self::REMOTE_ID, 'title' => 'Barco Fantasma', 'status' => 'ready', 'originalFilename' => 'barco.mp4',
            'storageBytes' => 5000, 'durationSec' => 120, 'width' => 720, 'height' => 1280, 'createdAt' => '2026-12-01T12:00:00.000Z',
        ]]];
        $this->actingAs($this->master);

        $this->post('/videos/importar-noxem')->assertRedirect('/videos')->assertSessionHas('success', fn (string $text) => str_starts_with($text, '1 vídeo importado'));
        $this->post('/videos/importar-noxem')->assertSessionHas('success', fn (string $text) => str_starts_with($text, 'Nenhum vídeo novo'));

        $video = Video::sole();
        $this->assertSame(['Barco Fantasma', 5000, 120], [$video->title, $video->video_size, $video->duration]);
        $this->get('/videos')->assertOk()->assertSee('o arquivo continua na Noxem Cloud');
        $this->delete("/videos/{$video->id}");
        $this->assertCalled('DELETE', '/streaming/videos/'.self::REMOTE_ID, 0);
    }

    public function test_import_skips_upload_still_being_registered(): void
    {
        $this->completedUpload();
        $this->responses['GET /streaming/videos'] = ['items' => [['id' => self::REMOTE_ID, 'title' => 'Em cadastro', 'status' => 'ready']]];

        $this->post('/videos/importar-noxem');

        $this->assertSame(0, Video::count());
    }

    public function test_migration_command_sends_local_files_and_frees_the_disk(): void
    {
        Storage::disk('local')->put('videos/filme.mp4', str_repeat('a', 600).str_repeat('b', 400));
        $video = $this->remoteVideo(['noxem_video_id' => null, 'noxem_status' => null, 'video_path' => 'videos/filme.mp4']);
        Http::fake(['https://r2.test/*' => Http::response()]);

        $this->artisan('linkvideo:noxem-migrar')->assertSuccessful();
        $video->refresh();
        $this->assertSame([self::REMOTE_ID, 'processing', 'videos/filme.mp4'], [$video->noxem_video_id, $video->noxem_status, $video->video_path]);
        $this->assertSame('ready', $video->playbackState());
        Http::assertSent(fn (Request $request) => $request->url() === 'https://r2.test/parte-2'
            && $request->body() === str_repeat('b', 400)
            && ! $request->hasHeader('Authorization'));

        $this->artisan('linkvideo:noxem-migrar --remover-locais')->assertSuccessful();
        Storage::disk('local')->assertExists('videos/filme.mp4');

        $this->responses['GET /streaming/videos/'.self::REMOTE_ID] = ['status' => 'ready'];
        $this->artisan('linkvideo:noxem-migrar --remover-locais')->assertSuccessful();
        Storage::disk('local')->assertMissing('videos/filme.mp4');
        $this->assertNull($video->refresh()->video_path);
        $this->artisan('linkvideo:verificar-videos')->expectsOutput('Nenhum vídeo para conferir.')->assertSuccessful();
    }

    public function test_list_sorts_by_every_column_and_shows_contract_usage(): void
    {
        $this->remoteVideo(['title' => 'Zona de Perigo', 'noxem_video_id' => (string) Str::uuid(), 'video_size' => 10]);
        $this->remoteVideo(['title' => 'Amor em Lisboa', 'video_size' => 20]);
        $this->actingAs($this->master);

        $this->get('/videos?sort=titulo&dir=asc')->assertOk()->assertSeeInOrder(['Amor em Lisboa', 'Zona de Perigo'])->assertSee('Na Noxem Cloud:');
        $this->get('/videos?sort=espaco&dir=asc')->assertSeeInOrder(['Zona de Perigo', 'Amor em Lisboa']);
        foreach (array_keys(Video::SORTS) as $column) {
            $this->get("/videos?sort={$column}&dir=desc")->assertOk();
        }
    }

    public function test_panel_stays_up_when_noxem_is_down(): void
    {
        $this->responses = array_map(fn () => 500, $this->responses);
        $video = $this->remoteVideo(['noxem_status' => 'processing']);

        $this->actingAs($this->master)->get('/videos')->assertOk();
        $this->get("/filme/{$video->slug}")->assertOk();
        Cache::flush();
        $this->assertNull(app(NoxemPlayback::class)->usage());
    }
}
