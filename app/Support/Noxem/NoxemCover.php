<?php

namespace App\Support\Noxem;

use App\Models\Video;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class NoxemCover
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    private const RETRY_AFTER_SECONDS = 60;

    public function __construct(private NoxemClient $client) {}

    public function path(Video $video): ?string
    {
        if ($video->cover_path || ! $video->isNoxemReady()) {
            return $video->cover_path;
        }

        $failedKey = "noxem-cover-failed:{$video->noxem_video_id}";

        if (Cache::has($failedKey)) {
            return null;
        }

        try {
            return Cache::lock("noxem-cover:{$video->noxem_video_id}", 40)
                ->block(15, fn () => $video->refresh()->cover_path ?? $this->download($video));
        } catch (Throwable $e) {
            report($e);
            Cache::put($failedKey, true, self::RETRY_AFTER_SECONDS);

            return null;
        }
    }

    private function download(Video $video): string
    {
        $url = $this->client->playback($video->noxem_video_id)['thumbnailUrl'] ?? null;

        if (! $url) {
            throw new RuntimeException("A Noxem não tem miniatura para o vídeo {$video->id}.");
        }

        $response = Http::timeout(10)->get($url);
        $image = $response->body();

        if ($response->failed() || strlen($image) > self::MAX_BYTES || ! @getimagesizefromstring($image)) {
            throw new RuntimeException("Miniatura inválida da Noxem para o vídeo {$video->id} (HTTP {$response->status()}).");
        }

        $path = 'covers/'.Str::random(40).'.jpg';
        Storage::disk('local')->put($path, $image);
        $video->forceFill(['cover_path' => $path])->saveQuietly();

        return $path;
    }
}
