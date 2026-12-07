<?php

use App\Http\Controllers\WorkflowController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [WorkflowController::class, 'index'])->name('dashboard');
    Route::post('workflows', [WorkflowController::class, 'store'])->name('workflows.store');
    Route::get('workflows/{workflow}', [WorkflowController::class, 'show'])->whereUuid('workflow')->name('workflows.show');
});

require __DIR__.'/settings.php';
