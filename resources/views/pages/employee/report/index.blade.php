{{-- Report accomplishments: the monthly accomplishment form (save as draft or submit for approval).
     The page is drawn by its script (script.blade.php) inside the layout's <main>. --}}
@extends('layouts.app')

@section('title', 'Report accomplishments')

@push('scripts')
  @include('pages.employee.report.script')
@endpush
