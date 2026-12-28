<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * Employee screens. Each page has its own folder in resources/views/pages/employee.
 */
class EmployeePageController extends Controller
{
    public function myTargets(): View
    {
        return view('pages.employee.my-targets.index');
    }

    public function report(): View
    {
        return view('pages.employee.report.index');
    }

    public function submissions(): View
    {
        return view('pages.employee.submissions.index');
    }

    public function activities(): View
    {
        return view('pages.employee.activities.index');
    }

    public function myReport(): View
    {
        return view('pages.employee.my-report.index');
    }
}
