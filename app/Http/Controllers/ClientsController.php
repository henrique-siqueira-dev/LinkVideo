<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\ClientLink;
use App\Models\Video;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Todos os clientes, de todos os vídeos. */
class ClientsController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q')),
            'video' => $request->query('video'),
            'status' => in_array($request->query('status'), ['waiting', 'in_use'], true) ? $request->query('status') : null,
        ];

        $clients = ClientLink::query()
            ->with(['video', 'creator'])
            ->whereHas('video')
            ->when($filters['video'], fn ($q, $video) => $q->where('video_id', $video))
            ->when($filters['status'] === 'waiting', fn ($q) => $q->whereNull('device_hash'))
            ->when($filters['status'] === 'in_use', fn ($q) => $q->whereNotNull('device_hash'))
            ->when($filters['q'] !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('client_name', 'like', '%'.$filters['q'].'%')
                ->orWhere('client_phone', 'like', '%'.$filters['q'].'%')
                ->orWhere('notes', 'like', '%'.$filters['q'].'%')))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $created = $request->session()->has('created_link')
            ? ClientLink::with('video')->find($request->session()->get('created_link'))
            : null;

        return view('clients.index', [
            'clients' => $clients,
            'filters' => $filters,
            'videos' => Video::orderBy('title')->get(['id', 'title', 'price_cents']),
            'created' => $created,
            'totals' => [
                'all' => ClientLink::count(),
                'in_use' => ClientLink::whereNotNull('device_hash')->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['video_id' => ['required', 'exists:videos,id']], [], ['video_id' => 'vídeo']);
        $video = Video::findOrFail($request->input('video_id'));

        $data = ClientLinkController::validateClient($request);
        $data['price_cents'] = Money::parse($data['price'] ?? null) ?? $video->price_cents;
        unset($data['price']);

        $link = ClientLink::generateFor($video, $request->user(), $data);
        ActivityLog::record('client.created', "Cadastrou o cliente {$link->client_name} e gerou o link do vídeo “{$video->title}”", $link);

        return redirect()->route('clients.index')
            ->with('created_link', $link->id)
            ->with('success', "Cliente {$link->client_name} cadastrado e link gerado.");
    }
}
