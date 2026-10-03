<?php

namespace App\Http\Controllers;

use App\Enums\AgeRating;
use App\Enums\Genre;
use App\Models\Video;
use App\Support\Bytes;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->only(['q', 'genre', 'rating']);

        $videos = Video::query()
            ->filter($filters)
            ->latest()
            ->paginate(24)
            ->withQueryString();

        $stats = [
            'total' => Video::count(),
            'storage' => Bytes::human((int) Video::sum('video_size')),
            'genres' => Video::distinct()->count('genre'),
            'last' => Video::latest()->value('created_at'),
        ];

        return view('dashboard', [
            'videos' => $videos,
            'stats' => $stats,
            'filters' => $filters,
            'genres' => Genre::options(),
            'ratings' => AgeRating::options(),
        ]);
    }
}
