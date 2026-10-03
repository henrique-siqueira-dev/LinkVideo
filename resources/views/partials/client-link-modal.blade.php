{{-- Janela exibida após "Gerar link do cliente". Precisa estar dentro de x-data="clientLinkModal". --}}
<div x-cloak x-show="open" x-transition.opacity @keydown.escape.window="open && close()"
     class="fixed inset-0 z-50 flex items-end justify-center p-0 sm:items-center sm:p-6" role="dialog" aria-modal="true">
    <div class="absolute inset-0 bg-black/75 backdrop-blur-sm" @click="close()"></div>

    <div class="relative w-full max-w-lg rounded-t-2xl border border-ink-700 bg-ink-900 p-5 shadow-2xl shadow-black sm:rounded-2xl sm:p-6"
         x-show="open" x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-y-4 opacity-0" x-transition:enter-end="translate-y-0 opacity-100">
        <div class="flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-emerald-500/15 text-emerald-400">
                <x-icon name="link" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 class="text-lg font-bold text-white">Link do cliente gerado</h2>
                <p class="truncate text-sm text-zinc-400" x-text="title"></p>
            </div>
            <button type="button" @click="close()" class="grid size-9 place-items-center rounded-lg text-zinc-400 transition hover:bg-ink-800 hover:text-white" aria-label="Fechar">
                <x-icon name="x" class="size-5" />
            </button>
        </div>

        <div class="mt-5 flex gap-2">
            <input type="text" readonly :value="url" @focus="$el.select()" class="field-input font-mono text-xs" aria-label="Link do cliente">
            <button type="button" @click="copy()" class="btn btn-primary shrink-0 px-3.5"
                    :class="copied && 'bg-emerald-600 hover:bg-emerald-600'">
                <x-icon name="copy" class="size-4" />
                <span x-text="copied ? 'Copiado!' : 'Copiar'">Copiar</span>
            </button>
        </div>

        <a :href="whatsappUrl" target="_blank" rel="noopener" class="btn mt-3 w-full bg-[#1fa855] text-white hover:bg-[#25c062]">
            <x-icon name="send" class="size-4" /> Enviar pelo WhatsApp
        </a>

        <div class="mt-4 flex gap-2.5 rounded-xl border border-amber-400/25 bg-amber-400/10 p-3.5 text-xs leading-relaxed text-amber-100">
            <x-icon name="lock" class="size-4 shrink-0 text-amber-300" />
            <p>
                Este link funciona só para <strong>a primeira pessoa que tocar em “Assistir”</strong>. Envie direto para o cliente.
                Para conferir, abra aqui mesmo, logado no painel: assim ele <strong>não é consumido</strong>.
            </p>
        </div>

        <div class="mt-5 flex items-center justify-between gap-3">
            <a :href="listUrl" class="text-sm font-medium text-zinc-400 transition hover:text-white">Ver links deste vídeo</a>
            <button type="button" @click="close()" class="btn btn-secondary">Fechar</button>
        </div>
    </div>
</div>
