@php
    $used = $reason === 'used';
@endphp

<x-layouts.client :title="$used ? 'Link já utilizado' : 'Link indisponível'">
    <div class="mx-auto mt-10 max-w-md text-center sm:mt-20">
        <span class="mx-auto grid size-16 place-items-center rounded-2xl bg-ink-800 text-brand-400 ring-1 ring-ink-700">
            <x-icon :name="$used ? 'lock' : 'ban'" class="size-8" />
        </span>

        @if ($used)
            <h1 class="mt-6 text-2xl font-bold text-white">Este link já foi utilizado</h1>
            <p class="mt-3 text-sm leading-relaxed text-zinc-400">
                Ele é pessoal e já foi aberto em outro aparelho ou navegador.
                Se foi você, abra pelo mesmo navegador em que assistiu da primeira vez.
                Caso contrário, peça um novo link a quem te enviou.
            </p>
        @else
            <h1 class="mt-6 text-2xl font-bold text-white">Link indisponível</h1>
            <p class="mt-3 text-sm leading-relaxed text-zinc-400">
                Este link não existe ou foi desativado. Peça um novo link a quem te enviou.
            </p>
        @endif
    </div>
</x-layouts.client>
