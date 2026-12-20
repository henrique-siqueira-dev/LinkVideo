<?php

namespace App\Http\Controllers;

use App\Enums\AgeRating;
use App\Enums\Genre;
use App\Http\Requests\VideoRequest;
use App\Models\ActivityLog;
use App\Models\Video;
use App\Support\Bytes;
use App\Support\CoverImage;
use App\Support\ChunkedUpload;
use App\Support\Finance;
use App\Support\Money;
use App\Support\Noxem\NoxemClient;
use App\Support\Noxem\NoxemException;
use App\Support\Noxem\NoxemPlayback;
use App\Support\Noxem\NoxemUploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class VideoController extends Controller
{
    public function index(Request $request, NoxemPlayback $noxem): View
    {
        $filters = $request->only(['q', 'genre', 'rating']);
        ['sort' => $sort, 'direction' => $direction] = Video::sorting($request);
        $videos = Video::query()->with('user')->withSum('dailyViews as views_total', 'views')->filter($filters)->sorted($sort, $direction)->paginate(20)->withQueryString();
        $noxem->refreshMany($videos->getCollection());
        $usage = $noxem->usage();

        return view('videos.index', [
            'videos' => $videos,
            'filters' => $filters,
            'sort' => $sort,
            'direction' => $direction,
            'canImport' => NoxemClient::enabled(),
            'genres' => Genre::options(),
            'ratings' => AgeRating::options(),
            'storage' => [
                'used' => Bytes::human(Video::totalDiskUsage()),
                'count' => Video::count(),
                'noxem' => $usage ? [
                    'used' => Bytes::human($usage['usedBytes']),
                    'cap' => $usage['capBytes'] > 0 ? Bytes::human($usage['capBytes']) : null,
                ] : null,
            ],
        ]);
    }

    public function create(): View
    {
        $data = $this->formData(new Video);
        $data['upload'] += [
            'storeUrl' => route('videos.store'),
            'batchMaxBytes' => config('linkvideo.uploads.batch_max_mb') * 1024 * 1024,
            'batchMaxLabel' => Bytes::human(config('linkvideo.uploads.batch_max_mb') * 1024 * 1024),
        ];

        return view('videos.queue', $data);
    }

    public function store(VideoRequest $request): RedirectResponse|JsonResponse
    {
        $upload = $this->claimUpload($request);

        $video = Video::create([
            ...$request->safe()->only(['title', 'description', 'genre', 'age_rating']),
            ...$upload,
            'price_cents' => Money::parse($request->validated('price')),
            'user_id' => $request->user()->id,
            'cover_path' => $request->file('cover')->store('covers', 'local'),
        ]);
        $this->syncNoxemTitle($video);

        ActivityLog::record('video.created', "Cadastrou o vídeo “{$video->title}” ({$video->formattedSize()})", $video);

        if ($request->expectsJson()) {
            return response()->json([
                'id' => $video->id,
                'title' => $video->title,
                'fixed_url' => $video->fixedUrl(),
            ], 201);
        }

        return redirect()->route('videos.index')->with('success', "Vídeo “{$video->title}” cadastrado com sucesso.");
    }

    public function edit(Video $video): View
    {
        return view('videos.form', $this->formData($video));
    }

    public function update(VideoRequest $request, Video $video, NoxemPlayback $noxem): RedirectResponse
    {
        $data = $request->safe()->only(['title', 'description', 'genre', 'age_rating']);
        $oldFiles = [];
        $oldNoxemId = null;
        $replacesVideo = $request->filled('video_token');

        if ($request->filled('price') || Finance::visible()) {
            $data['price_cents'] = Money::parse($request->validated('price'));
        }

        if ($replacesVideo) {
            $data += $this->claimUpload($request);
            $oldFiles[] = $video->video_path;
            $oldNoxemId = $video->ownsNoxemCopy() ? $video->noxem_video_id : null;
        }

        if ($request->hasFile('cover')) {
            $oldFiles[] = $video->cover_path;
            CoverImage::forget($video->cover_path);
            $data['cover_path'] = $request->file('cover')->store('covers', 'local');
        }

        $video->fill($data);
        $changes = array_values(array_intersect(array_keys($video->getDirty()), ['title', 'description', 'genre', 'age_rating', 'price_cents']));
        $video->save();
        Storage::disk('local')->delete(array_filter($oldFiles));
        if ($oldNoxemId) {
            $noxem->forget($oldNoxemId);
        }
        if ($replacesVideo || in_array('title', $changes, true)) {
            $this->syncNoxemTitle($video);
        }

        $extra = array_filter([
            $replacesVideo ? 'trocou o arquivo de vídeo' : null,
            isset($data['cover_path']) ? 'trocou a capa' : null,
        ]);
        ActivityLog::record('video.updated', "Editou o vídeo “{$video->title}”".($extra ? ' e '.implode(' e ', $extra) : ''), $video, array_filter(['campos' => $changes]));

        return redirect()->route('videos.index')->with('success', "Vídeo “{$video->title}” atualizado.");
    }

    public function destroy(Video $video): RedirectResponse
    {
        $video->delete();
        ActivityLog::record('video.deleted', "Excluiu o vídeo “{$video->title}” (o link fixo dele parou de funcionar)", $video);

        return redirect()->route('videos.index')->with('success', "Vídeo “{$video->title}” excluído.");
    }

    private function claimUpload(VideoRequest $request): array
    {
        $uploads = app(NoxemClient::enabled() ? NoxemUploads::class : ChunkedUpload::class);
        $upload = $uploads->claim($request->validated('video_token'), $request->user()->id);
        $noxemId = $upload['noxem_video_id'] ?? null;

        return [
            'video_path' => $upload['path'] ?? null,
            'noxem_video_id' => $noxemId,
            'noxem_status' => $noxemId ? 'processing' : null,
            'noxem_error' => null,
            'noxem_imported' => false,
            'video_mime' => $upload['mime'],
            'video_size' => $upload['size'],
            'video_original_name' => $upload['original_name'],
            'duration' => $request->validated('duration') ?? $upload['duration'] ?? null,
            'video_width' => $request->validated('video_width') ?? $upload['width'] ?? null,
            'video_height' => $request->validated('video_height') ?? $upload['height'] ?? null,
        ];
    }

    private function syncNoxemTitle(Video $video): void
    {
        if (! $video->ownsNoxemCopy()) {
            return;
        }

        try {
            app(NoxemClient::class)->updateVideo($video->noxem_video_id, ['title' => mb_substr($video->title, 0, 200)]);
        } catch (NoxemException $e) {
            report($e);
        }
    }

    private function formData(Video $video): array
    {
        return [
            'video' => $video,
            'genres' => Genre::options(),
            'ratings' => AgeRating::cases(),
            'upload' => [
                'driver' => NoxemClient::enabled() ? 'noxem' : 'local',
                'noxem' => NoxemClient::enabled() ? [
                    'startUrl' => route('uploads.noxem.start'),
                    'signUrl' => route('uploads.noxem.sign', '__TOKEN__'),
                    'completeUrl' => route('uploads.noxem.complete', '__TOKEN__'),
                    'abortUrl' => route('uploads.noxem.abort', '__TOKEN__'),
                ] : null,
                'url' => route('uploads.chunk'),
                'chunkSize' => ChunkedUpload::chunkSize(),
                'maxBytes' => ChunkedUpload::maxBytes(),
                'maxLabel' => Bytes::human(ChunkedUpload::maxBytes()),
                'extensions' => config('linkvideo.uploads.video_extensions'),
            ],
        ];
    }
}
