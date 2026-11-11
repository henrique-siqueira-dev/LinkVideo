<?php

namespace Tests\Support;

/**
 * Monta vídeos mínimos (só a estrutura que o VideoInspector lê) para testar o envio
 * e a conferência sem guardar vídeos reais no repositório.
 */
class FakeVideo
{
    /**
     * MP4 com faixa de imagem no codec pedido (e de som, se $audio), com exatamente $size bytes.
     * Duração 1h30 (5400 s). $profile: perfil do H.264 (100 = High) ou do HEVC (1 = Main, 2 = Main 10).
     */
    public static function mp4(
        int $size = 4000,
        string $codec = 'avc1',
        int $profile = 100,
        bool $faststart = true,
        int $width = 640,
        int $height = 360,
        bool $portrait = false,
        int $samples = 30,
        ?string $audio = 'mp4a',
    ): string {
        $ftyp = self::box('ftyp', 'isom'.pack('N', 512).'isomavc1mp41');
        $moovLength = strlen(self::moov(0, $codec, $profile, $width, $height, $portrait, $samples, $audio));
        $mdatPayload = $size - strlen($ftyp) - $moovLength - 8;

        if ($mdatPayload < 1) {
            throw new \InvalidArgumentException("Tamanho pequeno demais para o MP4 falso ({$size} bytes).");
        }

        $dataStart = strlen($ftyp) + ($faststart ? $moovLength : 0) + 8;
        $moov = self::moov($dataStart, $codec, $profile, $width, $height, $portrait, $samples, $audio);
        $mdat = self::box('mdat', str_repeat("\x11", $mdatPayload));

        return $faststart ? $ftyp.$moov.$mdat : $ftyp.$mdat.$moov;
    }

    /** WEBM mínimo: cabeçalho EBML e segmento com o codec pedido. $declared: tamanho que o segmento diz ter. */
    public static function webm(string $codec = 'V_VP9', string $docType = 'webm', ?int $declared = null): string
    {
        $docTypeElement = "\x42\x82".chr(0x80 | strlen($docType)).$docType;
        $header = "\x1A\x45\xDF\xA3".chr(0x80 | strlen($docTypeElement)).$docTypeElement;
        $body = str_repeat("\0", 64).$codec.str_repeat("\0", 64).'A_OPUS'.str_repeat("\0", 512);

        // Tamanho do segmento em 8 bytes: 0x01 + 7 bytes do valor.
        return $header."\x18\x53\x80\x67"."\x01".substr(pack('J', $declared ?? strlen($body)), 1).$body;
    }

    public static function box(string $type, string $payload): string
    {
        return pack('N', 8 + strlen($payload)).$type.$payload;
    }

    private static function moov(int $dataStart, string $codec, int $profile, int $width, int $height, bool $portrait, int $samples, ?string $audio): string
    {
        // mvhd v0: datas, timescale 1000, duração 5.400.000 (1h30) e 80 bytes de campos fixos.
        $mvhd = self::box('mvhd', "\0\0\0\0".pack('NNNN', 0, 0, 1000, 5_400_000).str_repeat("\0", 80));
        $tracks = self::track('vide', $codec, $dataStart, $width, $height, $portrait, $samples, $profile);

        if ($audio) {
            $tracks .= self::track('soun', $audio, $dataStart, 0, 0, false, $samples, 0);
        }

        return self::box('moov', $mvhd.$tracks);
    }

    private static function track(string $handler, string $format, int $offset, int $width, int $height, bool $portrait, int $samples, int $profile): string
    {
        // Matriz de exibição: normal ou girada 90° (vídeo gravado em pé).
        $matrix = $portrait
            ? pack('N9', 0, 0x10000, 0, 0xFFFF0000, 0, 0, 0, 0, 0x40000000)
            : pack('N9', 0x10000, 0, 0, 0, 0x10000, 0, 0, 0, 0x40000000);
        $tkhd = self::box('tkhd', "\0\0\0\x03".pack('NNNNN', 0, 0, 1, 0, 0).str_repeat("\0", 16).$matrix.pack('NN', $width << 16, $height << 16));
        $mdhd = self::box('mdhd', "\0\0\0\0".pack('NNNN', 0, 0, 1000, 5_400_000).pack('nn', 0x55C4, 0));
        $hdlr = self::box('hdlr', "\0\0\0\0".pack('N', 0).$handler.str_repeat("\0", 13));

        $entry = $handler === 'vide' ? self::videoEntry($format, $width, $height, $profile) : self::audioEntry($format);
        $stbl = self::box('stbl',
            self::box('stsd', "\0\0\0\0".pack('N', 1).$entry)
            .self::box('stsz', "\0\0\0\0".pack('NN', 100, $samples))
            .self::box('stco', "\0\0\0\0".pack('NN', 1, $offset)),
        );

        return self::box('trak', $tkhd.self::box('mdia', $mdhd.$hdlr.self::box('minf', $stbl)));
    }

    private static function videoEntry(string $format, int $width, int $height, int $profile): string
    {
        // 78 bytes fixos da entrada de vídeo (com os 8 do cabeçalho, as caixas do codec começam no byte 86).
        $fields = str_repeat("\0", 6).pack('n', 1).str_repeat("\0", 16).pack('nn', $width, $height)
            .pack('NNN', 0x480000, 0x480000, 0).pack('n', 1).str_repeat("\0", 32).pack('nn', 0x18, 0xFFFF);
        $config = match ($format) {
            'avc1', 'avc3' => self::box('avcC', "\x01".chr($profile)."\x00\x1F\xFF\xE0\x00"),
            'hvc1', 'hev1' => self::box('hvcC', "\x01".chr($profile & 0x1F).str_repeat("\0", 20)),
            default => '',
        };

        return self::box($format, $fields.$config);
    }

    private static function audioEntry(string $format): string
    {
        return self::box($format, str_repeat("\0", 6).pack('n', 1).str_repeat("\0", 8).pack('nn', 2, 16).str_repeat("\0", 4).pack('N', 44100 << 16));
    }
}
