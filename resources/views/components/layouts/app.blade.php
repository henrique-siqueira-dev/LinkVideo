@props(['title' => null])

@php
    $user = auth()->user();
    $navItems = [
        ['route' => 'dashboard', 'active' => 'dashboard', 'label' => 'Biblioteca', 'icon' => 'grid', 'master' => false],
        ['route' => 'videos.index', 'active' => 'videos.*', 'label' => 'Gerenciar vídeos', 'icon' => 'list', 'master' => true],
    ];
@endphp

<x-layouts.base :title="$title">
    <header class="sticky top-0 z-30 border-b border-ink-700/60 bg-ink-950/85 backdrop-blur-xl" x-data="{ mobileOpen: false, userOpen: false }">
        <div class="mx-auto flex h-16 max-w-7xl items-center gap-6 px-4 sm:px-6 lg:px-8">
            <a href="{{ route('dashboard') }}" class="shrink-0"><x-logo /></a>

            <nav class="hidden items-center gap-1 md:flex">
                @foreach ($navItems as $item)
                    @continue($item['master'] && ! $user->isMaster())
                    <a href="{{ route($item['route']) }}"
                       @class([
                           'inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition',
                           'bg-ink-800 text-white' => request()->routeIs($item['active']),
                           'text-zinc-400 hover:bg-ink-850 hover:text-white' => ! request()->routeIs($item['active']),
                       ])>
                        <x-icon :name="$item['icon']" class="size-4" />
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>

            <div class="ml-auto flex items-center gap-2">
                @if ($user->isMaster())
                    <a href="{{ route('videos.create') }}" class="btn btn-primary hidden sm:inline-flex">
                        <x-icon name="plus" class="size-4" /> Novo vídeo
                    </a>
                @endif

                <div class="relative hidden md:block" @click.outside="userOpen = false">
                    <button type="button" @click="userOpen = !userOpen" class="flex items-center gap-2.5 rounded-lg py-1.5 pl-1.5 pr-2 transition hover:bg-ink-850">
                        <span class="grid size-8 place-items-center rounded-full bg-ink-700 text-sm font-bold text-white">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                        <span class="text-left leading-tight">
                            <span class="block max-w-36 truncate text-sm font-semibold text-white">{{ $user->name }}</span>
                            <span class="block text-xs text-brand-400">{{ $user->role->label() }}</span>
                        </span>
                        <x-icon name="chevron-down" class="size-4 text-zinc-500" />
                    </button>
                    <div x-cloak x-show="userOpen" x-transition.origin.top.right class="absolute right-0 mt-2 w-60 overflow-hidden rounded-xl border border-ink-700 bg-ink-900 shadow-2xl shadow-black/50">
                        <div class="border-b border-ink-700 px-4 py-3">
                            <p class="truncate text-sm font-semibold text-white">{{ $user->name }}</p>
                            <p class="truncate text-xs text-zinc-400">{{ $user->email }}</p>
                        </div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="flex w-full items-center gap-2.5 px-4 py-3 text-sm text-zinc-300 transition hover:bg-ink-800 hover:text-white">
                                <x-icon name="logout" class="size-4" /> Sair
                            </button>
                        </form>
                    </div>
                </div>

                <button type="button" class="btn-ghost btn px-2.5 md:hidden" @click="mobileOpen = !mobileOpen" aria-label="Abrir menu">
                    <x-icon name="menu" />
                </button>
            </div>
        </div>

        {{-- Menu mobile --}}
        <div x-cloak x-show="mobileOpen" x-transition class="border-t border-ink-700/60 px-4 pb-4 pt-2 md:hidden">
            @foreach ($navItems as $item)
                @continue($item['master'] && ! $user->isMaster())
                <a href="{{ route($item['route']) }}" @class([
                    'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium',
                    'bg-ink-800 text-white' => request()->routeIs($item['active']),
                    'text-zinc-400' => ! request()->routeIs($item['active']),
                ])>
                    <x-icon :name="$item['icon']" class="size-4" /> {{ $item['label'] }}
                </a>
            @endforeach
            @if ($user->isMaster())
                <a href="{{ route('videos.create') }}" class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-brand-400">
                    <x-icon name="plus" class="size-4" /> Novo vídeo
                </a>
            @endif
            <div class="mt-2 flex items-center justify-between border-t border-ink-700/60 pt-3">
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-white">{{ $user->name }}</p>
                    <p class="truncate text-xs text-zinc-500">{{ $user->email }}</p>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="btn btn-secondary px-3 py-2"><x-icon name="logout" class="size-4" /> Sair</button>
                </form>
            </div>
        </div>
    </header>

    <main x-data class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        {{ $slot }}
    </main>

    @include('partials.flash')
    @include('partials.player-modal')
</x-layouts.base>
