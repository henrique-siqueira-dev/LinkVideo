<?php

namespace App\Support\Noxem;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class NoxemClient
{
    public static function enabled(): bool
    {
        return config('linkvideo.video_storage') === 'noxem';
    }

    public function contract(): array
    {
        return $this->send('get', '/streaming/contract');
    }

    public function createVideo(string $title, int $sizeBytes, ?string $filename, ?string $contentType): array
    {
        return $this->send('post', '/streaming/videos', array_filter([
            'title' => mb_substr($title, 0, 200) ?: 'Vídeo',
            'sizeBytes' => $sizeBytes,
            'filename' => $filename ? mb_substr($filename, 0, 255) : null,
            'contentType' => $contentType,
            'visibility' => 'private',
        ], fn ($value) => $value !== null));
    }

    public function readyVideos(int $page): array
    {
        return $this->send('get', "/streaming/videos?page={$page}&status=ready")['items'] ?? [];
    }

    public function video(string $videoId): array
    {
        return $this->send('get', "/streaming/videos/{$videoId}");
    }

    public function updateVideo(string $videoId, array $fields): array
    {
        return $this->send('patch', "/streaming/videos/{$videoId}", $fields);
    }

    public function deleteVideo(string $videoId): void
    {
        $this->send('delete', "/streaming/videos/{$videoId}");
    }

    public function createUpload(string $videoId, int $sizeBytes): array
    {
        return $this->send('post', "/streaming/videos/{$videoId}/uploads", ['sizeBytes' => $sizeBytes]);
    }

    public function signParts(string $sessionId, array $partNumbers): array
    {
        return $this->send('post', "/streaming/uploads/{$sessionId}/parts", ['partNumbers' => array_values($partNumbers)]);
    }

    public function completeUpload(string $sessionId): array
    {
        return $this->send('post', "/streaming/uploads/{$sessionId}/complete");
    }

    public function abortUpload(string $sessionId): void
    {
        $this->send('post', "/streaming/uploads/{$sessionId}/abort");
    }

    public function playback(string $videoId): array
    {
        return $this->send('post', "/streaming/videos/{$videoId}/playback");
    }

    private function request(bool $idempotent): PendingRequest
    {
        $key = config('services.noxem.key');

        if (blank($key)) {
            throw new NoxemException('NOXEM_API_KEY não configurada.');
        }

        $request = Http::baseUrl(config('services.noxem.url'))
            ->withToken($key)
            ->acceptJson()
            ->timeout(config('services.noxem.timeout'));

        return $idempotent
            ? $request->retry(2, 500, fn ($e) => $e instanceof ConnectionException
                || ($e instanceof RequestException && $e->response->serverError()), throw: false)
            : $request;
    }

    private function send(string $method, string $path, array $data = []): array
    {
        $idempotent = in_array($method, ['get', 'delete'], true);

        try {
            $response = $idempotent
                ? $this->request(true)->{$method}($path)
                : $this->request(false)->asJson()->{$method}($path, $data ?: (object) []);
        } catch (ConnectionException $e) {
            throw NoxemException::unreachable($e);
        }

        if ($response->failed() || $response->json('success') === false) {
            throw NoxemException::fromResponse($response, $method, $path);
        }

        $data = $response->json('data');

        return is_array($data) ? $data : [];
    }
}
