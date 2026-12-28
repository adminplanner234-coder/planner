<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Services\Tracker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Screens both roles use. Each page has its own folder in resources/views/pages/shared.
 */
class SharedPageController extends Controller
{
    /**
     * The address without a page opens the person's start page.
     */
    public function home(Request $request, Tracker $tracker): RedirectResponse
    {
        return redirect()->route($tracker->startRoute($request->user()));
    }

    public function history(): View
    {
        return view('pages.shared.history.index');
    }

    public function settings(): View
    {
        return view('pages.shared.settings.index');
    }
}
