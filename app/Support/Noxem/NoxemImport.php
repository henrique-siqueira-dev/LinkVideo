<?php

namespace App\Support\Noxem;

use App\Enums\AgeRating;
use App\Enums\Genre;
use App\Models\Video;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class NoxemImport
{
    public const GENRE = Genre::Drama;

    public const AGE_RATING = AgeRating::Dezoito;

    private const MAX_PAGES = 500;

    private const LOCK_SECONDS = 280;

    public function __construct(private NoxemClient $client) {}

    public function run(int $userId): int
    {
        $lock = Cache::lock('noxem-import', self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw new NoxemException('Já existe uma importação em andamento. Aguarde ela terminar.');
        }

        try {
            return $this->import($this->remoteVideos(), $userId);
        } finally {
            $lock->release();
        }
    }

    private function remoteVideos(): Collection
    {
        $videos = collect();

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $known = $videos->count();
            $videos = $videos->union(collect($this->client->readyVideos($page))->keyBy('id'));

            if ($videos->count() === $known) {
                break;
            }
        }

        return $videos;
    }

    private function import(Collection $remote, int $userId): int
    {
        $registered = Video::whereNotNull('noxem_video_id')->pluck('noxem_video_id')->flip();
        $missing = $remote->filter(fn (array $item, string $id) => $item['status'] === 'ready'
            && ! $registered->has($id)
            && ! NoxemUploads::isPending($id));

        DB::transaction(fn () => $missing->each(fn (array $item) => $this->register($item, $userId)));

        return $missing->count();
    }

    private function register(array $item, int $userId): void
    {
        $createdAt = isset($item['createdAt'])
            ? CarbonImmutable::parse($item['createdAt'])->setTimezone(config('app.timezone'))
            : now();

        (new Video)->forceFill([
            'user_id' => $userId,
            'title' => mb_substr($item['title'], 0, 150),
            'description' => $item['description'] ?? null,
            'genre' => self::GENRE,
            'age_rating' => self::AGE_RATING,
            'noxem_video_id' => $item['id'],
            'noxem_status' => 'ready',
            'noxem_imported' => true,
            'video_original_name' => $item['originalFilename'] ?? null,
            'video_mime' => 'video/mp4',
            'video_size' => (int) ($item['storageBytes'] ?? $item['declaredBytes'] ?? 0),
            'duration' => isset($item['durationSec']) ? (int) round($item['durationSec']) : null,
            'video_width' => $item['width'] ?? null,
            'video_height' => $item['height'] ?? null,
            'created_at' => $createdAt,
        ])->save();
    }
}
