{{-- Review submissions: approve or return the reports staff submitted.
     The page is drawn by its script (script.blade.php) inside the layout's <main>. --}}
@extends('layouts.app')

@section('title', 'Review submissions')

@push('scripts')
  @include('pages.admin.review.script')
@endpush
