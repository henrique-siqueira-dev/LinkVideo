<?php

namespace App\Http\Controllers;

use App\Models\ClientLink;
use Illuminate\Http\RedirectResponse;
use App\Support\ProtectedMedia;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tela pública de exibição dos links de cliente (sem login).
 *
 * O link fica preso ao navegador de quem tocar em "Assistir" primeiro: guardamos
 * um segredo em cookie e só o hash no banco. A página não consome o link ao ser
 * carregada, porque WhatsApp/Telegram/iMessage abrem o endereço para gerar a prévia.
 */
class ClientViewController extends Controller
{
    private const COOKIE_MINUTES = 60 * 24 * 365 * 5;

    public function show(Request $request, string $token): Response
    {
        $link = $this->findLink($token);

        if (! $link) {
            return $this->unavailable('invalid');
        }

        $preview = (bool) $request->user()?->isMaster();

        if ($preview || $link->belongsToDevice($request)) {
            if (! $preview) {
                $link->registerView();
            }

            return $this->noIndex(response()->view('client.watch', [
                'video' => $link->video,
                'preview' => $preview,
                'backUrl' => route('videos.clients.index', $link->video),
                'viewerName' => $link->client_name,
                'streamUrl' => ProtectedMedia::signedUrl('client.stream', ['token' => $link->token], $request),
                'coverUrl' => ProtectedMedia::signedUrl('client.cover', ['token' => $link->token], $request),
            ]));
        }

        if ($link->isClaimed()) {
            return $this->unavailable('used');
        }

        return $this->noIndex(response()->view('client.landing', [
            'link' => $link,
            'video' => $link->video,
            'coverUrl' => ProtectedMedia::signedUrl('client.cover', ['token' => $link->token], $request),
        ]));
    }

    /** "Assistir": prende o link a este navegador, se ninguém pegou antes. */
    public function claim(Request $request, string $token): RedirectResponse
    {
        $link = $this->findLink($token);
        abort_unless($link, 404);

        $response = redirect()->route('client.show', $token);

        if ($link->belongsToDevice($request) || $request->user()?->isMaster()) {
            return $response;
        }

        $secret = $link->claim($request);

        return $secret === null ? $response : $response->withCookie(cookie(
            name: $link->cookieName(),
            value: $secret,
            minutes: self::COOKIE_MINUTES,
            path: config('session.path'),
            domain: config('session.domain'),
            secure: config('session.secure'),
            httpOnly: true,
            sameSite: 'lax',
        ));
    }

    public function stream(Request $request, string $token): BinaryFileResponse
    {
        $link = $this->authorizeMedia($request, $token);
        $video = $link->video;

        return ProtectedMedia::file($video->video_path, [
            'Content-Type' => $video->video_mime,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store, no-transform',
        ]);
    }

    public function cover(Request $request, string $token): BinaryFileResponse
    {
        $link = $this->authorizeMedia($request, $token);

        return ProtectedMedia::file($link->video->cover_path, ['Cache-Control' => 'private, max-age=3600']);
    }

    private function findLink(string $token): ?ClientLink
    {
        $link = ClientLink::with('video')->where('token', $token)->first();

        return $link && ! $link->isRevoked() && $link->video ? $link : null;
    }

    /**
     * Vídeo e capa: liberados para o master logado, para o navegador dono do link
     * (cookie) ou por URL assinada presa ao IP de quem abriu a página — esta última
     * cobre players que não enviam cookies (ex.: navegador interno de apps no iPhone).
     * Abrir o endereço direto numa aba (Sec-Fetch-Dest: document) é sempre recusado.
     */
    private function authorizeMedia(Request $request, string $token): ClientLink
    {
        $link = $this->findLink($token);
        abort_unless($link, 404);

        ProtectedMedia::blockDirectOpen($request);

        $allowed = $request->user()?->isMaster()
            || $link->belongsToDevice($request)
            || ProtectedMedia::hasValidSignature($request);

        abort_unless($allowed, 403);

        return $link;
    }

    private function unavailable(string $reason): Response
    {
        return $this->noIndex(response()->view('client.unavailable', ['reason' => $reason], $reason === 'used' ? 403 : 404));
    }

    private function noIndex(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
