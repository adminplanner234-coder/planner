{{-- My submissions: every report the employee saved or submitted, with its status.
     The page is drawn by its script (script.blade.php) inside the layout's <main>. --}}
@extends('layouts.app')

@section('title', 'My submissions')

@push('scripts')
  @include('pages.employee.submissions.script')
@endpush
