@props(['title' => null, 'footer' => null])

{{-- Layout das telas públicas dos links de cliente: sem menu, sem login. --}}
<x-layouts.base :title="$title">
    <x-slot:head>
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="no-referrer">
        {{ $head ?? '' }}
    </x-slot:head>

    <div class="relative flex min-h-screen flex-col overflow-hidden" x-data>
        <div class="pointer-events-none absolute -top-48 left-1/2 h-[460px] w-[820px] -translate-x-1/2 rounded-full bg-brand-600/15 blur-[130px]"></div>

        <header class="relative mx-auto flex w-full max-w-6xl items-center px-4 py-5 sm:px-6">
            <x-logo />
        </header>

        <main class="relative mx-auto w-full max-w-6xl flex-1 px-4 pb-10 sm:px-6">
            {{ $slot }}
        </main>

        <footer class="relative px-4 pb-6 text-center text-xs text-zinc-600">
            @if ($footer)
                {{ $footer }}
            @else
                <x-icon name="lock" class="mr-1 inline size-3.5 -translate-y-px" /> Link pessoal e intransferível · {{ config('app.name') }}
            @endif
        </footer>
    </div>
</x-layouts.base>
