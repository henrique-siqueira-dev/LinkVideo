<?php

namespace App\Http\Controllers;

use App\Models\Video;
use App\Support\CoverImage;
use App\Support\Noxem\NoxemCover;
use App\Support\VideoStream;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class MediaController extends Controller
{
    public function stream(Video $video): Response
    {
        return VideoStream::respond($video, fn () => $this->file($video->video_path, $video->video_mime, [
            'Cache-Control' => 'private, no-transform',
        ]));
    }

    public function cover(Video $video, NoxemCover $noxemCover): Response
    {
        $coverPath = $noxemCover->path($video);

        if (! $coverPath) {
            return CoverImage::placeholder();
        }

        return $this->file(CoverImage::path($coverPath), null, [
            'Cache-Control' => 'private, max-age=2592000',
        ]);
    }

    private function file(string $relativePath, ?string $mime, array $headers): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($relativePath), 404);

        if ($mime) {
            $headers['Content-Type'] = $mime;
        }

        return response()->file($disk->path($relativePath), $headers);
    }
}
