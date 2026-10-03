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
    // Valor de cada vídeo para preencher o campo ao escolher o vídeo (só com os valores visíveis).
    $videoPrices = $financeVisible
        ? $videos->mapWithKeys(fn ($v) => [$v->id => $v->price_cents ? \App\Support\Money::plain($v->price_cents) : ''])->all()
        : [];
@endphp

<x-layouts.app title="Clientes">
    <div x-data="{ editing: @js($editInit) }">
        <div class="flex flex-col gap-1">
            <h1 class="text-2xl font-bold tracking-tight text-white sm:text-3xl">Clientes</h1>
            <p class="text-sm text-zinc-400">
                Todos os clientes de todos os vídeos · {{ $totals['all'] }} {{ $totals['all'] === 1 ? 'cliente' : 'clientes' }}, {{ $totals['in_use'] }} em uso.
            </p>
        </div>

        @if ($created)
            @include('partials.client-created')
        @endif

        {{-- Cadastro rápido: escolhe o vídeo e gera o link --}}
        <form method="POST" action="{{ route('clients.store') }}" class="card mt-6 p-5 sm:p-6"
              x-data="{ prices: @js((object) $videoPrices), price: @js($createOld('price')) }">
            @csrf
            <h2 class="text-base font-semibold text-white">Cadastrar cliente e gerar link</h2>
            @if ($videos->isEmpty())
                <p class="mt-3 text-sm text-zinc-400">Cadastre um vídeo primeiro em <a href="{{ route('videos.create') }}" class="text-brand-400 hover:underline">Novo vídeo</a>.</p>
            @else
                <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1.2fr)_minmax(0,1fr)_minmax(0,0.8fr)_auto] xl:items-start">
                    <div>
                        <label for="video_id" class="field-label">Vídeo</label>
                        <select id="video_id" name="video_id" required class="field-input" @change="if (prices[$event.target.value] !== undefined) price = prices[$event.target.value]">
                            <option value="" disabled @selected(! $createOld('video_id', $filters['video']))>Escolha o vídeo</option>
                            @foreach ($videos as $video)
                                <option value="{{ $video->id }}" @selected((string) $createOld('video_id', $filters['video']) === (string) $video->id)>{{ $video->title }}</option>
                            @endforeach
                        </select>
                        @error('video_id') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="client_name" class="field-label">Nome do cliente</label>
                        <input id="client_name" name="client_name" value="{{ $createOld('client_name') }}" required maxlength="120" class="field-input" placeholder="Ex.: Ana Souza">
                        @error('client_name') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="client_phone" class="field-label">WhatsApp</label>
                        <input id="client_phone" name="client_phone" value="{{ $createOld('client_phone') }}" maxlength="25" inputmode="tel" class="field-input" placeholder="(11) 98765-4321">
                        @error('client_phone') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="price" class="field-label">Valor (R$)</label>
                        <input id="price" name="price" x-model="price" data-money inputmode="numeric" maxlength="15" class="field-input"
                               placeholder="{{ $financeVisible ? '0,00' : 'valor do vídeo' }}">
                        @error('price') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="xl:pt-[26px]">
                        <button type="submit" class="btn btn-primary w-full whitespace-nowrap py-2.5">
                            <x-icon name="link" class="size-4" /> Gerar link
                        </button>
                    </div>
                </div>
                <div class="mt-4">
                    <label for="notes" class="field-label">Observação <span class="font-normal text-zinc-500">(opcional)</span></label>
                    <input id="notes" name="notes" value="{{ $createOld('notes') }}" maxlength="500" class="field-input" placeholder="Ex.: pago via Pix em 03/10">
                </div>
                <p class="mt-3 text-xs text-zinc-500">Deixe o valor em branco para usar o valor do vídeo.</p>
            @endif
        </form>

        {{-- Filtros --}}
        <form method="GET" class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center">
            <div class="relative flex-1">
                <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-zinc-500" />
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Buscar por nome, WhatsApp ou observação..." class="field-input pl-10">
            </div>
            <div class="grid grid-cols-2 gap-3 sm:flex">
                <select name="video" class="field-input sm:w-52" onchange="this.form.submit()">
                    <option value="">Todos os vídeos</option>
                    @foreach ($videos as $video)
                        <option value="{{ $video->id }}" @selected((string) $filters['video'] === (string) $video->id)>{{ $video->title }}</option>
                    @endforeach
                </select>
                <select name="status" class="field-input sm:w-48" onchange="this.form.submit()">
                    <option value="">Todas as situações</option>
                    <option value="waiting" @selected($filters['status'] === 'waiting')>Aguardando abrir</option>
                    <option value="in_use" @selected($filters['status'] === 'in_use')>Em uso</option>
                </select>
            </div>
            <button type="submit" class="btn btn-secondary">Filtrar</button>
            @if (array_filter($filters))
                <a href="{{ route('clients.index') }}" class="btn btn-ghost">Limpar</a>
            @endif
        </form>

        <div class="card mt-4 overflow-hidden">
            @if ($clients->isEmpty())
                <div class="px-6 py-14 text-center text-sm text-zinc-400">
                    {{ array_filter($filters) ? 'Nenhum cliente encontrado com esses filtros.' : 'Nenhum cliente cadastrado ainda.' }}
                </div>
            @else
                @include('partials.client-table', ['showVideo' => true])
            @endif
        </div>

        {{ $clients->links('partials.pagination') }}

        @include('partials.client-edit-modal')
    </div>
</x-layouts.app>
