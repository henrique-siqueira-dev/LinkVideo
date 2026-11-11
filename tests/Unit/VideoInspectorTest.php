<?php

namespace Tests\Unit;

use App\Support\VideoInspector;
use App\Support\VideoReport;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeVideo;

class VideoInspectorTest extends TestCase
{
    private function inspect(string $content): VideoReport
    {
        $file = tempnam(sys_get_temp_dir(), 'video');
        file_put_contents($file, $content);

        try {
            return VideoInspector::inspect($file);
        } finally {
            unlink($file);
        }
    }

    public function test_complete_h264_mp4_is_fine(): void
    {
        $report = $this->inspect(FakeVideo::mp4(5000));

        $this->assertTrue($report->ok());
        $this->assertSame([], $report->warnings);
        $this->assertSame('H.264', $report->videoCodec);
        $this->assertSame('AAC', $report->audioCodec);
        $this->assertSame([640, 360, 5400], [$report->width, $report->height, $report->duration]);
        $this->assertTrue($report->faststart);
        $this->assertSame('video/mp4', $report->mime());
    }

    public function test_index_at_the_end_and_portrait_video(): void
    {
        $report = $this->inspect(FakeVideo::mp4(5000, faststart: false, width: 1920, height: 1080, portrait: true));

        $this->assertTrue($report->ok());
        $this->assertFalse($report->faststart);
        $this->assertSame([1080, 1920], [$report->width, $report->height]);
    }

    public function test_truncated_file_is_rejected(): void
    {
        foreach ([true, false] as $faststart) {
            $report = $this->inspect(substr(FakeVideo::mp4(5000, faststart: $faststart), 0, 4200));

            $this->assertFalse($report->ok());
            $this->assertStringContainsString('incompleto', $report->error);
        }
    }

    public function test_file_without_index_or_with_garbage_is_rejected(): void
    {
        $noIndex = FakeVideo::box('ftyp', 'isom'.pack('N', 512).'isom').FakeVideo::box('mdat', str_repeat("\x11", 3000));
        $this->assertStringContainsString('não tem o índice', $this->inspect($noIndex)->error);

        // Um pedaço repetido no meio desloca tudo: a estrutura deixa de fechar.
        $video = FakeVideo::mp4(5000);
        $this->assertStringContainsString('corrompido', $this->inspect(substr($video, 0, 3000).substr($video, 2500))->error);

        $this->assertStringContainsString('não é um vídeo válido', $this->inspect('<?php echo "oi";')->error);
    }

    public function test_index_pointing_past_the_end_is_rejected(): void
    {
        $video = FakeVideo::mp4(5000);
        $at = strpos($video, 'stco') + 12; // primeiro deslocamento da faixa de imagem
        $broken = substr_replace($video, pack('N', 999_999), $at, 4);

        $this->assertStringContainsString('aponta para trechos', $this->inspect($broken)->error);
    }

    public function test_video_without_picture_or_frames_is_rejected(): void
    {
        $this->assertStringContainsString('vazia', $this->inspect(FakeVideo::mp4(4000, samples: 0))->error);
    }

    public function test_codecs_browsers_cannot_play_are_rejected_with_conversion_tip(): void
    {
        foreach (['apcn' => 'ProRes', 'mp4v' => 'MPEG-4', 'xdv7' => 'MPEG-2'] as $codec => $label) {
            $report = $this->inspect(FakeVideo::mp4(4000, codec: $codec));
            $this->assertStringContainsString($label, $report->error);
            $this->assertTrue($report->convert);
        }

        $report = $this->inspect(FakeVideo::mp4(4000, profile: 110)); // H.264 High 10
        $this->assertStringContainsString('10 bits', $report->error);

        // HEVC marcado como hev1 (ffmpeg sem -tag:v hvc1): não toca em nenhum aparelho Apple.
        $report = $this->inspect(FakeVideo::mp4(4000, codec: 'hev1', profile: 1));
        $this->assertStringContainsString('iPhone, iPad e Safari não tocam', $report->error);
        $this->assertTrue($report->convert);
    }

    public function test_hevc_and_dolby_audio_play_only_in_some_devices(): void
    {
        $report = $this->inspect(FakeVideo::mp4(4000, codec: 'hvc1', profile: 2, audio: 'ac-3'));

        $this->assertTrue($report->ok());
        $this->assertTrue($report->convert);
        $this->assertSame('HEVC (H.265) 10 bits', $report->videoCodec);
        $this->assertCount(2, $report->warnings);
        $this->assertStringContainsString('iPhone', $report->warnings[0]);
        $this->assertStringContainsString('mudo', $report->warnings[1]);
    }

    public function test_webm_checks(): void
    {
        $report = $this->inspect(FakeVideo::webm());
        $this->assertTrue($report->ok());
        $this->assertSame(['VP9', 'Opus', 'video/webm'], [$report->videoCodec, $report->audioCodec, $report->mime()]);

        $this->assertStringContainsString('incompleto', $this->inspect(FakeVideo::webm(declared: 50_000))->error);
        $this->assertStringContainsString('MKV', $this->inspect(FakeVideo::webm(docType: 'matroska'))->error);
        $this->assertStringContainsString('só som', $this->inspect(FakeVideo::webm(codec: 'nada'))->error);
        $this->assertStringContainsString('OGV', $this->inspect('OggS'.str_repeat("\0", 100))->error);
    }
}
