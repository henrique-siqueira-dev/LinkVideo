{{-- Primeira abertura do link: nada é consumido até a pessoa tocar em "Assistir". --}}
<x-layouts.client :title="$video->title">
    <x-slot:head>
        <meta property="og:title" content="{{ $video->title }}">
        <meta property="og:description" content="Toque para assistir. Link pessoal: funciona apenas para quem abrir primeiro.">
    </x-slot:head>

    <div class="mx-auto mt-4 grid max-w-4xl items-center gap-8 sm:mt-10 md:grid-cols-[minmax(0,280px)_1fr]">
        <div class="relative mx-auto aspect-[2/3] w-48 overflow-hidden rounded-2xl bg-ink-800 shadow-2xl shadow-black/60 ring-1 ring-ink-700 sm:w-60 md:w-full">
            <img src="{{ $coverUrl }}" alt="" class="size-full object-cover" oncontextmenu="return false" draggable="false">
            <x-rating-badge :rating="$video->age_rating" class="absolute left-3 top-3 shadow-lg" />
        </div>

        <div class="text-center md:text-left">
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-brand-400">
                {{ $link->firstName() ? 'Olá, '.$link->firstName().'! Este vídeo é para você' : 'Vídeo para você' }}
            </p>
            <h1 class="mt-2 text-3xl font-extrabold tracking-tight text-white sm:text-4xl">{{ $video->title }}</h1>
            <p class="mt-2 text-sm text-zinc-400">
                {{ $video->genre->label() }}
                @if ($video->formattedDuration()) <span class="text-ink-600">•</span> {{ $video->formattedDuration() }} @endif
                <span class="text-ink-600">•</span> {{ $video->age_rating->label() }}
            </p>
            @if ($link->price_cents)
                <p class="mt-4 inline-flex items-center gap-2 rounded-full border border-ink-700 bg-ink-900 px-3 py-1.5 text-sm text-zinc-300">
                    <x-icon name="money" class="size-4 text-brand-400" /> Valor: <strong class="text-white">{{ \App\Support\Money::format($link->price_cents) }}</strong>
                </p>
            @endif
            @if ($video->description)
                <p class="mt-4 line-clamp-4 whitespace-pre-line text-sm leading-relaxed text-zinc-300">{{ $video->description }}</p>
            @endif

            <form method="POST" action="{{ route('client.claim', $link->token) }}" class="mt-7" x-data="{ sending: false }" @submit="sending = true">
                @csrf
                <button type="submit" class="btn btn-primary w-full px-8 py-4 text-base sm:w-auto" :disabled="sending">
                    <x-icon name="play" class="size-5" />
                    <span x-text="sending ? 'Abrindo...' : 'Assistir'">Assistir</span>
                </button>
            </form>

            <p class="mt-4 flex items-start justify-center gap-2 text-xs leading-relaxed text-zinc-500 md:justify-start">
                <x-icon name="lock" class="mt-px size-4 text-zinc-500" />
                <span>Este link é pessoal: ao tocar em <strong class="text-zinc-300">Assistir</strong>, ele passa a funcionar só neste aparelho e navegador.</span>
            </p>
        </div>
    </div>
</x-layouts.client>
