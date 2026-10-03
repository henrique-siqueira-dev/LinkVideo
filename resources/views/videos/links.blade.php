<x-layouts.app :title="'Links do cliente · '.$video->title">
    <div x-data="clientLinkModal(true)">
        <a href="{{ route('videos.index') }}" class="inline-flex items-center gap-1.5 text-sm text-zinc-400 transition hover:text-white">
            <x-icon name="arrow-left" class="size-4" /> Voltar para vídeos
        </a>

        <div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-4">
                <img src="{{ $video->coverUrl() }}" alt="" class="h-20 w-14 shrink-0 rounded-lg object-cover ring-1 ring-ink-700">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wide text-brand-400">Links do cliente</p>
                    <h1 class="truncate text-2xl font-bold tracking-tight text-white">{{ $video->title }}</h1>
                    <p class="mt-0.5 text-sm text-zinc-400">Cada link funciona só para a primeira pessoa que tocar em “Assistir”.</p>
                </div>
            </div>
            <button type="button" class="btn btn-primary self-start sm:self-auto"
                    @click="generate(@js(route('videos.links.store', $video)), @js($video->title), 'novo')" :disabled="loading">
                <x-icon name="link" class="size-4" />
                <span x-text="loading ? 'Gerando...' : 'Gerar link do cliente'">Gerar link do cliente</span>
            </button>
        </div>

        <div class="card mt-6 overflow-hidden">
            @if ($links->isEmpty())
                <div class="px-6 py-14 text-center text-sm text-zinc-400">Nenhum link gerado para este vídeo ainda.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[900px] text-left text-sm">
                        <thead class="border-b border-ink-700 bg-ink-850 text-xs uppercase tracking-wide text-zinc-500">
                            <tr>
                                <th class="px-4 py-3 font-semibold">Link</th>
                                <th class="px-4 py-3 font-semibold">Situação</th>
                                <th class="px-4 py-3 font-semibold">Aberto por</th>
                                <th class="px-4 py-3 font-semibold">Exibições</th>
                                <th class="px-4 py-3 font-semibold">Gerado</th>
                                <th class="px-4 py-3 text-right font-semibold">Ações</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-700/70">
                            @foreach ($links as $link)
                                <tr @class(['transition hover:bg-ink-850/60', 'opacity-55' => $link->isRevoked()])>
                                    <td class="px-4 py-3">
                                        <div class="flex items-center gap-2" x-data="copyButton(@js($link->url()))">
                                            <span class="font-mono text-xs text-zinc-300">…/assistir/{{ substr($link->token, 0, 6) }}…{{ substr($link->token, -4) }}</span>
                                            @unless ($link->isRevoked())
                                                <button type="button" @click="copy()" class="btn btn-ghost px-2 py-1 text-xs" title="Copiar link">
                                                    <x-icon name="copy" class="size-3.5" />
                                                    <span x-text="copied ? 'Copiado!' : 'Copiar'">Copiar</span>
                                                </button>
                                                <a href="{{ $link->url() }}" target="_blank" class="btn btn-ghost px-2 py-1" title="Conferir (logado não consome o link)">
                                                    <x-icon name="eye" class="size-3.5" />
                                                </a>
                                            @endunless
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span @class([
                                            'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold',
                                            'bg-ink-700 text-zinc-300' => ! $link->isClaimed() && ! $link->isRevoked(),
                                            'bg-emerald-500/15 text-emerald-300' => $link->isClaimed() && ! $link->isRevoked(),
                                            'bg-brand-600/15 text-brand-300' => $link->isRevoked(),
                                        ])>{{ $link->statusLabel() }}</span>
                                    </td>
                                    <td class="px-4 py-3 text-zinc-300">
                                        @if ($link->claimed_at)
                                            {{ $link->deviceLabel() ?? 'Navegador' }}
                                            <span class="block text-xs text-zinc-500">em {{ $link->claimed_at->format('d/m/Y H:i') }}</span>
                                        @else
                                            <span class="text-zinc-500">—</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-zinc-300">
                                        {{ $link->views }}
                                        @if ($link->last_viewed_at)
                                            <span class="block text-xs text-zinc-500">última {{ $link->last_viewed_at->format('d/m H:i') }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-zinc-400">
                                        {{ $link->created_at->format('d/m/Y H:i') }}
                                        @if ($link->creator)
                                            <span class="block text-xs text-zinc-600">por {{ strtok($link->creator->name, ' ') }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex items-center justify-end gap-1">
                                            @if ($link->isClaimed() && ! $link->isRevoked())
                                                <form method="POST" action="{{ route('links.release', $link) }}"
                                                      onsubmit="return confirm('Liberar este link? O navegador atual perde o acesso e o próximo que tocar em “Assistir” fica com ele.')">
                                                    @csrf
                                                    <button class="btn btn-ghost px-2.5 py-1.5 text-xs" title="Liberar para outro aparelho">
                                                        <x-icon name="refresh" class="size-4" /> Liberar
                                                    </button>
                                                </form>
                                            @endif
                                            @unless ($link->isRevoked())
                                                <form method="POST" action="{{ route('links.destroy', $link) }}"
                                                      onsubmit="return confirm('Desativar este link? Ele não vai abrir mais para ninguém.')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="btn btn-ghost px-2.5 py-1.5 text-xs hover:text-brand-400" title="Desativar link">
                                                        <x-icon name="ban" class="size-4" /> Desativar
                                                    </button>
                                                </form>
                                            @endunless
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{ $links->links('partials.pagination') }}

        @include('partials.client-link-modal')
    </div>
</x-layouts.app>
