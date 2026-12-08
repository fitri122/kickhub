@props(['active'])

@php
$classes = ($active ?? false)
            ? 'block w-full rounded-xl bg-emerald-400/15 px-4 py-3 text-start text-sm font-extrabold text-emerald-300 transition duration-150 ease-in-out focus:outline-none focus:ring-2 focus:ring-emerald-400'
            : 'block w-full rounded-xl px-4 py-3 text-start text-sm font-semibold text-slate-300 transition duration-150 ease-in-out hover:bg-white/5 hover:text-white focus:outline-none focus:ring-2 focus:ring-emerald-400';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
