{{-- Tela de exibição (mesma para todos os links). Sem opção de download. --}}
<x-layouts.public :title="$video->title" :footer="$footer ?? null">
    @if ($preview)
        <div class="mb-5 flex flex-col gap-3 rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm text-amber-100 sm:flex-row sm:items-center sm:justify-between">
            <p class="flex items-center gap-2">
                <x-icon name="eye" class="size-4 text-amber-300" />
                Pré-visualização do master: este acesso <strong>não consome</strong> o link do cliente.
            </p>
            <a href="{{ $backUrl }}" class="font-semibold text-amber-200 underline-offset-2 hover:underline">Voltar ao painel</a>
        </div>
    @endif

    {{-- O layout se ajusta ao formato do vídeo: horizontal ocupa a largura toda;
         vertical (gravado no celular) fica alto e, no computador, com as informações ao lado. --}}
    <div x-data="{ vertical: @js((bool) $video->isVertical()) }" :class="vertical && 'lg:grid lg:grid-cols-[auto_minmax(0,1fr)] lg:items-start lg:gap-10'">
        <div class="overflow-hidden rounded-2xl bg-black shadow-2xl shadow-black/60 ring-1 ring-ink-700" oncontextmenu="return false"
             :class="vertical ? 'mx-auto w-fit max-w-full lg:mx-0' : 'w-full'">
            <video class="block bg-black" controls playsinline preload="metadata"
                   controlslist="nodownload noremoteplayback" disableremoteplayback
                   oncontextmenu="return false" draggable="false"
                   :class="vertical ? 'h-[min(80svh,900px)] w-auto max-w-full' : 'aspect-video max-h-[80svh] w-full'"
                   @loadedmetadata="vertical = $el.videoHeight > $el.videoWidth"
                   poster="{{ $coverUrl }}" src="{{ $streamUrl }}">
                Seu navegador não suporta a reprodução deste vídeo.
            </video>
        </div>

        <div class="mt-6" :class="vertical && 'lg:mt-2'">
            <div class="flex flex-wrap items-center gap-3">
                <x-rating-badge :rating="$video->age_rating" />
                <h1 class="text-2xl font-bold tracking-tight text-white sm:text-3xl">{{ $video->title }}</h1>
            </div>
            <p class="mt-2 text-sm text-zinc-400">
                {{ $video->genre->label() }}
                @if ($video->formattedDuration()) <span class="text-ink-600">•</span> {{ $video->formattedDuration() }} @endif
                <span class="text-ink-600">•</span> {{ $video->age_rating->description() }}
            </p>

            @if ($video->description)
                <p class="mt-5 max-w-3xl whitespace-pre-line text-sm leading-relaxed text-zinc-300">{{ $video->description }}</p>
            @endif

            @if ($viewerName ?? null)
                <p class="mt-6 inline-flex items-center gap-2 rounded-full border border-ink-700 bg-ink-900 px-3 py-1.5 text-xs text-zinc-400">
                    <x-icon name="lock" class="size-3.5" /> Exibição exclusiva para <strong class="text-zinc-200">{{ $viewerName }}</strong>
                </p>
            @endif
        </div>
    </div>
</x-layouts.public>
