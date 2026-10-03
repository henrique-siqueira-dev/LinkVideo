@php
    $financeVisible = \App\Support\Finance::visible();
    $monthName = \App\Support\Stats::monthName(now());
    $prevName = \App\Support\Stats::monthName(now()->subMonth());
@endphp

<x-layouts.app title="Início">
    <div class="flex flex-col gap-1">
        <h1 class="text-2xl font-bold tracking-tight text-white sm:text-3xl">Olá, {{ strtok(auth()->user()->name, ' ') }}</h1>
        <p class="text-sm text-zinc-400">{{ $isMaster ? 'Visão geral das vendas e dos links. A biblioteca de vídeos está logo abaixo.' : 'Escolha um vídeo e clique em assistir.' }}</p>
    </div>

    @if ($isMaster)
        {{-- Números principais --}}
        <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-5">
            <x-stat-tile label="Faturamento total" icon="money" class="col-span-2 lg:col-span-1">
                <x-money :cents="$overview['revenue_total']" />
                <x-slot:sub>{{ $overview['sales_count'] }} {{ $overview['sales_count'] === 1 ? 'venda' : 'vendas' }}</x-slot:sub>
            </x-stat-tile>
            <x-stat-tile label="Em {{ $monthName }}" icon="chart">
                <x-money :cents="$overview['revenue_month']" />
                <x-slot:sub>
                    @if ($financeVisible && $overview['revenue_prev_month'] > 0)
                        @php $delta = round(($overview['revenue_month'] - $overview['revenue_prev_month']) / $overview['revenue_prev_month'] * 100); @endphp
                        <span class="{{ $delta >= 0 ? 'text-[#0ca30c]' : 'text-[#e66767]' }}">{{ $delta >= 0 ? '▲' : '▼' }} {{ abs($delta) }}%</span> vs {{ $prevName }}
                    @else
                        mês atual
                    @endif
                </x-slot:sub>
            </x-stat-tile>
            <x-stat-tile label="Links gerados" icon="link">
                {{ number_format($overview['links_total'], 0, ',', '.') }}
                <x-slot:sub>{{ $overview['links_month'] }} em {{ $monthName }}</x-slot:sub>
            </x-stat-tile>
            <x-stat-tile label="Clientes assistindo" icon="eye">
                {{ number_format($overview['in_use'], 0, ',', '.') }}
                <x-slot:sub>{{ $overview['waiting'] }} aguardando abrir</x-slot:sub>
            </x-stat-tile>
            <x-stat-tile label="Ticket médio" icon="card">
                <x-money :cents="$overview['ticket']" />
                <x-slot:sub>por venda</x-slot:sub>
            </x-stat-tile>
        </div>

        {{-- Gráficos (uma série por gráfico; nunca dois eixos) --}}
        <div class="mt-4 grid gap-4 lg:grid-cols-2">
            <x-chart-card title="Links gerados por dia" subtitle="Últimos 30 dias" series-label="Links"
                          :labels="$daily['labels']" :values="$daily['links']" />
            <x-chart-card title="Faturamento por dia" subtitle="Últimos 30 dias · soma dos valores dos clientes" series-label="Faturado"
                          :labels="$daily['labels']" :values="$daily['revenue']" :money="true" />
        </div>

        <div class="mt-4 grid gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
            <x-chart-card title="Vídeos com mais clientes" subtitle="Top 5 · quantidade de clientes (links)" series-label="Clientes"
                          :labels="$topVideos->pluck('title')->all()" :values="$topVideos->pluck('client_links_count')->all()"
                          :horizontal="true" height="h-52" />

            {{-- Situação dos links: parte do todo com 2 categorias -> barra dividida + números (não pizza) --}}
            @php
                $linksTotal = max(1, $overview['in_use'] + $overview['waiting']);
                $inUsePct = round($overview['in_use'] / $linksTotal * 100);
            @endphp
            <section class="card viz-root flex flex-col p-5">
                <h3 class="font-semibold text-white">Situação dos links</h3>
                <p class="text-xs text-zinc-500">Quantos clientes já abriram o link</p>
                <div class="mt-5 flex h-3 w-full gap-[2px] overflow-hidden rounded-full" role="img"
                     aria-label="{{ $overview['in_use'] }} em uso e {{ $overview['waiting'] }} aguardando">
                    @if ($overview['in_use'] > 0)
                        <span class="h-full rounded-l-full bg-[var(--viz-series-1)]" style="width: {{ $inUsePct }}%" title="Em uso: {{ $overview['in_use'] }}"></span>
                    @endif
                    @if ($overview['waiting'] > 0)
                        <span class="h-full flex-1 rounded-r-full bg-[var(--viz-series-2)]" title="Aguardando abrir: {{ $overview['waiting'] }}"></span>
                    @endif
                    @if ($overview['in_use'] + $overview['waiting'] === 0)
                        <span class="h-full flex-1 rounded-full bg-ink-700"></span>
                    @endif
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <dt class="flex items-center gap-2 text-zinc-400"><span class="size-2.5 rounded-sm bg-[var(--viz-series-1)]"></span> Em uso</dt>
                        <dd class="mt-0.5 text-xl font-bold text-white">{{ $overview['in_use'] }}</dd>
                    </div>
                    <div>
                        <dt class="flex items-center gap-2 text-zinc-400"><span class="size-2.5 rounded-sm bg-[var(--viz-series-2)]"></span> Aguardando abrir</dt>
                        <dd class="mt-0.5 text-xl font-bold text-white">{{ $overview['waiting'] }}</dd>
                    </div>
                </dl>
                <div class="mt-auto flex items-center gap-2 border-t border-ink-700 pt-4 text-xs text-zinc-400">
                    <x-icon name="database" class="size-4 text-zinc-500" />
                    {{ $overview['videos'] }} {{ $overview['videos'] === 1 ? 'vídeo' : 'vídeos' }} · {{ $storage }} no servidor
                </div>
            </section>
        </div>

        <h2 class="mt-10 text-xl font-bold tracking-tight text-white">Biblioteca</h2>
    @endif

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
