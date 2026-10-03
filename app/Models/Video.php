<?php

namespace App\Models;

use App\Enums\AgeRating;
use App\Enums\Genre;
use App\Support\Bytes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Video extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'description',
        'genre',
        'age_rating',
        'price_cents',
        'cover_path',
        'video_path',
        'video_original_name',
        'video_mime',
        'video_size',
        'duration',
    ];

    protected function casts(): array
    {
        return [
            'genre' => Genre::class,
            'age_rating' => AgeRating::class,
            'video_size' => 'integer',
            'duration' => 'integer',
            'price_cents' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Ao excluir o registro, remove também os arquivos do disco.
        static::deleted(function (Video $video) {
            Storage::disk('local')->delete(array_filter([$video->cover_path, $video->video_path]));
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function clientLinks(): HasMany
    {
        return $this->hasMany(ClientLink::class);
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['q'] ?? null, fn (Builder $q, string $term) => $q->where('title', 'like', '%'.$term.'%'))
            ->when(Genre::tryFrom($filters['genre'] ?? ''), fn (Builder $q, Genre $genre) => $q->where('genre', $genre))
            ->when(AgeRating::tryFrom($filters['rating'] ?? ''), fn (Builder $q, AgeRating $rating) => $q->where('age_rating', $rating));
    }

    public function coverUrl(): string
    {
        return route('videos.cover', ['video' => $this, 'v' => $this->updated_at?->timestamp]);
    }

    public function streamUrl(): string
    {
        return route('videos.stream', $this);
    }

    public function formattedDuration(): ?string
    {
        if (! $this->duration) {
            return null;
        }

        $hours = intdiv($this->duration, 3600);
        $minutes = intdiv($this->duration % 3600, 60);
        $seconds = $this->duration % 60;

        if ($hours > 0) {
            return $minutes > 0 ? "{$hours}h {$minutes}min" : "{$hours}h";
        }

        return $minutes > 0 ? "{$minutes}min" : "{$seconds}s";
    }

    public function formattedSize(): string
    {
        return Bytes::human($this->video_size);
    }

    public function coverSize(): int
    {
        try {
            return Storage::disk('local')->size($this->cover_path);
        } catch (\Throwable) {
            return 0;
        }
    }

    /** Espaço que o vídeo ocupa no servidor (arquivo de vídeo + capa). */
    public function diskUsage(): int
    {
        return $this->video_size + $this->coverSize();
    }

    public function formattedDiskUsage(): string
    {
        return Bytes::human($this->diskUsage());
    }

    /** Espaço total ocupado por todos os vídeos e capas. */
    public static function totalDiskUsage(): int
    {
        return (int) static::sum('video_size')
            + static::query()->get(['cover_path'])->sum(fn (self $video) => $video->coverSize());
    }

    /** Dados usados pelo modal do player (Alpine.js). */
    public function toPlayerPayload(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'genre' => $this->genre->label(),
            'rating' => $this->age_rating->value,
            'ratingLabel' => $this->age_rating->label(),
            'ratingClasses' => $this->age_rating->badgeClasses(),
            'duration' => $this->formattedDuration(),
            'cover' => $this->coverUrl(),
            'src' => $this->streamUrl(),
            'mime' => $this->video_mime,
        ];
    }
}
