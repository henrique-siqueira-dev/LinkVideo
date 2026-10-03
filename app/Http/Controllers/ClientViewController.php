<?php

namespace App\Http\Controllers;

use App\Models\ClientLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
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

    private const MEDIA_URL_HOURS = 12;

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
                'link' => $link,
                'video' => $link->video,
                'preview' => $preview,
                'streamUrl' => $this->mediaUrl('client.stream', $link, $request),
                'coverUrl' => $this->mediaUrl('client.cover', $link, $request),
            ]));
        }

        if ($link->isClaimed()) {
            return $this->unavailable('used');
        }

        return $this->noIndex(response()->view('client.landing', [
            'link' => $link,
            'video' => $link->video,
            'coverUrl' => $this->mediaUrl('client.cover', $link, $request),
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

        return $this->file($video->video_path, [
            'Content-Type' => $video->video_mime,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store, no-transform',
        ]);
    }

    public function cover(Request $request, string $token): BinaryFileResponse
    {
        $link = $this->authorizeMedia($request, $token);

        return $this->file($link->video->cover_path, ['Cache-Control' => 'private, max-age=3600']);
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

        $dest = $request->header('Sec-Fetch-Dest');
        abort_if($dest !== null && ! in_array($dest, ['video', 'audio', 'image', 'empty'], true), 403);

        $allowed = $request->user()?->isMaster()
            || $link->belongsToDevice($request)
            || ($request->hasValidRelativeSignature() && hash_equals($this->ipKey($request), (string) $request->query('k')));

        abort_unless($allowed, 403);

        return $link;
    }

    private function mediaUrl(string $route, ClientLink $link, Request $request): string
    {
        $relative = URL::temporarySignedRoute(
            $route,
            now()->addHours(self::MEDIA_URL_HOURS),
            ['token' => $link->token, 'k' => $this->ipKey($request)],
            absolute: false,
        );

        // A assinatura relativa ignora a subpasta; a URL entregue ao navegador precisa dela.
        return rtrim(url('/'), '/').$relative;
    }

    private function ipKey(Request $request): string
    {
        return substr(hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')), 0, 16);
    }

    private function file(string $relativePath, array $headers): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($relativePath), 404);

        return response()->file($disk->path($relativePath), $headers + ['X-Robots-Tag' => 'noindex']);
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
