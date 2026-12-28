Hi {!! $firstName !!}, here are your sign-in details for the Action Plan Tracker.
@foreach ($accounts as $account)

Username: {!! $account->username !!}
@if ($account->area)
Assigned area: {!! $account->area !!}
@endif
Password: {!! ($passwords[$account->id] ?? '') ?: 'Not changed' !!}
@endforeach
@if ($outro)

{!! $outro !!}
@endif

Sign in at {{ route('login') }}
