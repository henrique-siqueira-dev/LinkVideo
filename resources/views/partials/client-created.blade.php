{{-- Link recém-gerado, pronto para copiar ou enviar. Espera $created (ClientLink com video carregado). --}}
<div class="mt-6 rounded-2xl border border-emerald-500/30 bg-emerald-500/10 p-5" x-data="copyButton(@js($created->url()))">
    <div class="flex items-start gap-3">
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-emerald-500/20 text-emerald-300"><x-icon name="check" /></span>
        <div class="min-w-0 flex-1">
            <h2 class="font-semibold text-white">Link de {{ $created->client_name }} pronto</h2>
            <p class="text-sm text-emerald-100/80">
                “{{ $created->video->title }}” · valor <x-money :cents="$created->price_cents" class="font-semibold text-emerald-100" />.
                O link funciona só no primeiro aparelho que tocar em “Assistir”.
            </p>
        </div>
    </div>
    <div class="mt-4 flex flex-col gap-2 sm:flex-row">
        <input type="text" readonly value="{{ $created->url() }}" @focus="$el.select()" class="field-input font-mono text-xs" aria-label="Link do cliente">
        <button type="button" @click="copy()" class="btn btn-secondary shrink-0">
            <x-icon name="copy" class="size-4" /> <span x-text="copied ? 'Copiado!' : 'Copiar'">Copiar</span>
        </button>
        <a href="{{ $created->whatsappUrl() }}" target="_blank" rel="noopener" class="btn shrink-0 bg-[#1fa855] text-white hover:bg-[#25c062]">
            <x-icon name="send" class="size-4" /> {{ $created->phoneDigits() ? 'Enviar no WhatsApp do cliente' : 'Enviar pelo WhatsApp' }}
        </a>
    </div>
</div>
