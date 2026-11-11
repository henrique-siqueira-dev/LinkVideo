<?php

namespace App\Support;

/**
 * Confere o vídeo depois de montado no servidor, sem ffmpeg (a hospedagem não tem).
 * Lê só a estrutura do arquivo (as "caixas" do MP4/MOV e o cabeçalho do WEBM) para saber
 * se ele está inteiro, se tem imagem e em que formato (codec) a imagem foi gravada.
 *
 * Pega o que faz um vídeo subir mas não tocar: arquivo cortado (gravação, exportação,
 * download ou cópia interrompida), sem índice, sem imagem ou num codec que os navegadores
 * não tocam. Não lê as imagens em si: dano dentro delas não aparece aqui.
 */
class VideoInspector
{
    /** Índice (moov) maior que isso não é lido inteiro: só a estrutura de fora é conferida. */
    private const MAX_INDEX_BYTES = 64 * 1024 * 1024;

    /** Quanto do começo de um WEBM é lido para achar o codec. */
    private const WEBM_HEAD_BYTES = 4 * 1024 * 1024;

    private const CONVERT = ' Converta para MP4 (H.264) e envie de novo.';

    private const REDO = ' Gere ou copie o vídeo de novo e envie outra vez.';

    /** Caixas com que um MP4/MOV pode começar (QuickTime antigo pode não ter ftyp). */
    private const FIRST_BOXES = ['ftyp', 'styp', 'moov', 'mdat', 'free', 'skip', 'wide', 'pnot', 'uuid', 'junk'];

    private const H264 = ['avc1', 'avc3'];

    /** Perfis de H.264 que os navegadores e celulares não tocam (avcC: AVCProfileIndication). */
    private const H264_UNPLAYABLE_PROFILES = [
        110 => 'H.264 10 bits (High 10)',
        122 => 'H.264 4:2:2',
        244 => 'H.264 4:4:4',
        44 => 'H.264 4:4:4',
    ];

    /** Tocam em parte dos aparelhos. */
    private const LIMITED = [
        'hvc1' => 'HEVC (H.265)',
        'dvh1' => 'HEVC Dolby Vision',
        'av01' => 'AV1',
        'vp09' => 'VP9',
        'vp08' => 'VP8',
    ];

    /** Codecs de imagem que os navegadores não tocam. */
    private const UNPLAYABLE = [
        'apch' => 'Apple ProRes', 'apcn' => 'Apple ProRes', 'apcs' => 'Apple ProRes', 'apco' => 'Apple ProRes',
        'ap4h' => 'Apple ProRes', 'ap4x' => 'Apple ProRes', 'aprn' => 'Apple ProRes RAW', 'aprh' => 'Apple ProRes RAW',
        'mp4v' => 'MPEG-4 Parte 2 (DivX/Xvid)', 'xvid' => 'MPEG-4 Parte 2 (DivX/Xvid)', 'XVID' => 'MPEG-4 Parte 2 (DivX/Xvid)',
        'DIVX' => 'MPEG-4 Parte 2 (DivX/Xvid)', 'mp2v' => 'MPEG-2', 'm2v1' => 'MPEG-2',
        'jpeg' => 'Motion JPEG', 'mjpa' => 'Motion JPEG', 'mjpb' => 'Motion JPEG',
        'AVdn' => 'Avid DNxHD', 'AVdh' => 'Avid DNxHR',
        'dvc ' => 'DV', 'dvcp' => 'DV', 'dvpp' => 'DV', 'dv5n' => 'DV', 'dv5p' => 'DV',
        'dvh5' => 'DVCPRO HD', 'dvh6' => 'DVCPRO HD', 'dvhp' => 'DVCPRO HD', 'dvhq' => 'DVCPRO HD',
        'h263' => 'H.263', 's263' => 'H.263', 'cvid' => 'Cinepak', 'rle ' => 'QuickTime Animation', 'png ' => 'PNG',
    ];

    private const AUDIO = ['mp4a' => 'AAC', 'Opus' => 'Opus', 'fLaC' => 'FLAC', '.mp3' => 'MP3'];

    /** Áudio que alguns navegadores não tocam (o vídeo pode ficar mudo). */
    private const LIMITED_AUDIO = [
        'ac-3' => 'Dolby Digital (AC-3)', 'ec-3' => 'Dolby Digital Plus (E-AC-3)', 'ac-4' => 'Dolby AC-4',
        'lpcm' => 'PCM sem compressão', 'sowt' => 'PCM sem compressão', 'twos' => 'PCM sem compressão',
        'in24' => 'PCM sem compressão', 'in32' => 'PCM sem compressão', 'fl32' => 'PCM sem compressão',
        'fl64' => 'PCM sem compressão', 'raw ' => 'PCM sem compressão', 'alac' => 'Apple Lossless (ALAC)',
        'samr' => 'AMR', 'sawb' => 'AMR-WB', 'ima4' => 'IMA ADPCM', 'ulaw' => 'G.711', 'alaw' => 'G.711',
    ];

    /** @param  resource  $handle */
    private function __construct(private $handle, private readonly int $size) {}

    public static function inspect(string $path): VideoReport
    {
        $size = is_file($path) ? (int) filesize($path) : 0;
        $handle = $size > 0 ? fopen($path, 'rb') : false;

        if (! $handle) {
            return VideoReport::failure('O arquivo chegou vazio. Envie o vídeo de novo.');
        }

        try {
            return (new self($handle, $size))->run();
        } finally {
            fclose($handle);
        }
    }

    private function run(): VideoReport
    {
        $head = $this->read(0, 16);

        return match (true) {
            str_starts_with($head, "\x1A\x45\xDF\xA3") => $this->matroska(),
            str_starts_with($head, 'OggS') => VideoReport::failure('Vídeos OGV (Theora) não tocam no Chrome nem no iPhone.'.self::CONVERT, convert: true),
            in_array(substr($head, 4, 4), self::FIRST_BOXES, true) => $this->isoMedia(),
            default => VideoReport::failure('O arquivo não é um vídeo válido: o conteúdo dele não é de um MP4, MOV ou WEBM, mesmo com essa extensão.'),
        };
    }

    /** MP4, M4V e MOV: sequência de caixas [tamanho][tipo][conteúdo] que precisa fechar com o tamanho do arquivo. */
    private function isoMedia(): VideoReport
    {
        $boxes = [];
        $pos = 0;

        while ($pos < $this->size) {
            $header = $this->read($pos, 16);

            if (trim($header, "\0") === '') {
                break; // zeros no fim do arquivo (preenchimento de alguns gravadores)
            }
            if (strlen($header) < 8) {
                return $this->truncated(null);
            }

            $length = unpack('N', $header)[1];
            $type = substr($header, 4, 4);
            $headerSize = 8;

            if ($length === 1) {
                if (strlen($header) < 16) {
                    return $this->truncated(null);
                }
                $length = unpack('J', $header, 8)[1];
                $headerSize = 16;
            } elseif ($length === 0) {
                $length = $this->size - $pos; // a última caixa pode ir até o fim do arquivo
            }

            if (! self::isBoxType($type) || $length < $headerSize) {
                return $this->corrupt();
            }
            if ($pos + $length > $this->size) {
                return $this->truncated($pos + $length);
            }

            $boxes[] = ['type' => $type, 'start' => $pos, 'header' => $headerSize, 'size' => $length];
            $pos += $length;
        }

        $types = array_column($boxes, 'type');
        $moovAt = array_search('moov', $types, true);
        $mdatAt = array_search('mdat', $types, true);

        if ($moovAt === false) {
            return VideoReport::failure('O arquivo não tem o índice do vídeo (bloco “moov”), sem o qual nenhum player consegue tocar. Normalmente a gravação ou a exportação foi interrompida antes de terminar.'.self::REDO);
        }
        if ($mdatAt === false && ! in_array('moof', $types, true)) {
            return VideoReport::failure('O arquivo não tem as imagens do vídeo, só o índice.'.self::REDO);
        }

        $moov = $boxes[$moovAt];
        $faststart = $mdatAt === false || $moovAt < $mdatAt;
        $indexSize = $moov['size'] - $moov['header'];

        if ($indexSize > self::MAX_INDEX_BYTES) {
            return new VideoReport(container: 'mp4', faststart: $faststart);
        }

        return $this->movie($this->read($moov['start'] + $moov['header'], $indexSize), $faststart);
    }

    /** Lê o índice (moov): faixas de imagem e som, codec, tamanho da tela e duração. */
    private function movie(string $moov, bool $faststart): VideoReport
    {
        $children = self::children($moov, 0, strlen($moov));
        if ($children === null) {
            return $this->corruptIndex();
        }

        $mvhd = self::find($children, 'mvhd');
        $duration = $mvhd ? self::movieDuration($moov, $mvhd) : null;
        $fragmented = self::find($children, 'mvex') !== null;
        $video = $audio = null;

        foreach ($children as $box) {
            if ($box[0] !== 'trak') {
                continue;
            }
            $track = $this->track($moov, $box);
            if ($track === null) {
                return $this->corruptIndex();
            }
            if ($track['kind'] === 'vide') {
                $video ??= $track;
            } elseif ($track['kind'] === 'soun') {
                $audio ??= $track;
            }
        }

        if ($video === null) {
            return VideoReport::failure('O arquivo não tem imagem, só som.');
        }
        if (! $fragmented && ! $video['samples']) {
            return VideoReport::failure('A faixa de imagem do vídeo está vazia (nenhum quadro).'.self::REDO);
        }
        foreach ([$video, $audio] as $track) {
            if ($track && $track['maxOffset'] !== null && $track['maxOffset'] >= $this->size) {
                return VideoReport::failure('O arquivo está incompleto: o índice aponta para trechos do vídeo que não estão no arquivo. Isso acontece quando a gravação, a exportação, o download ou a cópia foi interrompida.'.self::REDO);
            }
        }

        $format = (string) $video['format'];
        $warnings = [];

        if ($format === 'hev1' || $format === 'dvhe') {
            // Mesmo codec do iPhone, mas com a marcação que os aparelhos Apple não aceitam (comum em conversores com ffmpeg).
            return VideoReport::failure('O vídeo está em HEVC com a marcação “'.$format.'”, que iPhone, iPad e Safari não tocam (eles só aceitam HEVC marcado como “hvc1”).'.self::CONVERT, convert: true);
        }
        if ($format === 'encv') {
            return VideoReport::failure('O vídeo está protegido contra cópia (DRM) e só toca no aplicativo de onde veio.');
        }
        if (in_array($format, self::H264, true)) {
            $codec = 'H.264';
            if ($label = self::H264_UNPLAYABLE_PROFILES[(int) $video['profile']] ?? null) {
                return VideoReport::failure("O vídeo está em {$label}, que os navegadores e celulares não tocam.".self::CONVERT, convert: true);
            }
        } elseif (isset(self::LIMITED[$format])) {
            $codec = self::LIMITED[$format];
            $hevc = in_array($format, ['hvc1', 'dvh1'], true);
            if ($hevc && $video['profile'] === 2) {
                $codec .= ' 10 bits';
            }
            $warnings[] = $hevc
                ? "O vídeo está em {$codec}, o formato padrão das câmeras do iPhone. Toca em aparelhos Apple, mas pode ficar com tela preta ou só com som em alguns computadores e celulares Android."
                : ($format === 'av01'
                    ? 'O vídeo está em AV1, que não toca em iPhones anteriores ao 15 Pro nem em alguns computadores.'
                    : "O vídeo está em {$codec}, que pode não tocar em iPhones e iPads.");
        } elseif ($label = self::unplayableLabel($format)) {
            return VideoReport::failure("O vídeo está em {$label}, um formato que os navegadores não tocam.".self::CONVERT, convert: true);
        } else {
            $codec = trim($format) !== '' ? trim($format) : null;
            $warnings[] = 'Não foi possível identificar o formato da imagem'.($codec ? " (“{$codec}”)" : '').'. O vídeo pode não tocar em alguns aparelhos.';
        }

        $audioCodec = null;
        if ($audio) {
            $audioFormat = (string) $audio['format'];
            if ($label = self::LIMITED_AUDIO[$audioFormat] ?? null) {
                $audioCodec = $label;
                $warnings[] = "O som está em {$label}, que alguns navegadores não tocam: o vídeo pode ficar mudo.";
            } else {
                $audioCodec = self::AUDIO[$audioFormat] ?? (trim($audioFormat) ?: null);
            }
        }

        return new VideoReport(
            warnings: $warnings,
            convert: $warnings !== [],
            container: 'mp4',
            videoCodec: $codec,
            audioCodec: $audioCodec,
            width: $video['width'],
            height: $video['height'],
            duration: $duration,
            faststart: $faststart,
        );
    }

    /** @return array{kind: string, format: ?string, profile: ?int, width: ?int, height: ?int, samples: ?int, maxOffset: ?int}|null */
    private function track(string $data, array $trak): ?array
    {
        $boxes = self::children($data, $trak[1], $trak[2]);
        $mdia = $boxes ? self::find($boxes, 'mdia') : null;
        $mdiaBoxes = $mdia ? self::children($data, $mdia[1], $mdia[2]) : null;
        if ($mdiaBoxes === null) {
            return null;
        }

        $hdlr = self::find($mdiaBoxes, 'hdlr');
        $kind = $hdlr && $hdlr[2] - $hdlr[1] >= 12 ? substr($data, $hdlr[1] + 8, 4) : '';
        $track = ['kind' => $kind, 'format' => null, 'profile' => null, 'width' => null, 'height' => null, 'samples' => null, 'maxOffset' => null];
        $media = in_array($kind, ['vide', 'soun'], true);

        $minf = self::find($mdiaBoxes, 'minf');
        $minfBoxes = $minf ? self::children($data, $minf[1], $minf[2]) : null;
        $stbl = $minfBoxes ? self::find($minfBoxes, 'stbl') : null;
        $stblBoxes = $stbl ? self::children($data, $stbl[1], $stbl[2]) : null;
        if ($stblBoxes === null) {
            return $media ? null : $track; // faixas de legenda, timecode etc. não importam
        }

        if ($stsd = self::find($stblBoxes, 'stsd')) {
            $entry = $stsd[1] + 8; // versão/flags + quantidade de entradas
            if ($entry + 8 <= $stsd[2]) {
                $entryEnd = min($stsd[2], $entry + max(8, unpack('N', $data, $entry)[1]));
                $track['format'] = substr($data, $entry + 4, 4);

                if ($kind === 'vide' && $entry + 36 <= $entryEnd) {
                    $track['width'] = unpack('n', $data, $entry + 32)[1] ?: null;
                    $track['height'] = unpack('n', $data, $entry + 34)[1] ?: null;
                    // Depois dos 86 bytes fixos da entrada de vídeo vêm as caixas de configuração do codec.
                    $config = self::children($data, $entry + 86, $entryEnd) ?? [];
                    if (($avcC = self::find($config, 'avcC')) && $avcC[2] - $avcC[1] >= 2) {
                        $track['profile'] = ord($data[$avcC[1] + 1]);
                    } elseif (($hvcC = self::find($config, 'hvcC')) && $hvcC[2] - $hvcC[1] >= 2) {
                        $track['profile'] = ord($data[$hvcC[1] + 1]) & 0x1F;
                    }
                }
            }
        }

        if ($kind === 'vide' && ($tkhd = self::find($boxes, 'tkhd'))) {
            [$width, $height] = self::displaySize($data, $tkhd);
            $track['width'] = $width ?? $track['width'];
            $track['height'] = $height ?? $track['height'];
        }

        $sizes = self::find($stblBoxes, 'stsz') ?? self::find($stblBoxes, 'stz2');
        if ($sizes && $sizes[2] - $sizes[1] >= 12) {
            $track['samples'] = unpack('N', $data, $sizes[1] + 8)[1];
        }

        foreach (['stco' => ['N', 4], 'co64' => ['J', 8]] as $type => [$format, $bytes]) {
            if (($offsets = self::find($stblBoxes, $type)) && $offsets[2] - $offsets[1] >= 8) {
                $count = min(unpack('N', $data, $offsets[1] + 4)[1], intdiv($offsets[2] - $offsets[1] - 8, $bytes));
                if ($count > 0) {
                    $track['maxOffset'] = max(unpack($format.$count, $data, $offsets[1] + 8));
                }
                break;
            }
        }

        return $track;
    }

    /** Largura e altura de exibição (tkhd), já trocadas se o vídeo foi gravado em pé (girado 90°). */
    private static function displaySize(string $data, array $tkhd): array
    {
        $matrix = $tkhd[1] + (ord($data[$tkhd[1]]) === 1 ? 52 : 40);
        $size = $matrix + 36;
        if ($size + 8 > $tkhd[2]) {
            return [null, null];
        }

        $width = unpack('N', $data, $size)[1] >> 16;
        $height = unpack('N', $data, $size + 4)[1] >> 16;
        if (unpack('N', $data, $matrix)[1] === 0 && unpack('N', $data, $matrix + 16)[1] === 0) {
            [$width, $height] = [$height, $width];
        }

        return [$width ?: null, $height ?: null];
    }

    private static function movieDuration(string $data, array $mvhd): ?int
    {
        $v1 = ord($data[$mvhd[1]]) === 1;
        if ($mvhd[2] - $mvhd[1] < ($v1 ? 32 : 20)) {
            return null;
        }

        $timescale = unpack('N', $data, $mvhd[1] + ($v1 ? 20 : 12))[1];
        $duration = $v1 ? unpack('J', $data, $mvhd[1] + 24)[1] : unpack('N', $data, $mvhd[1] + 16)[1];

        if (! $timescale || $duration <= 0 || $duration === 0xFFFFFFFF) {
            return null;
        }

        return (int) round($duration / $timescale);
    }

    /** WEBM (Matroska): cabeçalho EBML, tipo do documento e tamanho do segmento. */
    private function matroska(): VideoReport
    {
        $head = $this->read(0, self::WEBM_HEAD_BYTES);
        $header = self::vint($head, 4);
        if ($header === null) {
            return $this->corrupt();
        }

        $bodyStart = 4 + $header[1];
        $body = substr($head, $bodyStart, $header[0]);
        $docType = ($at = strpos($body, "\x42\x82")) !== false && ($len = self::vint($body, $at + 2))
            ? substr($body, $at + 2 + $len[1], $len[0])
            : '';

        if ($docType === 'matroska') {
            return VideoReport::failure('O arquivo é um MKV (Matroska), que os navegadores não tocam.'.self::CONVERT, convert: true);
        }
        if ($docType !== 'webm') {
            return VideoReport::failure('O arquivo não é um vídeo válido: o conteúdo dele não é de um MP4, MOV ou WEBM, mesmo com essa extensão.');
        }

        $segment = $bodyStart + $header[0];
        if (substr($head, $segment, 4) !== "\x18\x53\x80\x67") {
            return $this->corrupt();
        }
        $segmentSize = self::vint($head, $segment + 4);
        if ($segmentSize === null) {
            return $this->truncated(null);
        }
        if (! $segmentSize[2] && $segment + 4 + $segmentSize[1] + $segmentSize[0] > $this->size) {
            return $this->truncated($segment + 4 + $segmentSize[1] + $segmentSize[0]);
        }

        $codec = match (true) {
            str_contains($head, 'V_VP9') => 'VP9',
            str_contains($head, 'V_VP8') => 'VP8',
            str_contains($head, 'V_AV1') => 'AV1',
            default => null,
        };
        $audio = match (true) {
            str_contains($head, 'A_OPUS') => 'Opus',
            str_contains($head, 'A_VORBIS') => 'Vorbis',
            default => null,
        };

        if ($codec === null && $audio !== null) {
            return VideoReport::failure('O arquivo não tem imagem, só som.');
        }

        return new VideoReport(
            warnings: [$codec
                ? "O vídeo está em WEBM ({$codec}), que pode não tocar em iPhones e iPads."
                : 'Não foi possível identificar o formato da imagem deste WEBM. O vídeo pode não tocar em alguns aparelhos.'],
            convert: true,
            container: 'webm',
            videoCodec: $codec,
            audioCodec: $audio,
        );
    }

    private function truncated(?int $expectedEnd): VideoReport
    {
        $missing = $expectedEnd ? ' (faltam '.Bytes::human($expectedEnd - $this->size).')' : '';

        return VideoReport::failure("O arquivo está incompleto: ele termina antes do fim do vídeo{$missing}. Isso acontece quando a gravação, a exportação, o download ou a cópia do arquivo foi interrompida.".self::REDO);
    }

    private function corrupt(): VideoReport
    {
        return VideoReport::failure('O arquivo está corrompido: a estrutura dele não confere (há dados a mais, a menos ou fora do lugar).'.self::REDO);
    }

    private function corruptIndex(): VideoReport
    {
        return VideoReport::failure('O índice do vídeo (bloco “moov”) está corrompido.'.self::REDO);
    }

    private function read(int $offset, int $length): string
    {
        return (string) stream_get_contents($this->handle, $length, $offset);
    }

    /**
     * Caixas filhas dentro de [$start, $end). Null se alguma não couber (estrutura quebrada).
     *
     * @return list<array{0: string, 1: int, 2: int}>|null tipo, início e fim do conteúdo
     */
    private static function children(string $data, int $start, int $end): ?array
    {
        $boxes = [];
        $pos = $start;

        while ($pos + 8 <= $end) {
            $length = unpack('N', $data, $pos)[1];
            $type = substr($data, $pos + 4, 4);
            $header = 8;

            if ($length === 1) {
                if ($pos + 16 > $end) {
                    return null;
                }
                $length = unpack('J', $data, $pos + 8)[1];
                $header = 16;
            } elseif ($length === 0) {
                $length = $end - $pos;
            }

            if ($length < $header || $pos + $length > $end) {
                // Alguns arquivos QuickTime terminam listas com 4 bytes zerados.
                return trim(substr($data, $pos, $end - $pos), "\0") === '' ? $boxes : null;
            }

            $boxes[] = [$type, $pos + $header, $pos + $length];
            $pos += $length;
        }

        return $boxes;
    }

    private static function find(array $boxes, string $type): ?array
    {
        foreach ($boxes as $box) {
            if ($box[0] === $type) {
                return $box;
            }
        }

        return null;
    }

    private static function isBoxType(string $type): bool
    {
        return preg_match('/^[\x20-\x7E\xA9]{4}$/', $type) === 1 && trim($type) !== '';
    }

    private static function unplayableLabel(string $format): ?string
    {
        return self::UNPLAYABLE[$format] ?? match (true) {
            str_starts_with($format, 'xd'), str_starts_with($format, 'hdv'), str_starts_with($format, 'mx') => 'MPEG-2',
            default => null,
        };
    }

    /**
     * Número de tamanho variável do EBML (WEBM).
     *
     * @return array{0: int, 1: int, 2: bool}|null valor, bytes usados e se é "tamanho desconhecido"
     */
    private static function vint(string $data, int $pos): ?array
    {
        if ($pos >= strlen($data)) {
            return null;
        }

        $first = ord($data[$pos]);
        $length = 1;
        while ($length <= 8 && ! ($first & (0x80 >> ($length - 1)))) {
            $length++;
        }
        if ($length > 8 || $pos + $length > strlen($data)) {
            return null;
        }

        $mask = (0x80 >> ($length - 1)) - 1;
        $value = $first & $mask;
        $unknown = $value === $mask;
        for ($i = 1; $i < $length; $i++) {
            $byte = ord($data[$pos + $i]);
            $value = ($value << 8) | $byte;
            $unknown = $unknown && $byte === 0xFF;
        }

        return [$value, $length, $unknown];
    }
}
