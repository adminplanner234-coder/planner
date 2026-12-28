{{-- My report: a printable summary of the employee's targets and accomplishments.
     The page is drawn by its script (script.blade.php) inside the layout's <main>. --}}
@extends('layouts.app')

@section('title', 'My report')

@push('scripts')
  @include('pages.employee.my-report.script')
@endpush
