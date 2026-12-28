{{-- Indicators: add, edit and remove the plan's indicators and targets.
     The page is drawn by its script (script.blade.php) inside the layout's <main>. --}}
@extends('layouts.app')

@section('title', 'Indicators')

@push('scripts')
  @include('pages.admin.indicators.script')
@endpush
