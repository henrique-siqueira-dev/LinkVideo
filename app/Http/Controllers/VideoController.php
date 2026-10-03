<?php

namespace App\Http\Controllers;

use App\Enums\AgeRating;
use App\Enums\Genre;
use App\Http\Requests\VideoRequest;
use App\Models\Video;
use App\Support\Bytes;
use App\Support\ChunkedUpload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class VideoController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->only(['q', 'genre', 'rating']);

        return view('videos.index', [
            'videos' => Video::query()->with('user')->withCount('clientLinks')->filter($filters)->latest()->paginate(20)->withQueryString(),
            'filters' => $filters,
            'genres' => Genre::options(),
            'ratings' => AgeRating::options(),
        ]);
    }

    public function create(): View
    {
        return view('videos.form', $this->formData(new Video));
    }

    public function store(VideoRequest $request, ChunkedUpload $uploads): RedirectResponse
    {
        $upload = $uploads->claim($request->validated('video_token'), $request->user()->id);

        $video = Video::create([
            ...$request->safe()->only(['title', 'description', 'genre', 'age_rating', 'duration']),
            'user_id' => $request->user()->id,
            'cover_path' => $request->file('cover')->store('covers', 'local'),
            'video_path' => $upload['path'],
            'video_mime' => $upload['mime'],
            'video_size' => $upload['size'],
            'video_original_name' => $upload['original_name'],
        ]);

        return redirect()->route('videos.index')->with('success', "Vídeo “{$video->title}” cadastrado com sucesso.");
    }

    public function edit(Video $video): View
    {
        return view('videos.form', $this->formData($video));
    }

    public function update(VideoRequest $request, Video $video, ChunkedUpload $uploads): RedirectResponse
    {
        $data = $request->safe()->only(['title', 'description', 'genre', 'age_rating']);
        $oldFiles = [];

        if ($request->filled('video_token')) {
            $upload = $uploads->claim($request->validated('video_token'), $request->user()->id);
            $oldFiles[] = $video->video_path;

            $data += [
                'video_path' => $upload['path'],
                'video_mime' => $upload['mime'],
                'video_size' => $upload['size'],
                'video_original_name' => $upload['original_name'],
                'duration' => $request->validated('duration'),
            ];
        }

        if ($request->hasFile('cover')) {
            $oldFiles[] = $video->cover_path;
            $data['cover_path'] = $request->file('cover')->store('covers', 'local');
        }

        $video->update($data);
        Storage::disk('local')->delete($oldFiles);

        return redirect()->route('videos.index')->with('success', "Vídeo “{$video->title}” atualizado.");
    }

    public function destroy(Video $video): RedirectResponse
    {
        $video->delete();

        return redirect()->route('videos.index')->with('success', "Vídeo “{$video->title}” excluído.");
    }

    private function formData(Video $video): array
    {
        return [
            'video' => $video,
            'genres' => Genre::options(),
            'ratings' => AgeRating::cases(),
            'upload' => [
                'url' => route('uploads.chunk'),
                'chunkSize' => ChunkedUpload::chunkSize(),
                'maxBytes' => ChunkedUpload::maxBytes(),
                'maxLabel' => Bytes::human(ChunkedUpload::maxBytes()),
                'extensions' => config('linkvideo.uploads.video_extensions'),
            ],
        ];
    }
}
