{{-- Tabela de clientes. Espera $clients (paginado) e $showVideo (bool). Precisa estar dentro de x-data com "editing". --}}
@php $financeVisible = \App\Support\Finance::visible(); @endphp
<div class="overflow-x-auto">
    <table class="w-full {{ $showVideo ? 'min-w-[900px]' : 'min-w-[780px]' }} text-left text-sm">
        <thead class="border-b border-ink-700 bg-ink-850 text-xs uppercase tracking-wide text-zinc-500">
            <tr>
                <th class="px-4 py-3 font-semibold">Cliente</th>
                @if ($showVideo) <th class="px-4 py-3 font-semibold">Vídeo</th> @endif
                <th class="px-4 py-3 font-semibold">Valor</th>
                <th class="px-4 py-3 font-semibold">Situação · onde assiste</th>
                <th class="px-4 py-3 font-semibold">Exibições</th>
                <th class="px-4 py-3 font-semibold">Link</th>
                <th class="px-4 py-3 text-right font-semibold">Ações</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-ink-700/70">
            @foreach ($clients as $client)
                <tr class="align-top transition hover:bg-ink-850/60">
                    <td class="px-4 py-3">
                        <p class="whitespace-nowrap font-semibold text-white">{{ $client->client_name ?? 'Sem nome' }}</p>
                        @if ($client->client_phone)
                            <p class="whitespace-nowrap text-xs text-zinc-400">{{ $client->formattedPhone() }}</p>
                        @endif
                        @if ($client->notes)
                            <p class="mt-0.5 max-w-52 truncate text-xs text-zinc-500" title="{{ $client->notes }}">{{ $client->notes }}</p>
                        @endif
                    </td>
                    @if ($showVideo)
                        <td class="px-4 py-3">
                            <a href="{{ route('videos.clients.index', $client->video) }}" class="block max-w-44 truncate font-medium text-zinc-200 hover:text-white hover:underline">{{ $client->video->title }}</a>
                            <span class="text-xs text-zinc-500">{{ $client->created_at->format('d/m/Y') }}</span>
                        </td>
                    @endif
                    <td class="whitespace-nowrap px-4 py-3 text-zinc-200"><x-money :cents="$client->price_cents" /></td>
                    <td class="px-4 py-3">
                        <span @class([
                            'inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold',
                            'bg-ink-700 text-zinc-300' => ! $client->isClaimed(),
                            'bg-emerald-500/15 text-emerald-300' => $client->isClaimed(),
                        ])>{{ $client->statusLabel() }}</span>
                        @if ($client->claimed_at)
                            <span class="mt-1.5 block whitespace-nowrap text-zinc-300">{{ $client->deviceLabel() ?? 'Navegador' }}</span>
                            <span class="block whitespace-nowrap text-xs text-zinc-500">
                                desde {{ $client->claimed_at->format('d/m H:i') }}@if ($client->claimed_ip) · IP {{ $client->claimed_ip }}@endif
                            </span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-zinc-300">
                        {{ $client->views }}
                        @if ($client->last_viewed_at)
                            <span class="block whitespace-nowrap text-xs text-zinc-500">última {{ $client->last_viewed_at->format('d/m H:i') }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-1" x-data="copyButton(@js($client->url()))">
                            <button type="button" @click="copy()" class="btn btn-ghost px-2 py-1.5 text-xs" title="Copiar link">
                                <x-icon name="copy" class="size-4" />
                                <span x-show="copied" x-cloak class="text-emerald-300">Copiado!</span>
                            </button>
                            <a href="{{ $client->whatsappUrl() }}" target="_blank" rel="noopener" class="btn btn-ghost px-2 py-1.5 text-[#4ade80]" title="Enviar pelo WhatsApp">
                                <x-icon name="send" class="size-4" />
                            </a>
                            <a href="{{ $client->url() }}" target="_blank" class="btn btn-ghost px-2 py-1.5" title="Conferir (logado no painel não consome o link)">
                                <x-icon name="eye" class="size-4" />
                            </a>
                        </div>
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex items-center justify-end gap-1">
                            <button type="button" class="btn btn-ghost px-2 py-1.5" title="Editar cliente"
                                    @click="editing = @js([
                                        'id' => $client->id,
                                        'action' => route('clients.update', $client),
                                        'client_name' => $client->client_name,
                                        'client_phone' => $client->client_phone,
                                        'notes' => $client->notes,
                                        'price' => $financeVisible && $client->price_cents ? \App\Support\Money::plain($client->price_cents) : '',
                                        'new_link' => false,
                                    ])">
                                <x-icon name="pencil" class="size-4" />
                            </button>
                            @if ($client->isClaimed())
                                <form method="POST" action="{{ route('clients.release', $client) }}"
                                      onsubmit="return confirm(@js('Liberar o aparelho de '.$client->client_name.'? O aparelho atual perde o acesso e o próximo que tocar em “Assistir” fica com o link.'))">
                                    @csrf
                                    <button class="btn btn-ghost px-2 py-1.5" title="Liberar para outro aparelho">
                                        <x-icon name="refresh" class="size-4" />
                                    </button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('clients.destroy', $client) }}"
                                  onsubmit="return confirm(@js('Excluir '.$client->client_name.'? O link dele para de funcionar.'))">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-ghost px-2 py-1.5 hover:text-brand-400" title="Excluir cliente">
                                    <x-icon name="trash" class="size-4" />
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
