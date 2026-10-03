<?php

namespace App\Http\Controllers;

use App\Models\ClientLink;
use App\Models\Video;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Gestão dos links de cliente pelo master. */
class ClientLinkController extends Controller
{
    public function index(Video $video): View
    {
        return view('videos.links', [
            'video' => $video,
            'links' => $video->clientLinks()->with('creator')->latest()->paginate(30),
        ]);
    }

    public function store(Request $request, Video $video): JsonResponse|RedirectResponse
    {
        $link = ClientLink::generateFor($video, $request->user());

        if ($request->expectsJson()) {
            return response()->json([
                'url' => $link->url(),
                'list_url' => route('videos.links.index', $video),
            ], 201);
        }

        return redirect()->route('videos.links.index', $video)
            ->with('success', 'Link gerado. Copie e envie para o cliente.');
    }

    public function release(ClientLink $link): RedirectResponse
    {
        $link->release();

        return back()->with('success', 'Link liberado: o próximo navegador que tocar em "Assistir" fica com ele.');
    }

    public function destroy(ClientLink $link): RedirectResponse
    {
        $link->forceFill(['revoked_at' => now()])->save();

        return back()->with('success', 'Link desativado. Ele não abre mais para ninguém.');
    }
}
