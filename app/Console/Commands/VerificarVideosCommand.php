<?php

namespace App\Console\Commands;

use App\Models\Video;
use App\Support\Bytes;
use App\Support\VideoInspector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Confere vídeos já guardados com o mesmo VideoInspector do envio: arquivo cortado,
 * sem índice, codec que não toca no navegador ou no iPhone etc.
 *
 * Sem argumentos: todos os vídeos cadastrados neste banco.
 * Com caminhos: os arquivos indicados (ex.: vídeos baixados do servidor por FTP).
 */
class VerificarVideosCommand extends Command
{
    protected $signature = 'linkvideo:verificar-videos {arquivos?* : Arquivos de vídeo para conferir (sem nada, confere os cadastrados)}';

    protected $description = 'Confere se os vídeos estão inteiros e num formato que toca em todo lugar';

    public function handle(): int
    {
        $items = $this->argument('arquivos')
            ? collect($this->argument('arquivos'))->map(fn ($path) => [basename($path), $path])
            : Video::orderBy('id')->get()->map(fn (Video $video) => [
                "#{$video->id} {$video->title}",
                Storage::disk('local')->path($video->video_path),
            ]);

        if ($items->isEmpty()) {
            $this->info('Nenhum vídeo para conferir.');

            return self::SUCCESS;
        }

        $problems = 0;
        $rows = $items->map(function (array $item) use (&$problems) {
            [$name, $path] = $item;
            $report = VideoInspector::inspect($path);
            $notes = $report->ok() ? $report->warnings : [$report->error];
            $problems += $report->ok() ? 0 : 1;

            return [
                $name,
                is_file($path) ? Bytes::human(filesize($path)) : 'não encontrado',
                $report->videoCodec ?? '—',
                ! $report->ok() ? 'NÃO TOCA' : ($report->warnings ? 'pode não tocar' : 'ok'),
                implode("\n", $notes),
            ];
        });

        $this->table(['Vídeo', 'Tamanho', 'Imagem', 'Situação', 'Motivo'], $rows->all());
        $this->line($problems ? "<fg=red>{$problems} vídeo(s) com problema.</>" : '<fg=green>Nenhum vídeo com defeito.</>');

        return $problems ? self::FAILURE : self::SUCCESS;
    }
}
