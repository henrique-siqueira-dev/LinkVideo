<?php

namespace App\Http\Controllers;

use App\Models\Video;
use App\Models\VideoDailyView;
use App\Support\CoverImage;
use App\Support\Noxem\NoxemCover;
use App\Support\Noxem\NoxemPlayback;
use App\Support\ProtectedMedia;
use App\Support\VideoStream;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FilmController extends Controller
{
    public function show(Request $request, string $slug, NoxemPlayback $noxem): Response
    {
        $video = $this->find($slug);

        if (! VideoDailyView::isBot($request) && ! $request->user()?->isMaster()) {
            VideoDailyView::record($video, $request);
        }

        $noxem->refresh($video);

        $response = response()->view('film.watch', [
            'video' => $video,
            'streamUrl' => ProtectedMedia::signedUrl('film.stream', ['slug' => $video->slug]),
            'coverUrl' => ProtectedMedia::signedUrl('film.cover', ['slug' => $video->slug]),
            'footer' => config('app.name'),
        ]);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function stream(Request $request, string $slug): Response
    {
        $video = $this->authorizeMedia($request, $slug);

        return VideoStream::respond($video, fn () => ProtectedMedia::file($video->video_path, [
            'Content-Type' => $video->video_mime,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store, no-transform',
        ]));
    }

    public function cover(Request $request, string $slug, NoxemCover $noxemCover): Response
    {
        $video = $this->authorizeMedia($request, $slug);

        $coverPath = $noxemCover->path($video);

        if (! $coverPath) {
            return CoverImage::placeholder();
        }

        return ProtectedMedia::file(CoverImage::path($coverPath), ['Cache-Control' => 'private, max-age=3600']);
    }

    private function find(string $slug): Video
    {
        return Video::where('slug', $slug)->firstOrFail();
    }

    private function authorizeMedia(Request $request, string $slug): Video
    {
        $video = $this->find($slug);
        ProtectedMedia::blockDirectOpen($request);
        abort_unless($request->user()?->isMaster() || ProtectedMedia::hasValidSignature($request), 403);

        return $video;
    }
}
