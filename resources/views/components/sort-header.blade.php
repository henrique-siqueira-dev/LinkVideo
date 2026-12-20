@props(['column', 'label', 'sort', 'direction', 'filters'])

@php
    $active = $sort === $column;
    $next = $active && $direction === 'asc' ? 'desc' : 'asc';
@endphp

<th {{ $attributes->class(['px-3 py-3 font-semibold']) }} aria-sort="{{ $active ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}">
    <a href="{{ route('videos.index', [...array_filter($filters), 'sort' => $column, 'dir' => $next]) }}"
       @class(['inline-flex items-center gap-1 transition hover:text-white', 'text-zinc-200' => $active])>
        {{ $label }}
        <x-icon name="chevron-down" @class(['size-3.5', 'rotate-180' => $active && $direction === 'asc', 'opacity-30' => ! $active]) />
    </a>
</th>
