<?php

namespace App\Support;

/**
 * Resultado da conferência de um vídeo (VideoInspector).
 * error: o arquivo não serve (precisa enviar outro). warnings: toca, mas não em todo lugar.
 */
final class VideoReport
{
    /** @param  list<string>  $warnings */
    public function __construct(
        public readonly ?string $error = null,
        public readonly array $warnings = [],
        // A solução é converter o vídeo para MP4 (H.264): a tela mostra como fazer.
        public readonly bool $convert = false,
        public readonly ?string $container = null,
        public readonly ?string $videoCodec = null,
        public readonly ?string $audioCodec = null,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly ?int $duration = null,
        // Índice (moov) antes das imagens: o player começa sem baixar o fim do arquivo.
        public readonly ?bool $faststart = null,
    ) {}

    public static function failure(string $error, bool $convert = false): self
    {
        return new self(error: $error, convert: $convert);
    }

    public function ok(): bool
    {
        return $this->error === null;
    }

    /** Content-Type de entrega: MOV com H.264 toca melhor anunciado como mp4. */
    public function mime(): string
    {
        return $this->container === 'webm' ? 'video/webm' : 'video/mp4';
    }

    /** Dados que a tela de envio recebe (e que completam duração e tamanho se o navegador não leu). */
    public function info(): array
    {
        return [
            'video_codec' => $this->videoCodec,
            'audio_codec' => $this->audioCodec,
            'width' => $this->width,
            'height' => $this->height,
            'duration' => $this->duration,
        ];
    }
}
