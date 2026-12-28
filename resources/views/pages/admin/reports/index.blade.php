{{-- Reports: accomplishment reports by indicator or employee, to print or export.
     The page is drawn by its script (script.blade.php) inside the layout's <main>. --}}
@extends('layouts.app')

@section('title', 'Reports')

@push('scripts')
  @include('pages.admin.reports.script')
@endpush
