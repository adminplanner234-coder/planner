{{-- My targets: the employee's targets for the year, what is due and how they are pacing.
     The page is drawn by its script (script.blade.php) inside the layout's <main>. --}}
@extends('layouts.app')

@section('title', 'My targets')

@push('scripts')
  @include('pages.employee.my-targets.script')
@endpush
