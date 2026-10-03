@php
    $monthName = \App\Support\Stats::monthName(now());
    $prevName = \App\Support\Stats::monthName(now()->subMonth());
@endphp

<x-layouts.app title="Financeiro">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-white sm:text-3xl">Financeiro</h1>
            <p class="mt-1 text-sm text-zinc-400">Faturamento = soma dos valores pagos pelos clientes.</p>
        </div>
        @unless ($visible)
            <button type="button" @click="$store.finance.open = true" class="btn btn-primary self-start sm:self-auto">
                <x-icon name="eye" class="size-4" /> Mostrar valores
            </button>
        @endunless
    </div>

    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-5">
        <x-stat-tile label="Faturamento total" icon="money" class="col-span-2 lg:col-span-1">
            <x-money :cents="$overview['revenue_total']" />
            <x-slot:sub>{{ $overview['sales_count'] }} {{ $overview['sales_count'] === 1 ? 'venda' : 'vendas' }}</x-slot:sub>
        </x-stat-tile>
        <x-stat-tile label="Em {{ $monthName }}" icon="chart">
            <x-money :cents="$overview['revenue_month']" />
            <x-slot:sub>
                @if ($visible && $overview['revenue_prev_month'] > 0)
                    @php $delta = round(($overview['revenue_month'] - $overview['revenue_prev_month']) / $overview['revenue_prev_month'] * 100); @endphp
                    <span class="{{ $delta >= 0 ? 'text-[#0ca30c]' : 'text-[#e66767]' }}">{{ $delta >= 0 ? '▲' : '▼' }} {{ abs($delta) }}%</span> vs {{ $prevName }}
                @else
                    mês atual
                @endif
            </x-slot:sub>
        </x-stat-tile>
        <x-stat-tile label="Em {{ $prevName }}" icon="clock">
            <x-money :cents="$overview['revenue_prev_month']" />
            <x-slot:sub>mês anterior</x-slot:sub>
        </x-stat-tile>
        <x-stat-tile label="Ticket médio" icon="card">
            <x-money :cents="$overview['ticket']" />
            <x-slot:sub>por venda</x-slot:sub>
        </x-stat-tile>
        <x-stat-tile label="Links gerados" icon="link">
            {{ number_format($overview['links_total'], 0, ',', '.') }}
            <x-slot:sub>{{ $overview['links_month'] }} em {{ $monthName }}</x-slot:sub>
        </x-stat-tile>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <x-chart-card title="Faturamento por mês" subtitle="Últimos 12 meses" series-label="Faturado"
                      :labels="$monthly['labels']" :values="$monthly['revenue']" :money="true" />
        <x-chart-card title="Vendas por mês" subtitle="Últimos 12 meses · clientes com valor" series-label="Vendas"
                      :labels="$monthly['labels']" :values="$monthly['sales']" />
    </div>

    {{-- Por vídeo --}}
    <h2 class="mt-10 text-lg font-semibold text-white">Por vídeo</h2>
    <div class="card mt-3 overflow-hidden">
        @if ($byVideo->isEmpty())
            <div class="px-6 py-10 text-center text-sm text-zinc-400">Nenhum vídeo cadastrado.</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead class="border-b border-ink-700 bg-ink-850 text-xs uppercase tracking-wide text-zinc-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Vídeo</th>
                            <th class="px-4 py-3 font-semibold">Valor do vídeo</th>
                            <th class="px-4 py-3 text-right font-semibold">Clientes</th>
                            <th class="px-4 py-3 text-right font-semibold">Faturado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-700/70">
                        @foreach ($byVideo as $video)
                            <tr class="transition hover:bg-ink-850/60">
                                <td class="px-4 py-3">
                                    <a href="{{ route('videos.clients.index', $video) }}" class="font-medium text-white hover:underline">{{ $video->title }}</a>
                                </td>
                                <td class="px-4 py-3 text-zinc-300"><x-money :cents="$video->price_cents" /></td>
                                <td class="px-4 py-3 text-right tabular-nums text-zinc-300">{{ $video->client_links_count }}</td>
                                <td class="px-4 py-3 text-right font-semibold text-white"><x-money :cents="(int) $video->revenue_cents" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Vendas --}}
    <h2 class="mt-10 text-lg font-semibold text-white">Vendas</h2>
    <div class="card mt-3 overflow-hidden">
        @if ($sales->isEmpty())
            <div class="px-6 py-10 text-center text-sm text-zinc-400">Nenhuma venda com valor registrada ainda.</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead class="border-b border-ink-700 bg-ink-850 text-xs uppercase tracking-wide text-zinc-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Data</th>
                            <th class="px-4 py-3 font-semibold">Cliente</th>
                            <th class="px-4 py-3 font-semibold">Vídeo</th>
                            <th class="px-4 py-3 font-semibold">Situação</th>
                            <th class="px-4 py-3 text-right font-semibold">Valor</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-700/70">
                        @foreach ($sales as $sale)
                            <tr class="transition hover:bg-ink-850/60">
                                <td class="whitespace-nowrap px-4 py-3 text-zinc-300">{{ $sale->created_at->format('d/m/Y H:i') }}</td>
                                <td class="px-4 py-3 font-medium text-white">{{ $sale->client_name ?? '—' }}</td>
                                <td class="px-4 py-3 text-zinc-300">{{ $sale->video->title }}</td>
                                <td class="px-4 py-3 text-zinc-400">{{ $sale->statusLabel() }}</td>
                                <td class="px-4 py-3 text-right font-semibold text-white"><x-money :cents="$sale->price_cents" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{ $sales->links('partials.pagination') }}
</x-layouts.app>
