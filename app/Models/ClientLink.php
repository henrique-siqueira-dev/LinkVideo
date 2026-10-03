<?php

namespace App\Models;

use App\Support\Money;
use App\Support\UserAgent;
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
    protected $fillable = ['video_id', 'user_id', 'token', 'client_name', 'client_phone', 'notes', 'price_cents'];

    protected $hidden = ['device_hash'];

    protected function casts(): array
    {
        return [
            'claimed_at' => 'datetime',
            'last_viewed_at' => 'datetime',
            'revoked_at' => 'datetime',
            'views' => 'integer',
            'price_cents' => 'integer',
        ];
    }

    /** Cadastra o cliente do vídeo e gera o link dele. */
    public static function generateFor(Video $video, User $user, array $client = []): self
    {
        return $video->clientLinks()->create([
            ...$client,
            'user_id' => $user->id,
            'token' => Str::random(40),
        ]);
    }

    /** Troca o link do cliente: o endereço antigo para de funcionar e o aparelho é liberado. */
    public function regenerate(): void
    {
        $this->token = Str::random(40);
        $this->release();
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

    public function firstName(): ?string
    {
        return $this->client_name ? Str::before(trim($this->client_name), ' ') : null;
    }

    /** Só os dígitos do WhatsApp, com DDI 55 quando o número for brasileiro sem DDI. */
    public function phoneDigits(): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $this->client_phone);

        if ($digits === '') {
            return null;
        }

        return in_array(strlen($digits), [10, 11], true) ? '55'.$digits : $digits;
    }

    public function formattedPhone(): ?string
    {
        $digits = $this->phoneDigits();

        if ($digits && preg_match('/^55(\d{2})(\d{4,5})(\d{4})$/', $digits, $m)) {
            return "({$m[1]}) {$m[2]}-{$m[3]}";
        }

        return $this->client_phone;
    }

    /** Mensagem que vai com o link (modelo editável em Configurações). */
    public function whatsappMessage(): string
    {
        $template = (string) Setting::get('whatsapp_template');

        // Sem valor cadastrado, a linha com {valor} sai da mensagem.
        if (! $this->price_cents) {
            $template = preg_replace('/^.*\{valor\}.*(\R|$)/mu', '', $template);
        }

        return trim(strtr($template, [
            '{nome}' => $this->firstName() ?? 'cliente',
            '{video}' => $this->video->title,
            '{link}' => $this->url(),
            '{valor}' => $this->price_cents ? Money::format($this->price_cents) : '',
        ]));
    }

    /** Link do WhatsApp com a mensagem pronta (direto para o número do cliente, se houver). */
    public function whatsappUrl(): string
    {
        return 'https://wa.me/'.($this->phoneDigits() ?? '').'?text='.rawurlencode($this->whatsappMessage());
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
            default => 'Aguardando abrir',
        };
    }

    /** Descrição curta do aparelho de quem abriu, a partir do user agent. */
    public function deviceLabel(): ?string
    {
        return UserAgent::label($this->claimed_user_agent);
    }
}
