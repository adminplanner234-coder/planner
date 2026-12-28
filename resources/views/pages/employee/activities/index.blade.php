{{-- Activities & budget: planned activities and their budget for each indicator.
     The page is drawn by its script (script.blade.php) inside the layout's <main>. --}}
@extends('layouts.app')

@section('title', 'Activities & budget')

@push('scripts')
  @include('pages.employee.activities.script')
@endpush
