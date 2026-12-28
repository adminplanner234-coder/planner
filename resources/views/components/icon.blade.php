{{-- A line icon, the same as icon() in public/assets/js/core/utils.js --}}
@props(['name', 'size' => 18, 'class' => ''])
{!! \App\Support\Icons::svg($name, (int) $size, $class) !!}
