<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Link de exibição para cliente: abre sem login e fica preso ao navegador
 * de quem abriu primeiro (segredo em cookie; aqui só guardamos o hash).
 */
class ClientLink extends Model
{
    protected $fillable = ['video_id', 'user_id', 'token'];

    protected $hidden = ['device_hash'];

    protected function casts(): array
    {
        return [
            'claimed_at' => 'datetime',
            'last_viewed_at' => 'datetime',
            'revoked_at' => 'datetime',
            'views' => 'integer',
        ];
    }

    public static function generateFor(Video $video, User $user): self
    {
        return $video->clientLinks()->create([
            'user_id' => $user->id,
            'token' => Str::random(40),
        ]);
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function url(): string
    {
        return route('client.show', $this->token);
    }

    public function cookieName(): string
    {
        return 'lv_link_'.$this->id;
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isClaimed(): bool
    {
        return $this->device_hash !== null;
    }

    /**
     * Prende o link a este navegador, se ainda estiver livre. Retorna o segredo
     * a ser gravado no cookie, ou null se outra pessoa abriu antes.
     * O UPDATE condicional evita que duas pessoas abrindo ao mesmo tempo fiquem com o link.
     */
    public function claim(Request $request): ?string
    {
        $secret = Str::random(64);

        $updated = static::query()
            ->whereKey($this->id)
            ->whereNull('device_hash')
            ->whereNull('revoked_at')
            ->update([
                'device_hash' => hash('sha256', $secret),
                'claimed_at' => now(),
                'claimed_ip' => $request->ip(),
                'claimed_user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            ]);

        if ($updated === 0) {
            return null;
        }

        $this->refresh();

        return $secret;
    }

    /** O navegador desta requisição é o dono do link? */
    public function belongsToDevice(Request $request): bool
    {
        $secret = $request->cookie($this->cookieName());

        return $this->isClaimed()
            && is_string($secret)
            && hash_equals($this->device_hash, hash('sha256', $secret));
    }

    public function registerView(): void
    {
        $this->increment('views', 1, ['last_viewed_at' => now()]);
    }

    /** Libera o link para ser aberto de novo (ex.: cliente trocou de navegador). */
    public function release(): void
    {
        $this->forceFill([
            'device_hash' => null,
            'claimed_at' => null,
            'claimed_ip' => null,
            'claimed_user_agent' => null,
        ])->save();
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isRevoked() => 'Desativado',
            $this->isClaimed() => 'Em uso',
            default => 'Aguardando o cliente abrir',
        };
    }

    /** Descrição curta do aparelho de quem abriu, a partir do user agent. */
    public function deviceLabel(): ?string
    {
        $agent = (string) $this->claimed_user_agent;

        if ($agent === '') {
            return null;
        }

        $browser = match (true) {
            str_contains($agent, 'WhatsApp') => 'WhatsApp',
            str_contains($agent, 'Instagram') => 'Instagram',
            str_contains($agent, 'FBAN') || str_contains($agent, 'FBAV') => 'Facebook',
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS') => 'Chrome',
            str_contains($agent, 'Firefox/') || str_contains($agent, 'FxiOS') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Navegador',
        };

        $system = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $system ? "{$browser} · {$system}" : $browser;
    }
}
