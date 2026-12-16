@props(['variant' => 'neutral'])
@php
    $variants = ['neutral' => 'bg-slate-100 text-slate-700', 'success' => 'bg-emerald-50 text-emerald-800', 'warning' => 'bg-amber-50 text-amber-800', 'danger' => 'bg-red-50 text-red-800', 'info' => 'bg-blue-50 text-blue-800'];
@endphp
<span {{ $attributes->class(['inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold', $variants[$variant] ?? $variants['neutral']]) }}>{{ $slot }}</span>
