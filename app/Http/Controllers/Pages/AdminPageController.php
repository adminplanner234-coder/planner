<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * Admin screens. Each page has its own folder in resources/views/pages/admin.
 */
class AdminPageController extends Controller
{
    public function dashboard(): View
    {
        return view('pages.admin.dashboard.index');
    }

    public function review(): View
    {
        return view('pages.admin.review.index');
    }

    public function indicators(): View
    {
        return view('pages.admin.indicators.index');
    }

    public function allocation(): View
    {
        return view('pages.admin.allocation.index');
    }

    public function reports(): View
    {
        return view('pages.admin.reports.index');
    }

    public function users(): View
    {
        return view('pages.admin.users.index');
    }

    public function plans(): View
    {
        return view('pages.admin.plans.index');
    }
}
