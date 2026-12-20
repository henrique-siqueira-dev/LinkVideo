<?php

namespace App\Support\Noxem;

use App\Models\Video;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class NoxemPlayback
{
    private const STATUS_EVERY_SECONDS = 15;

    private const REFRESH_LIMIT = 10;

    private const URL_MARGIN_SECONDS = 600;

    public function __construct(private NoxemClient $client) {}

    public function url(Video $video): ?string
    {
        if (! $video->noxem_video_id || ! $this->refresh($video)->isNoxemReady()) {
            return null;
        }

        $key = "noxem-playback:{$video->noxem_video_id}";

        if ($url = Cache::get($key)) {
            return $url;
        }

        $playback = $this->client->playback($video->noxem_video_id);
        $url = (string) $playback['url'];

        $duration = (int) round($playback['durationSec'] ?? $video->duration ?? 0);
        $expiresAt = isset($playback['expiresAt']) ? CarbonImmutable::parse($playback['expiresAt']) : now()->addMinutes(15);
        $remaining = (int) floor(now()->diffInSeconds($expiresAt, false));
        $seconds = intdiv($remaining, 2);
        if ($duration > 0) {
            $seconds = min($seconds, $remaining - $duration - self::URL_MARGIN_SECONDS);
        }
        if ($seconds > 30) {
            Cache::put($key, $url, $seconds);
        }

        if (! $video->duration && isset($playback['durationSec'])) {
            $video->forceFill(['duration' => (int) round($playback['durationSec'])])->saveQuietly();
        }

        return $url;
    }

    public function refresh(Video $video): Video
    {
        if (! $video->noxem_video_id || $video->isNoxemReady() || $video->noxem_status === 'failed') {
            return $video;
        }

        if (! Cache::add("noxem-status:{$video->noxem_video_id}", true, self::STATUS_EVERY_SECONDS)) {
            return $video;
        }

        try {
            $remote = $this->client->video($video->noxem_video_id);
        } catch (NoxemException $e) {
            Log::warning("Noxem: não foi possível consultar o vídeo {$video->id}: {$e->getMessage()}");

            return $video;
        }

        $status = in_array($remote['status'] ?? null, ['uploading', 'processing', 'ready', 'failed'], true)
            ? $remote['status']
            : $video->noxem_status;

        $size = (int) ($remote['storageBytes'] ?? $remote['sizeBytes'] ?? 0);
        $duration = isset($remote['durationSec']) ? (int) round($remote['durationSec']) : null;

        $video->forceFill([
            ...($size > 0 ? ['video_size' => $size] : []),
            'duration' => $video->duration ?? $duration,
            'video_width' => $video->video_width ?? $remote['width'] ?? null,
            'video_height' => $video->video_height ?? $remote['height'] ?? null,
            'noxem_status' => $status,
            'noxem_error' => $status === 'failed' ? mb_substr((string) ($remote['failureReason'] ?? 'Falha no preparo do vídeo.'), 0, 500) : null,
        ])->saveQuietly();

        return $video;
    }

    public function refreshMany(iterable $videos): void
    {
        $pending = collect($videos)
            ->filter(fn (Video $video) => $video->noxem_video_id && in_array($video->noxem_status, ['uploading', 'processing'], true))
            ->take(self::REFRESH_LIMIT);

        foreach ($pending as $video) {
            $this->refresh($video);
        }
    }

    public function usage(): ?array
    {
        if (! NoxemClient::enabled()) {
            return null;
        }

        $usage = Cache::get('noxem-usage');

        if ($usage === null) {
            try {
                $contract = $this->client->contract();
            } catch (NoxemException $e) {
                Log::warning("Noxem: não foi possível consultar o uso do contrato: {$e->getMessage()}");
                Cache::put('noxem-usage', [], 60);

                return null;
            }

            $usage = [
                'usedBytes' => (int) ($contract['usage']['usedBytes'] ?? 0),
                'capBytes' => (int) ($contract['usage']['capBytes'] ?? 0),
                'videoCount' => (int) ($contract['usage']['videoCount'] ?? 0),
            ];
            Cache::put('noxem-usage', $usage, 300);
        }

        return $usage ?: null;
    }

    public function forget(?string $noxemVideoId): void
    {
        if (! $noxemVideoId) {
            return;
        }

        Cache::forget("noxem-playback:{$noxemVideoId}");
        Cache::forget('noxem-usage');

        try {
            $this->client->deleteVideo($noxemVideoId);
        } catch (NoxemException $e) {
            if ($e->status !== 404) {
                report($e);
            }
        }
    }
}
