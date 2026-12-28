{{-- Settings: appearance, display, notifications and the account.
     The page is drawn by its script (script.blade.php) inside the layout's <main>. --}}
@extends('layouts.app')

@section('title', 'Settings')

@push('scripts')
  @include('pages.shared.settings.script')
@endpush
