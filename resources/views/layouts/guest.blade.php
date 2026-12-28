<!DOCTYPE html>
{{-- Pages for people who aren't signed in (the sign-in page). --}}
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title') · Action Plan Tracker</title>
  <meta name="description" content="Monthly targets and accomplishments for the {{ config('tracker.office') }} action plan.">
  <meta name="theme-color" content="#1F64C8">
  <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=2">

  {{-- Fonts (the app falls back to system fonts when offline) --}}
  <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource-variable/public-sans@5/index.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource-variable/archivo@5/wdth.css">
  <link rel="stylesheet" href="{{ asset('assets/css/tracker.css') }}">

  {{-- The last look chosen on this device (Settings > Appearance) --}}
  <script>window.APP = @json($app);</script>
  <script src="{{ asset('assets/js/core/data.js') }}"></script>
  <script src="{{ asset('assets/js/core/prefs.js') }}"></script>
</head>
<body class="@yield('body-class')">
  <div id="app">
    @yield('content')
  </div>

  <noscript>
    <p style="padding:24px;font-family:sans-serif">The Action Plan Tracker needs JavaScript. Turn it on in your browser settings and reload the page.</p>
  </noscript>

  <script src="{{ asset('assets/js/core/utils.js') }}"></script>
  @stack('scripts')
</body>
</html>
