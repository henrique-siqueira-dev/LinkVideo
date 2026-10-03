<x-layouts.app title="Biblioteca">
    <div class="flex flex-col gap-1">
        <h1 class="text-2xl font-bold tracking-tight text-white sm:text-3xl">Biblioteca</h1>
        <p class="text-sm text-zinc-400">Olá, {{ strtok(auth()->user()->name, ' ') }}. Escolha um vídeo e clique em assistir.</p>
    </div>

    {{-- Indicadores --}}
    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ([
            ['icon' => 'film', 'label' => 'Vídeos', 'value' => $stats['total']],
            ['icon' => 'database', 'label' => 'Armazenamento', 'value' => $stats['storage']],
            ['icon' => 'tag', 'label' => 'Tipos com vídeos', 'value' => $stats['genres']],
            ['icon' => 'clock', 'label' => 'Último envio', 'value' => $stats['last'] ? \Illuminate\Support\Carbon::parse($stats['last'])->format('d/m/Y') : '—'],
        ] as $stat)
            <div class="card flex items-center gap-3.5 p-3.5 sm:p-4">
                <span class="hidden size-10 shrink-0 place-items-center rounded-xl bg-brand-600/15 text-brand-400 sm:grid">
                    <x-icon :name="$stat['icon']" />
                </span>
                <div class="min-w-0">
                    <p class="truncate text-[11px] font-medium uppercase tracking-wide text-zinc-500 sm:text-xs">{{ $stat['label'] }}</p>
                    <p class="truncate text-lg font-bold text-white">{{ $stat['value'] }}</p>
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-8">
        @include('partials.filters')
    </div>

    @if ($videos->isEmpty())
        <div class="card mt-6 flex flex-col items-center px-6 py-16 text-center">
            <span class="grid size-14 place-items-center rounded-2xl bg-ink-800 text-zinc-400"><x-icon name="film" class="size-7" /></span>
            @if (array_filter($filters))
                <h2 class="mt-4 text-lg font-semibold text-white">Nenhum vídeo encontrado</h2>
                <p class="mt-1 text-sm text-zinc-400">Ajuste a busca ou limpe os filtros.</p>
            @else
                <h2 class="mt-4 text-lg font-semibold text-white">Sua biblioteca está vazia</h2>
                <p class="mt-1 text-sm text-zinc-400">Cadastre o primeiro vídeo para começar.</p>
                @if (auth()->user()->isMaster())
                    <a href="{{ route('videos.create') }}" class="btn btn-primary mt-6"><x-icon name="plus" class="size-4" /> Adicionar vídeo</a>
                @endif
            @endif
        </div>
    @else
        <div class="mt-6 grid grid-cols-2 gap-x-4 gap-y-7 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-5">
            @foreach ($videos as $video)
                <article class="group flex flex-col">
                    <button type="button" class="relative block aspect-[2/3] overflow-hidden rounded-xl bg-ink-800 ring-1 ring-ink-700/60 transition group-hover:ring-brand-500/60"
                            @click="$store.player.open(@js($video->toPlayerPayload()))" aria-label="Assistir {{ $video->title }}">
                        <img src="{{ $video->coverUrl() }}" alt="" loading="lazy" class="size-full object-cover transition duration-500 group-hover:scale-105">
                        <span class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/0 to-black/0"></span>
                        <x-rating-badge :rating="$video->age_rating" class="absolute left-2.5 top-2.5 shadow-lg" />
                        @if ($video->formattedDuration())
                            <span class="absolute bottom-2.5 right-2.5 rounded-md bg-black/70 px-1.5 py-0.5 text-[11px] font-semibold text-white backdrop-blur">{{ $video->formattedDuration() }}</span>
                        @endif
                        <span class="absolute inset-0 grid place-items-center opacity-0 transition group-hover:opacity-100">
                            <span class="grid size-14 place-items-center rounded-full bg-brand-600/90 text-white shadow-xl shadow-black/50 backdrop-blur">
                                <x-icon name="play" class="size-6 translate-x-0.5" />
                            </span>
                        </span>
                    </button>

                    <h3 class="mt-3 line-clamp-1 font-semibold text-white" title="{{ $video->title }}">{{ $video->title }}</h3>
                    <p class="mt-0.5 text-xs text-zinc-400">{{ $video->genre->label() }}</p>

                    <button type="button" class="btn btn-primary mt-3 w-full py-2"
                            @click="$store.player.open(@js($video->toPlayerPayload()))">
                        <x-icon name="play" class="size-4" /> Assistir
                    </button>
                </article>
            @endforeach
        </div>

        {{ $videos->links('partials.pagination') }}
    @endif
</x-layouts.app>
