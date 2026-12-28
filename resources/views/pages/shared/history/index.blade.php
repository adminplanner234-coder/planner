{{-- History: everything that happened in the tracker, newest first.
     The page is drawn by its script (script.blade.php) inside the layout's <main>. --}}
@extends('layouts.app')

@section('title', 'History')

@push('scripts')
  @include('pages.shared.history.script')
@endpush
