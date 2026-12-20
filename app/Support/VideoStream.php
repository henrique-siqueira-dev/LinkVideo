<?php

namespace App\Support;

use App\Models\Video;
use App\Support\Noxem\NoxemException;
use App\Support\Noxem\NoxemPlayback;
use Closure;
use Symfony\Component\HttpFoundation\Response;

class VideoStream
{
    public static function respond(Video $video, Closure $localFile): Response
    {
        if ($video->noxem_video_id) {
            $url = null;

            try {
                $url = app(NoxemPlayback::class)->url($video);
            } catch (NoxemException $e) {
                report($e);
            }

            if ($url) {
                return redirect()->away($url, 302, [
                    'Cache-Control' => 'no-store, private',
                    'Referrer-Policy' => 'no-referrer',
                    'X-Robots-Tag' => 'noindex',
                ]);
            }

            if (! $video->video_path) {
                abort(503, 'O vídeo ainda está sendo preparado.', ['Retry-After' => '30']);
            }
        }

        return $localFile();
    }
}
