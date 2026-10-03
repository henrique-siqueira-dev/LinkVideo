@php
    // Reabre a janela de edição com o que foi digitado, se a validação falhou.
    $editErrors = $errors->getBag('edit');
    $editInit = $editErrors->any() && old('_link_id') ? [
        'id' => (int) old('_link_id'),
        'action' => route('clients.update', (int) old('_link_id')),
        'client_name' => old('client_name'),
        'client_phone' => old('client_phone'),
        'notes' => old('notes'),
        'price' => old('price'),
        'new_link' => (bool) old('new_link'),
    ] : null;
    $createOld = fn (string $field, $default = '') => $editErrors->any() ? $default : old($field, $default);
    $financeVisible = \App\Support\Finance::visible();
@endphp

<x-layouts.app :title="'Clientes · '.$video->title">
    <div x-data="{ editing: @js($editInit) }">
        <a href="{{ route('videos.index') }}" class="inline-flex items-center gap-1.5 text-sm text-zinc-400 transition hover:text-white">
            <x-icon name="arrow-left" class="size-4" /> Voltar para vídeos
        </a>

        {{-- Cabeçalho do vídeo --}}
        <div class="mt-4 flex items-center gap-4">
            <img src="{{ $video->coverUrl() }}" alt="" class="h-20 w-14 shrink-0 rounded-lg object-cover ring-1 ring-ink-700">
            <div class="min-w-0">
                <p class="text-xs font-semibold uppercase tracking-wide text-brand-400">Administrar clientes</p>
                <h1 class="truncate text-2xl font-bold tracking-tight text-white">{{ $video->title }}</h1>
                <p class="mt-0.5 text-sm text-zinc-400">
                    {{ $totals['all'] }} {{ $totals['all'] === 1 ? 'cliente' : 'clientes' }}
                    <span class="text-ink-600">•</span> {{ $totals['in_use'] }} em uso
                    <span class="text-ink-600">•</span> valor <x-money :cents="$video->price_cents" />
                    <span class="text-ink-600">•</span> vendido <x-money :cents="$totals['revenue']" />
                    <span class="text-ink-600">•</span> {{ $video->formattedDiskUsage() }} no servidor
                </p>
            </div>
        </div>

        @if ($created)
            @include('partials.client-created')
        @endif

        {{-- Cadastro --}}
        <form method="POST" action="{{ route('videos.clients.store', $video) }}" class="card mt-6 p-5 sm:p-6">
            @csrf
            <h2 class="text-base font-semibold text-white">Cadastrar cliente e gerar link</h2>
            <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,0.8fr)_minmax(0,1.3fr)_auto] xl:items-start">
                <div>
                    <label for="client_name" class="field-label">Nome do cliente</label>
                    <input id="client_name" name="client_name" value="{{ $createOld('client_name') }}" required maxlength="120" class="field-input" placeholder="Ex.: Ana Souza">
                    @error('client_name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="client_phone" class="field-label">WhatsApp <span class="font-normal text-zinc-500">(opcional)</span></label>
                    <input id="client_phone" name="client_phone" value="{{ $createOld('client_phone') }}" maxlength="25" inputmode="tel" class="field-input" placeholder="(11) 98765-4321">
                    @error('client_phone') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="price" class="field-label">Valor pago (R$)</label>
                    <input id="price" name="price" data-money inputmode="numeric" maxlength="15" class="field-input"
                           value="{{ $createOld('price', $financeVisible && $video->price_cents ? \App\Support\Money::plain($video->price_cents) : '') }}"
                           placeholder="{{ $financeVisible ? '0,00' : 'valor do vídeo' }}">
                    @error('price') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="notes" class="field-label">Observação <span class="font-normal text-zinc-500">(opcional)</span></label>
                    <input id="notes" name="notes" value="{{ $createOld('notes') }}" maxlength="500" class="field-input" placeholder="Ex.: pago via Pix em 03/10">
                    @error('notes') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="xl:pt-[26px]">
                    <button type="submit" class="btn btn-primary w-full whitespace-nowrap py-2.5">
                        <x-icon name="link" class="size-4" /> Cadastrar e gerar link
                    </button>
                </div>
            </div>
            <p class="mt-3 text-xs text-zinc-500">Deixe o valor em branco para usar o valor do vídeo.</p>
        </form>

        {{-- Lista --}}
        <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="text-lg font-semibold text-white">Clientes deste vídeo</h2>
            @if ($totals['all'] > 0)
                <form method="GET" class="flex gap-2">
                    <div class="relative">
                        <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-zinc-500" />
                        <input type="search" name="q" value="{{ $search }}" placeholder="Buscar cliente..." class="field-input w-full py-2 pl-9 sm:w-64">
                    </div>
                    @if ($search !== '')
                        <a href="{{ route('videos.clients.index', $video) }}" class="btn btn-ghost">Limpar</a>
                    @endif
                </form>
            @endif
        </div>

        <div class="card mt-4 overflow-hidden">
            @if ($clients->isEmpty())
                <div class="px-6 py-14 text-center text-sm text-zinc-400">
                    {{ $search !== '' ? 'Nenhum cliente encontrado.' : 'Nenhum cliente cadastrado neste vídeo ainda.' }}
                </div>
            @else
                @include('partials.client-table', ['showVideo' => false])
            @endif
        </div>

        {{ $clients->links('partials.pagination') }}

        @include('partials.client-edit-modal')
    </div>
</x-layouts.app>
