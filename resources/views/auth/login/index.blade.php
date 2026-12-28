{{-- Sign in. The cover shows the plan year last opened on this device; signing in opens that year. --}}
@extends('layouts.guest')

@section('title', 'Sign in')
@section('body-class', 'is-login')

@section('content')
  <main class="login">
    <section class="login-side">
      <div class="brand brand-lg"><x-logo :size="40" /><span>Action Plan Tracker</span></div>
      <p class="login-year" id="cover-year" aria-live="polite"><span class="sr-only">Plan year </span>{{ $coverYear }}</p>
      <p class="login-tag">Targets and accomplishments for the {{ $office }}, reported monthly and totalled for you.</p>
      <div aria-hidden="true"><x-tide-art /></div>
    </section>
    <section class="login-main">
      <form id="login-form" class="login-card" method="POST" action="{{ route('login.attempt') }}" data-demo-password="{{ $demoMode ? $demoPassword : '' }}" novalidate>
        @csrf
        <input type="hidden" name="year" value="{{ $coverYear }}">
        <h1>Sign in</h1>
        <p class="muted">Use the username for the assigned area you're reporting on.</p>
        <fieldset class="role-pick">
          <legend>Sign in as</legend>
          <div class="segmented">
            @foreach (['employee' => ['Employee', 'user'], 'admin' => ['Admin', 'key']] as $value => [$label, $iconName])
              <label class="seg"><input type="radio" name="role" value="{{ $value }}" class="sr-only" @checked((old('role') ?? 'employee') === $value)><x-icon :name="$iconName" :size="16" />{{ $label }}</label>
            @endforeach
          </div>
        </fieldset>
        <label class="field"><span>Username</span><input id="l-user" name="username" type="text" autocomplete="username" autocapitalize="off" spellcheck="false" value="{{ old('username') }}" required></label>
        <div class="field">
          <label for="l-pass">Password</label>
          <div class="pw-row">
            <span class="pw-wrap">
              <input id="l-pass" name="password" type="password" autocomplete="current-password" required spellcheck="false" autocapitalize="off">
              <button type="button" class="pw-toggle" aria-label="Show password" aria-pressed="false"><x-icon name="eyeOff" :size="18" /></button>
            </span>
          </div>
        </div>
        <p class="form-error" @if (! $errors->any()) hidden @endif>{{ $errors->first() }}</p>
        <button type="submit" class="btn btn-primary btn-block">Sign in</button>
        <p class="muted small login-help">Forgot your username or password? Ask your admin. Accounts are created by the admin.</p>
        @if ($demoMode)
          <div class="demo-box">
            <p><strong>Prototype:</strong> pick a demo account to sign in. Every demo account uses the password <code>{{ $demoPassword }}</code>.</p>
            <div class="demo-list">
              @foreach ($demoAccounts as $demo)
                <button type="button" class="demo" data-username="{{ $demo['username'] }}" data-role="{{ $demo['signInAs'] }}"><span>{{ $demo['name'] }}</span><span class="muted">{{ $demo['about'] }}</span></button>
              @endforeach
            </div>
          </div>
        @endif
      </form>
    </section>
  </main>
@endsection

@push('scripts')
  @include('auth.login.script')
@endpush
