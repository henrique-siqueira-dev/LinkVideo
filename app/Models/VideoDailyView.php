<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Aberturas do link fixo de um filme em um dia. */
class VideoDailyView extends Model
{
    public $timestamps = false;

    protected $fillable = ['video_id', 'day', 'views'];

    protected function casts(): array
    {
        return ['day' => 'date', 'views' => 'integer'];
    }

    /** Robôs que abrem o link só para montar a prévia (WhatsApp, Facebook, Telegram, buscadores...). */
    private const BOTS = '/whatsapp|facebookexternalhit|facebot|telegrambot|twitterbot|slackbot|discordbot|linkedinbot|skypeuripreview|googlebot|bingbot|applebot|bot\b|crawler|spider|preview/i';

    public static function isBot(Request $request): bool
    {
        $agent = (string) $request->userAgent();

        return $agent === '' || (bool) preg_match(self::BOTS, $agent);
    }

    /** Soma uma visualização de hoje para o vídeo (uma única consulta, segura com acessos simultâneos). */
    public static function record(Video $video): void
    {
        static::query()->upsert(
            [['video_id' => $video->id, 'day' => now()->toDateString(), 'views' => 1]],
            ['video_id', 'day'],
            ['views' => DB::raw('views + 1')],
        );
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }
}
