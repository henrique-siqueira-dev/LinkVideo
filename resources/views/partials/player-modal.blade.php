{{-- Modal do player. Aberto por $store.player.open(payload) em qualquer botão "Assistir". --}}
<div x-data
     x-cloak
     x-show="$store.player.video"
     x-transition.opacity.duration.200ms
     @keydown.escape.window="$store.player.close()"
     class="fixed inset-0 z-50 flex items-center justify-center p-0 sm:p-6"
     role="dialog" aria-modal="true" :aria-label="$store.player.video?.title">

    <div class="absolute inset-0 bg-black/85 backdrop-blur-sm" @click="$store.player.close()"></div>

    <template x-if="$store.player.video">
        <div class="relative flex max-h-full w-full max-w-5xl flex-col overflow-hidden bg-ink-900 shadow-2xl shadow-black sm:rounded-2xl sm:border sm:border-ink-700"
             x-transition:enter="transition duration-200 ease-out"
             x-transition:enter-start="scale-95 opacity-0"
             x-transition:enter-end="scale-100 opacity-100">

            <button type="button" @click="$store.player.close()"
                    class="absolute right-3 top-3 z-10 grid size-10 place-items-center rounded-full bg-black/60 text-white backdrop-blur transition hover:bg-brand-600"
                    aria-label="Fechar player">
                <x-icon name="x" />
            </button>

            {{-- O <video> é recriado a cada abertura (x-if) e destruído ao fechar, interrompendo o download. --}}
            <div class="aspect-video w-full shrink-0 bg-black">
                <video class="size-full" controls autoplay playsinline preload="metadata"
                       controlslist="nodownload" oncontextmenu="return false"
                       :poster="$store.player.video.cover" :src="$store.player.video.src">
                    Seu navegador não suporta a reprodução deste vídeo.
                </video>
            </div>

            <div class="overflow-y-auto p-5 sm:p-6">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <span class="rating-badge" :class="$store.player.video.ratingClasses"
                          :title="$store.player.video.ratingLabel" x-text="$store.player.video.rating"></span>
                    <h2 class="text-xl font-bold text-white sm:text-2xl" x-text="$store.player.video.title"></h2>
                </div>
                <div class="mt-2 flex flex-wrap items-center gap-x-2 text-sm text-zinc-400">
                    <span x-text="$store.player.video.genre"></span>
                    <template x-if="$store.player.video.duration">
                        <span><span class="text-ink-600">•</span> <span x-text="$store.player.video.duration"></span></span>
                    </template>
                    <span class="text-ink-600">•</span>
                    <span x-text="$store.player.video.ratingLabel"></span>
                </div>
                <p class="mt-4 whitespace-pre-line text-sm leading-relaxed text-zinc-300"
                   x-show="$store.player.video.description" x-text="$store.player.video.description"></p>
            </div>
        </div>
    </template>
</div>
