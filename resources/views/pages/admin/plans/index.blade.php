{{-- Plan years: create, publish and remove plan years.
     The page is drawn by its script (script.blade.php) inside the layout's <main>. --}}
@extends('layouts.app')

@section('title', 'Plan years')

@push('scripts')
  @include('pages.admin.plans.script')
@endpush
