{{-- Target allocation: split each indicator's target among staff, month by month.
     The page is drawn by its script (script.blade.php) inside the layout's <main>. --}}
@extends('layouts.app')

@section('title', 'Target allocation')

@push('scripts')
  @include('pages.admin.allocation.script')
@endpush
