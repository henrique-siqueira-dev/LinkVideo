<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Entrega de vídeo e capa nas telas públicas (link do cliente e link fixo do filme):
 * - o endereço do arquivo é assinado e expira (12h);
 * - abrir o endereço direto numa aba (para baixar) é recusado;
 * - o arquivo sai "inline", nunca como download.
 *
 * O endereço não fica preso ao IP de quem abriu a página: no iPhone o vídeo é buscado
 * por outro programa (AppleCoreMedia), muitas vezes por outra rota (Retransmissão Privada
 * do iCloud, troca de Wi-Fi para 4G, IPv4 e IPv6 no mesmo aparelho). Com a trava, o IP do
 * pedido do vídeo saía diferente do IP da página e o filme não abria (403).
 */
class ProtectedMedia
{
    private const HOURS = 12;

    /** Destinos aceitos no cabeçalho Sec-Fetch-Dest (player, imagem, fetch). "document" = aba. */
    private const ALLOWED_DEST = ['video', 'audio', 'image', 'empty'];

    public static function signedUrl(string $route, array $parameters): string
    {
        $relative = URL::temporarySignedRoute(
            $route,
            // Validade fechada na hora cheia: o endereço não muda a cada abertura e a capa fica em cache.
            now()->addHours(self::HOURS)->startOfHour(),
            $parameters,
            absolute: false,
        );

        // A assinatura relativa ignora a subpasta; a URL entregue ao navegador precisa dela.
        return rtrim(url('/'), '/').$relative;
    }

    public static function hasValidSignature(Request $request): bool
    {
        return $request->hasValidRelativeSignature();
    }

    public static function blockDirectOpen(Request $request): void
    {
        $dest = $request->header('Sec-Fetch-Dest');
        abort_if($dest !== null && ! in_array($dest, self::ALLOWED_DEST, true), 403);
    }

    public static function file(?string $relativePath, array $headers = []): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        abort_unless($relativePath && $disk->exists($relativePath), 404);

        return response()->file($disk->path($relativePath), $headers + ['X-Robots-Tag' => 'noindex']);
    }
}
