{{-- Twelve monthly bars rising toward a dashed target line (the sign-in cover). --}}
@php($heights = [22, 30, 27, 38, 44, 41, 52, 58, 55, 66, 72, 80])
<svg class="tide" viewBox="0 0 360 120" preserveAspectRatio="none">
  @foreach ($heights as $i => $height)
    <rect x="{{ $i * 30 + 4 }}" y="{{ 120 - $height }}" width="22" height="{{ $height }}" rx="3" style="fill:var(--cover-art);fill-opacity:{{ number_format(0.18 + $i * 0.05, 2) }}"/>
  @endforeach
  <path d="M0 34 H360" style="stroke:var(--cover-line)" stroke-width="1.5" stroke-dasharray="5 5"/>
</svg>
