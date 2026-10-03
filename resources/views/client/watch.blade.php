{{-- Tela de exibição (mesma para todos os links). Sem opção de download. --}}
<x-layouts.client :title="$video->title">
    @if ($preview)
        <div class="mb-5 flex flex-col gap-3 rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3 text-sm text-amber-100 sm:flex-row sm:items-center sm:justify-between">
            <p class="flex items-center gap-2">
                <x-icon name="eye" class="size-4 text-amber-300" />
                Pré-visualização do master: este acesso <strong>não consome</strong> o link do cliente.
            </p>
            <a href="{{ route('videos.links.index', $video) }}" class="font-semibold text-amber-200 underline-offset-2 hover:underline">Voltar aos links</a>
        </div>
    @endif

    <div class="overflow-hidden rounded-2xl bg-black shadow-2xl shadow-black/60 ring-1 ring-ink-700" oncontextmenu="return false">
        <video class="aspect-video w-full bg-black" controls playsinline preload="metadata"
               controlslist="nodownload noremoteplayback" disableremoteplayback
               oncontextmenu="return false" draggable="false"
               poster="{{ $coverUrl }}" src="{{ $streamUrl }}">
            Seu navegador não suporta a reprodução deste vídeo.
        </video>
    </div>

    <div class="mt-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-3">
                <x-rating-badge :rating="$video->age_rating" />
                <h1 class="text-2xl font-bold tracking-tight text-white sm:text-3xl">{{ $video->title }}</h1>
            </div>
            <p class="mt-2 text-sm text-zinc-400">
                {{ $video->genre->label() }}
                @if ($video->formattedDuration()) <span class="text-ink-600">•</span> {{ $video->formattedDuration() }} @endif
                <span class="text-ink-600">•</span> {{ $video->age_rating->description() }}
            </p>
        </div>
    </div>

    @if ($video->description)
        <p class="mt-5 max-w-3xl whitespace-pre-line text-sm leading-relaxed text-zinc-300">{{ $video->description }}</p>
    @endif
</x-layouts.client>
