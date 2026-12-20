<?php

namespace App\Support\Noxem;

use Illuminate\Http\Client\Response;
use RuntimeException;
use Throwable;

class NoxemException extends RuntimeException
{
    public ?int $status = null;

    public bool $connectionFailed = false;

    public static function unreachable(Throwable $previous): self
    {
        $exception = new self('Não foi possível falar com a Noxem Cloud. Tente de novo em instantes.', previous: $previous);
        $exception->connectionFailed = true;

        return $exception;
    }

    public function isTemporary(): bool
    {
        return $this->connectionFailed || $this->status === 429 || $this->status >= 500;
    }

    public static function fromResponse(Response $response, string $method, string $path): self
    {
        $apiMessage = $response->json('error.message') ?? $response->json('message') ?? $response->json('error');
        $apiMessage = is_string($apiMessage) ? $apiMessage : null;

        $message = match (true) {
            $response->status() === 401 => 'A API Key da Noxem Cloud é inválida ou foi revogada.',
            $response->status() === 403 => 'A Noxem Cloud recusou o pedido (contrato de streaming inativo ou chave sem permissão).',
            $response->status() === 404 => 'Vídeo não encontrado na Noxem Cloud.',
            $response->status() === 413 => 'O vídeo excede o limite do contrato de streaming da Noxem Cloud.',
            $response->status() === 429 => 'Muitos pedidos para a Noxem Cloud. Aguarde um pouco e tente de novo.',
            $response->serverError() => 'A Noxem Cloud está com instabilidade. Tente de novo em instantes.',
            default => $apiMessage ? "Noxem Cloud: {$apiMessage}" : 'A Noxem Cloud recusou o pedido.',
        };

        $exception = new self($message);
        $exception->status = $response->status();

        report(new RuntimeException(sprintf(
            'Noxem %s %s respondeu %d: %s',
            strtoupper($method),
            $path,
            $response->status(),
            mb_substr((string) $response->body(), 0, 500),
        )));

        return $exception;
    }
}
