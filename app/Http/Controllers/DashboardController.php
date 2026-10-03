<?php

namespace App\Http\Controllers;

use App\Enums\AgeRating;
use App\Enums\Genre;
use App\Models\Video;
use App\Support\Bytes;
use App\Support\Finance;
use App\Support\Stats;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->only(['q', 'genre', 'rating']);
        $isMaster = (bool) $request->user()->isMaster();

        $videos = Video::query()
            ->filter($filters)
            ->latest()
            ->paginate(24)
            ->withQueryString();

        $daily = $isMaster ? Stats::daily(30) : null;
        if ($daily && ! Finance::visible()) {
            // Valores ocultos: o faturamento nem é enviado ao navegador.
            $daily['revenue'] = null;
        }

        return view('dashboard', [
            'videos' => $videos,
            'filters' => $filters,
            'genres' => Genre::options(),
            'ratings' => AgeRating::options(),
            'isMaster' => $isMaster,
            'overview' => $isMaster ? Stats::overview() : null,
            'daily' => $daily,
            'topVideos' => $isMaster ? Stats::byVideo(5)->filter(fn ($v) => $v->client_links_count > 0)->values() : collect(),
            'storage' => Bytes::human(Video::totalDiskUsage()),
        ]);
    }
}
