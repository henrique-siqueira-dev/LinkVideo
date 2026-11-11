{{-- Problema com o vídeo enviado: mostra o motivo e pede outro arquivo, reenvio ou confirmação (resources/js/video-problem.js). --}}
<div x-data="{ get p() { return $store.videoProblem } }"
     x-cloak x-show="p.open" x-transition.opacity
     @keydown.escape.window="p.open && p.choose('skip')"
     class="fixed inset-0 z-[70] flex items-end justify-center sm:items-center sm:p-6"
     role="alertdialog" aria-modal="true" aria-labelledby="video-problem-title" aria-describedby="video-problem-message">
    <div class="absolute inset-0 bg-black/75 backdrop-blur-sm"></div>

    <div class="relative max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-t-2xl border border-ink-700 bg-ink-900 p-6 shadow-2xl shadow-black sm:rounded-2xl">
        <span class="grid size-12 place-items-center rounded-2xl"
              :class="p.tone === 'error' ? 'bg-brand-600/15 text-brand-400' : 'bg-amber-400/15 text-amber-300'">
            <x-icon name="alert" class="size-6" />
        </span>
        <h2 id="video-problem-title" class="mt-4 text-lg font-bold text-white" x-text="p.title"></h2>
        <p class="mt-1 truncate text-xs text-zinc-500" x-show="p.subject" x-text="p.subject"></p>

        <p id="video-problem-message" class="mt-3 text-sm leading-relaxed text-zinc-300" x-text="p.message"></p>
        <ul class="mt-3 space-y-2 text-sm leading-relaxed text-zinc-300" x-show="p.items.length">
            <template x-for="item in p.items" :key="item">
                <li class="flex gap-2.5">
                    <span class="mt-2 size-1.5 shrink-0 rounded-full bg-amber-300"></span>
                    <span x-text="item"></span>
                </li>
            </template>
        </ul>

        <div x-show="p.convert" class="mt-4 rounded-xl border border-ink-700 bg-ink-850 p-4 text-sm text-zinc-300">
            <p class="font-semibold text-white">Como deixar o vídeo em MP4 (H.264), que toca em todo lugar</p>
            <ul class="mt-2 list-disc space-y-1.5 pl-5 leading-relaxed">
                <li>No computador: abra o vídeo no <strong class="text-zinc-100">HandBrake</strong> (gratuito), escolha o ajuste <strong class="text-zinc-100">Fast 1080p30</strong> e clique em Iniciar.</li>
                <li>No Mac: abra no <strong class="text-zinc-100">QuickTime Player</strong>, vá em Arquivo › Exportar como › 1080p e escolha a opção de <strong class="text-zinc-100">maior compatibilidade (H.264)</strong>.</li>
                <li>No iPhone, para os próximos vídeos: Ajustes › Câmera › Formatos › <strong class="text-zinc-100">Mais Compatível</strong>.</li>
            </ul>
        </div>

        {{-- No celular os botões ficam presos no rodapé, sem precisar rolar o texto. --}}
        <div class="sticky -bottom-6 -mx-6 -mb-6 mt-6 flex flex-col-reverse gap-2 border-t border-ink-700 bg-ink-900 px-6 py-4 sm:static sm:m-0 sm:mt-6 sm:flex-row sm:flex-wrap sm:justify-end sm:border-0 sm:p-0">
            <template x-for="action in p.actions" :key="action.id">
                <div class="contents">
                    <template x-if="action.id === 'file'">
                        <label class="btn cursor-pointer" :class="action.primary ? 'btn-primary' : 'btn-secondary'">
                            <x-icon name="upload" class="size-4" /> <span x-text="action.label"></span>
                            <input type="file" class="sr-only" :accept="p.accept" @change="p.pick($event)">
                        </label>
                    </template>
                    <template x-if="action.id !== 'file'">
                        <button type="button" class="btn" :class="action.primary ? 'btn-primary' : 'btn-secondary'"
                                @click="p.choose(action.id)" x-text="action.label"></button>
                    </template>
                </div>
            </template>
        </div>
    </div>
</div>
