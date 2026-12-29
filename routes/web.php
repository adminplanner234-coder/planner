<?php

use App\Http\Controllers\Api\AccountArchiveController;
use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\AllocationController;
use App\Http\Controllers\Api\ContextController;
use App\Http\Controllers\Api\DemoController;
use App\Http\Controllers\Api\FileController;
use App\Http\Controllers\Api\IndicatorController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PersonController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\PreferenceController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ReminderController;
use App\Http\Controllers\Api\SubmissionController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Pages\AdminPageController;
use App\Http\Controllers\Pages\EmployeePageController;
use App\Http\Controllers\Pages\SharedPageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Sign in
|--------------------------------------------------------------------------
*/

Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

Route::middleware(['auth', 'active'])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Pages (each one has its own folder in resources/views/pages)
    |--------------------------------------------------------------------------
    */

    Route::get('/', [SharedPageController::class, 'home'])->name('home');

    Route::middleware('role:employee')->group(function () {
        Route::get('/my-targets', [EmployeePageController::class, 'myTargets'])->name('my-targets');
        Route::get('/report', [EmployeePageController::class, 'report'])->name('report');
        Route::get('/submissions', [EmployeePageController::class, 'submissions'])->name('submissions');
        Route::get('/activities', [EmployeePageController::class, 'activities'])->name('activities');
        Route::get('/my-report', [EmployeePageController::class, 'myReport'])->name('my-report');
    });

    Route::middleware('role:admin')->group(function () {
        Route::get('/dashboard', [AdminPageController::class, 'dashboard'])->name('dashboard');
        Route::get('/review', [AdminPageController::class, 'review'])->name('review');
        Route::get('/indicators', [AdminPageController::class, 'indicators'])->name('indicators');
        Route::get('/allocation', [AdminPageController::class, 'allocation'])->name('allocation');
        Route::get('/reports', [AdminPageController::class, 'reports'])->name('reports');
        Route::get('/users', [AdminPageController::class, 'users'])->name('users');
        Route::get('/plans', [AdminPageController::class, 'plans'])->name('plans');
    });

    Route::get('/history', [SharedPageController::class, 'history'])->name('history');
    Route::get('/settings', [SharedPageController::class, 'settings'])->name('settings');

    /*
    |--------------------------------------------------------------------------
    | Data for the pages (JSON). The screens call these through public/assets/js/core/api.js.
    |--------------------------------------------------------------------------
    */

    Route::prefix('api')->name('api.')->middleware('revision')->group(function () {
        Route::get('/context', [ContextController::class, 'show'])->name('context');
        Route::post('/year', [ContextController::class, 'setYear'])->name('year');
        Route::get('/revision', [ContextController::class, 'revision'])->name('revision');

        Route::post('/submissions/batch', [SubmissionController::class, 'saveBatch'])->name('submissions.batch');
        Route::post('/submissions/{id}/withdraw', [SubmissionController::class, 'withdraw'])->name('submissions.withdraw');

        Route::post('/files', [FileController::class, 'store'])->name('files.store');
        Route::get('/files/{id}', [FileController::class, 'show'])->name('files.show');

        Route::patch('/me/preferences', [PreferenceController::class, 'update'])->name('preferences.update');
        Route::post('/me/preferences/reset', [PreferenceController::class, 'reset'])->name('preferences.reset');
        Route::post('/notifications/read', [NotificationController::class, 'markRead'])->name('notifications.read');

        Route::post('/activities', [ActivityController::class, 'store'])->name('activities.store');
        Route::put('/activities/{id}', [ActivityController::class, 'update'])->name('activities.update');
        Route::delete('/activities/{id}', [ActivityController::class, 'destroy'])->name('activities.destroy');

        Route::post('/demo/reset', [DemoController::class, 'reset'])->name('demo.reset');

        Route::middleware('role:admin')->group(function () {
            Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
            Route::get('/plans/{year}', [PlanController::class, 'show'])->where('year', '[0-9]{4}')->name('plans.show');
            Route::post('/plans', [PlanController::class, 'store'])->name('plans.store');
            Route::patch('/plans/{year}', [PlanController::class, 'update'])->where('year', '[0-9]{4}')->name('plans.update');
            Route::delete('/plans/{year}', [PlanController::class, 'destroy'])->where('year', '[0-9]{4}')->name('plans.destroy');

            Route::post('/submissions/review', [SubmissionController::class, 'review'])->name('submissions.review');
            Route::post('/submissions/{id}/reopen', [SubmissionController::class, 'reopen'])->name('submissions.reopen');
            Route::post('/reminders', [ReminderController::class, 'store'])->name('reminders.store');

            Route::patch('/me', [ProfileController::class, 'update'])->name('profile.update');
            Route::post('/me/password', [ProfileController::class, 'password'])->name('profile.password');

            Route::post('/indicators', [IndicatorController::class, 'store'])->name('indicators.store');
            Route::put('/indicators/{id}', [IndicatorController::class, 'update'])->name('indicators.update');
            Route::delete('/indicators/{id}', [IndicatorController::class, 'destroy'])->name('indicators.destroy');
            Route::put('/allocations/{indicatorId}', [AllocationController::class, 'update'])->name('allocations.update');

            Route::put('/people', [PersonController::class, 'update'])->name('people.update');
            Route::get('/people/passwords', [PersonController::class, 'passwords'])->name('people.passwords');
            Route::post('/people/send-credentials', [PersonController::class, 'sendCredentials'])->name('people.credentials');
            Route::post('/people/{id}/archive', [AccountArchiveController::class, 'store'])->name('people.archive');
            Route::post('/people/{id}/restore', [AccountArchiveController::class, 'restore'])->name('people.restore');
            Route::get('/people/{id}/records', [AccountArchiveController::class, 'show'])->name('people.records');
            Route::delete('/people/{id}', [AccountArchiveController::class, 'destroy'])->name('people.destroy');
        });
    });
});
