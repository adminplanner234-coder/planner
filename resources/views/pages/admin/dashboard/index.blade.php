{{-- Dashboard: office-wide progress, pace by division and what needs attention.
     The page is drawn by its script (script.blade.php) inside the layout's <main>. --}}
@extends('layouts.app')

@section('title', 'Dashboard')

@push('scripts')
  @include('pages.admin.dashboard.script')
@endpush
