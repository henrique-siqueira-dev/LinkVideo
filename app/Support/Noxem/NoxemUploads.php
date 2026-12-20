<?php

namespace App\Support\Noxem;

use App\Support\Bytes;
use App\Support\ChunkedUpload;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class NoxemUploads
{
    private const TTL_SECONDS = 86400;

    public function __construct(private NoxemClient $client) {}

    public function start(int $userId, string $filename, int $filesize, ?string $contentType): array
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (! in_array($extension, config('linkvideo.uploads.video_extensions'), true)) {
            throw ValidationException::withMessages(['chunk' => 'Formato não suportado. Envie MP4, M4V, WEBM ou MOV.']);
        }

        if ($filesize > ChunkedUpload::maxBytes()) {
            throw ValidationException::withMessages(['chunk' => 'O vídeo excede o limite de '.Bytes::human(ChunkedUpload::maxBytes()).'.']);
        }

        $name = Str::limit(basename($filename), 250, '');
        $mime = $this->mime($extension, $contentType);

        $video = $this->call(fn () => $this->client->createVideo(pathinfo($name, PATHINFO_FILENAME), $filesize, $name, $mime));

        try {
            $upload = $this->call(fn () => $this->client->createUpload($video['id'], $filesize));
        } catch (ValidationException|HttpResponseException $e) {
            $this->forgetRemote($video['id']);
            throw $e;
        }

        $token = (string) Str::uuid();
        $this->put($token, [
            'user_id' => $userId,
            'video_id' => $video['id'],
            'session_id' => $upload['session']['id'],
            'part_count' => (int) $upload['session']['partCount'],
            'name' => $name,
            'mime' => $mime,
            'size' => $filesize,
            'complete' => false,
        ]);

        return [
            'token' => $token,
            'partSize' => (int) $upload['session']['partSize'],
            'partCount' => (int) $upload['session']['partCount'],
            'parts' => $this->parts($upload['parts'] ?? []),
            'expiresIn' => (int) ($upload['expiresIn'] ?? 7200),
        ];
    }

    public function sign(string $token, int $userId, array $partNumbers): array
    {
        $meta = $this->open($token, $userId);
        $numbers = collect($partNumbers)->map(fn ($n) => (int) $n)
            ->filter(fn ($n) => $n >= 1 && $n <= $meta['part_count'])->unique()->take(100)->values()->all();

        if (! $numbers) {
            throw ValidationException::withMessages(['chunk' => 'Partes inválidas. Reinicie o envio.']);
        }

        $signed = $this->call(fn () => $this->client->signParts($meta['session_id'], $numbers));

        return ['parts' => $this->parts($signed['parts'] ?? []), 'expiresIn' => (int) ($signed['expiresIn'] ?? 7200)];
    }

    public function complete(string $token, int $userId): array
    {
        $meta = Str::isUuid($token) ? $this->meta($token) : null;

        if ($meta && $meta['user_id'] === $userId && $meta['complete']) {
            return ['done' => true, 'token' => $token];
        }

        $meta = $this->open($token, $userId);

        try {
            $this->client->completeUpload($meta['session_id']);
        } catch (NoxemException $e) {
            if (! $this->alreadyCompleted($meta['video_id'])) {
                throw $this->failure($e);
            }
        }

        $meta['complete'] = true;
        $this->put($token, $meta);

        return ['done' => true, 'token' => $token];
    }

    public function abort(string $token, int $userId): void
    {
        $meta = $this->meta($token);

        if (! $meta || $meta['user_id'] !== $userId) {
            return;
        }

        Cache::forget($this->key($token));
        Cache::forget(self::pendingKey($meta['video_id']));

        if (! $meta['complete']) {
            try {
                $this->client->abortUpload($meta['session_id']);
            } catch (NoxemException) {
            }
        }
        $this->forgetRemote($meta['video_id']);
    }

    public function claim(string $token, int $userId): array
    {
        $meta = Str::isUuid($token) ? $this->meta($token) : null;

        if (! $meta || ! $meta['complete'] || $meta['user_id'] !== $userId) {
            throw ValidationException::withMessages(['video_token' => 'O envio do vídeo não foi concluído. Selecione o arquivo novamente.']);
        }

        Cache::forget($this->key($token));
        Cache::forget(self::pendingKey($meta['video_id']));

        return [
            'noxem_video_id' => $meta['video_id'],
            'mime' => 'video/mp4',
            'size' => $meta['size'],
            'original_name' => $meta['name'],
        ];
    }

    private function open(string $token, int $userId): array
    {
        $meta = Str::isUuid($token) ? $this->meta($token) : null;

        if (! $meta || $meta['user_id'] !== $userId || $meta['complete']) {
            throw ValidationException::withMessages(['chunk' => 'Envio não encontrado. Selecione o vídeo novamente.']);
        }

        return $meta;
    }

    private function alreadyCompleted(string $videoId): bool
    {
        try {
            return in_array($this->client->video($videoId)['status'] ?? null, ['processing', 'ready'], true);
        } catch (NoxemException) {
            return false;
        }
    }

    private function call(callable $callback): array
    {
        try {
            return $callback();
        } catch (NoxemException $e) {
            throw $this->failure($e);
        }
    }

    private function failure(NoxemException $e): ValidationException|HttpResponseException
    {
        if ($e->isTemporary()) {
            return new HttpResponseException(response()->json(['message' => $e->getMessage(), 'retry' => true], 503));
        }

        return ValidationException::withMessages(['chunk' => $e->getMessage()]);
    }

    private function forgetRemote(string $videoId): void
    {
        try {
            $this->client->deleteVideo($videoId);
        } catch (NoxemException) {
        }
    }

    private function parts(array $parts): array
    {
        return array_map(fn (array $part) => [
            'partNumber' => (int) $part['partNumber'],
            'size' => (int) $part['size'],
            'url' => (string) $part['url'],
        ], $parts);
    }

    private function mime(string $extension, ?string $contentType): string
    {
        if ($contentType && preg_match('#^video/[\w.+-]{1,100}$#', $contentType)) {
            return $contentType;
        }

        return match ($extension) {
            'webm' => 'video/webm',
            'mov' => 'video/quicktime',
            default => 'video/mp4',
        };
    }

    private function meta(string $token): ?array
    {
        return Cache::get($this->key($token));
    }

    private function put(string $token, array $meta): void
    {
        Cache::put($this->key($token), $meta, self::TTL_SECONDS);
        Cache::put(self::pendingKey($meta['video_id']), true, self::TTL_SECONDS);
    }

    public static function isPending(string $videoId): bool
    {
        return Cache::has(self::pendingKey($videoId));
    }

    private static function pendingKey(string $videoId): string
    {
        return 'noxem-upload-pending:'.$videoId;
    }

    private function key(string $token): string
    {
        return 'noxem-upload:'.$token;
    }
}
