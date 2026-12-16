@props(['variant' => 'primary', 'type' => 'submit'])
@php
    $variants = [
        'primary' => 'bg-blue-700 text-white shadow-sm hover:bg-blue-800',
        'secondary' => 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
        'danger' => 'bg-red-600 text-white shadow-sm hover:bg-red-700',
    ];
@endphp
<button type="{{ $type }}" {{ $attributes->class(['inline-flex min-h-10 items-center justify-center rounded-lg px-4 py-2.5 text-sm font-semibold transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2', $variants[$variant] ?? $variants['primary']]) }}>{{ $slot }}</button>
