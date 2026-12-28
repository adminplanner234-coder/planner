{{-- A simple mark: a rising bar reaching a target line. Replace with the client's approved logo.
     Colours follow the accent chosen in Settings. --}}
@props(['size' => 32])
<svg class="logo" width="{{ $size }}" height="{{ $size }}" viewBox="0 0 40 40" aria-hidden="true">
  <rect width="40" height="40" rx="10" style="fill:var(--a-600)"/>
  <rect x="9" y="22" width="5" height="10" rx="1.5" style="fill:var(--a-200)"/>
  <rect x="17.5" y="16" width="5" height="16" rx="1.5" style="fill:var(--a-100)"/>
  <rect x="26" y="10" width="5" height="22" rx="1.5" fill="#FFFFFF"/>
  <path d="M7 12.5h26" style="stroke:var(--a-300)" stroke-width="2" stroke-dasharray="3 2.5" stroke-linecap="round"/>
</svg>
