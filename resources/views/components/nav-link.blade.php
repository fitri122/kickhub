@props(['active'])

@php
$classes = ($active ?? false)
            ? 'inline-flex h-10 self-center items-center rounded-xl bg-[#00c96b] px-3 text-sm font-extrabold text-[#07120b] shadow-sm transition duration-150 ease-in-out focus:outline-none focus:ring-2 focus:ring-emerald-400 focus:ring-offset-2 focus:ring-offset-[#181d22]'
            : 'inline-flex h-10 self-center items-center rounded-xl px-3 text-sm font-semibold text-slate-300 transition duration-150 ease-in-out hover:bg-white/5 hover:text-white focus:outline-none focus:ring-2 focus:ring-emerald-400 focus:ring-offset-2 focus:ring-offset-[#181d22]';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
