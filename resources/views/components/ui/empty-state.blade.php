@props(['title', 'description' => null])
<div {{ $attributes->class(['px-5 py-10 text-center']) }}>
    <p class="text-sm font-semibold text-slate-800">{{ $title }}</p>
    @if ($description)<p class="mt-1 text-sm text-slate-500">{{ $description }}</p>@endif
</div>
