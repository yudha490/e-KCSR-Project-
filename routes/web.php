<?php

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Engineer\EngineerController;
use App\Http\Controllers\Engineer\MasterController;
use App\Http\Controllers\Engineer\ReportController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PlaceholderController;
use App\Http\Controllers\ReferenceController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');
Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

/* The dropdown catalogues. Behind `auth` because they are the pickers for a
   signed-in screen, not public reference data. */
Route::middleware('auth')->prefix('api/reference')->name('api.reference.')->group(function () {
    Route::get('/{catalogue}', [ReferenceController::class, 'show'])
        ->whereIn('catalogue', ['sections', 'business-types', 'industries', 'units', 'programs'])
        ->name('show');
});

Route::middleware('auth')->group(function () {
    Route::get('/', HomeController::class)->name('home');

    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('/dashboard', PlaceholderController::class)->defaults('area', 'dashboard')->name('dashboard');
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    });

    Route::prefix('engineer')->name('engineer.')->middleware('role:engineer')->group(function () {
        Route::get('/new-report', [ReportController::class, 'index'])->name('new-report');
        Route::post('/new-report', [ReportController::class, 'save'])->name('new-report.save');
        Route::post('/new-report/system', [ReportController::class, 'addSystem'])->name('new-report.system.add');
        Route::delete('/new-report/system/{reportSystem}', [ReportController::class, 'removeSystem'])
            ->name('new-report.system.remove');
    });

    /* master data is read by admin too (all sections), engineer by its own */
    Route::prefix('engineer')->name('engineer.')->middleware('role:engineer,admin')->group(function () {
        Route::get('/master', [MasterController::class, 'index'])->name('master');
        Route::post('/master/{entity}', [MasterController::class, 'store'])
            ->where('entity', 'customers|plants|systems|chemicals')
            ->name('master.store');
        Route::put('/master/{entity}/{id}', [MasterController::class, 'update'])
            ->where('entity', 'customers|plants|systems|chemicals')
            ->name('master.update');
        Route::delete('/master/{entity}/{id}', [MasterController::class, 'destroy'])
            ->where('entity', 'customers|plants|systems|chemicals')
            ->name('master.destroy');
    });

    Route::get('/build/{area?}', PlaceholderController::class)
        ->where('area', '[a-z0-9-]+')
        ->name('placeholder');
});
