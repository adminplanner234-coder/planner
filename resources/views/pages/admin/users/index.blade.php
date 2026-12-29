{{-- Users: staff accounts: create, edit, archive and send sign-in details.
     The page is drawn by its script (script.blade.php) inside the layout's <main>. --}}
@extends('layouts.app')

@section('title', 'Users')

@push('scripts')
  @include('pages.admin.users.script')
@endpush
