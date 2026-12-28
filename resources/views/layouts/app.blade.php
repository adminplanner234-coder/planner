<!DOCTYPE html>
{{--
  The signed-in page: side menu, top bar and <main>. Each page extends this layout
  from its own folder in resources/views/pages and pushes its screen's script.
  The JavaScript in public/assets/js/core fills <main> and keeps the menu counts,
  year menu and notifications up to date.
--}}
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

  {{-- Settings shared with the JavaScript; the person's look is applied before the page shows --}}
  <script>window.APP = @json($app);</script>
  <script src="{{ asset('assets/js/core/data.js') }}"></script>
  <script src="{{ asset('assets/js/core/prefs.js') }}"></script>
</head>
<body class="is-app">
  <div class="page-progress" id="page-progress" hidden></div>
  <div id="app">
    <a href="#main" class="skip-link">Skip to content</a>
    <aside class="sidebar" id="sidebar">
      <div class="brand"><x-logo :size="32" /><span>Action Plan Tracker</span></div>
      <p class="plan-year">{{ config('tracker.office') }}<br><span id="plan-year-label"></span></p>
      <nav aria-label="Main">
        <ul>
          @foreach ($navItems as $item)
            <li><a href="{{ $item['url'] }}" data-route="{{ $item['route'] }}" @class(['is-on' => $item['route'] === $page]) @if ($item['route'] === $page) aria-current="page" @endif><x-icon :name="$item['icon']" :size="18" /><span>{{ $item['label'] }}</span><span class="nav-badge" hidden></span></a></li>
          @endforeach
        </ul>
      </nav>
      <div class="side-user">
        <x-avatar :name="$user->name" :size="34" />
        <span class="su-text"><strong>{{ $user->name }}</strong><span class="su-about">{{ $user->isAdmin() ? 'Admin, ' : '' }}{{ $user->areaAndDivision() }}</span></span>
        <button type="button" class="icon-btn" id="logout" aria-label="Sign out" data-tip="Sign out"><x-icon name="logout" :size="18" /></button>
      </div>
    </aside>
    <div class="scrim" id="scrim" hidden></div>
    <div class="shell">
      <header class="topbar">
        <button type="button" class="icon-btn menu-btn" id="menu" aria-label="Open menu" aria-controls="sidebar" aria-expanded="false"><x-icon name="menu" :size="20" /></button>
        <p class="crumb" id="crumb">@yield('title')</p>
        <div class="topbar-right">
          <label class="year-pick"><x-icon name="calendarPlus" :size="16" /><span>Plan year</span><select id="year-pick" aria-label="Plan year"></select></label>
          @if ($demoToday)
            <span class="demo-date" id="demo-date" data-tip="The tracker pretends today is {{ $demoToday->format('M j, Y') }} so the sample plan has data. Change TRACKER_DEMO_TODAY in the .env file.">Demo date: {{ $demoToday->format('M j, Y') }}</span>
          @endif
          <div class="bell-wrap">
            <button type="button" class="icon-btn bell" id="bell" aria-label="Notifications" aria-haspopup="true" aria-expanded="false"><x-icon name="bell" :size="20" /><span class="bell-count" hidden></span></button>
            <div class="dropdown" id="notes" hidden></div>
          </div>
          @if ($demoMode)
            <button type="button" class="btn btn-ghost btn-small" id="reset-demo" data-tip="Put the sample data back the way it started"><x-icon name="refresh" :size="15" />Reset demo data</button>
          @endif
        </div>
      </header>
      {{-- Shown until the page's data arrives and its screen replaces it --}}
      <main id="main" tabindex="-1"><div class="page-loading" role="status"><span class="spinner" aria-hidden="true"></span>Loading…</div></main>
    </div>
  </div>

  <form id="logout-form" method="POST" action="{{ route('logout') }}" hidden>@csrf</form>

  <noscript>
    <p style="padding:24px;font-family:sans-serif">The Action Plan Tracker needs JavaScript. Turn it on in your browser settings and reload the page.</p>
  </noscript>

  {{-- Shared code for every page --}}
  <script src="{{ asset('assets/js/core/utils.js') }}"></script>
  <script src="{{ asset('assets/js/core/calc.js') }}"></script>
  <script src="{{ asset('assets/js/core/components.js') }}"></script>
  <script src="{{ asset('assets/js/core/helpers.js') }}"></script>
  <script src="{{ asset('assets/js/core/history.js') }}"></script>
  <script src="{{ asset('assets/js/core/review-popup.js') }}"></script>
  <script src="{{ asset('assets/js/core/api.js') }}"></script>
  <script src="{{ asset('assets/js/core/app.js') }}"></script>

  {{-- This page's screen (from its folder in resources/views/pages) --}}
  @stack('scripts')
</body>
</html>
