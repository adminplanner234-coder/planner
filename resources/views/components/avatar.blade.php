{{-- Initials in a circle, the same as UI.avatar() in public/assets/js/core/components.js --}}
@props(['name' => '?', 'size' => 32])
@php
    $initials = collect(preg_split('/\s+/', (string) $name))
        ->filter(fn ($part) => preg_match('/^[A-Za-z]/', $part))
        ->take(2)
        ->map(fn ($part) => $part[0])
        ->join('');
@endphp
<span class="avatar" style="--size:{{ $size }}px" aria-hidden="true">{{ strtoupper($initials) }}</span>
