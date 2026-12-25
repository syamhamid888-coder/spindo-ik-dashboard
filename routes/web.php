<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'overview'])->name('overview');
Route::get('/mesin', [DashboardController::class, 'mesin'])->name('mesin');
Route::get('/temuan', [DashboardController::class, 'temuan'])->name('temuan');
Route::post('/temuan', [DashboardController::class, 'temuanStore'])->name('temuan.store');
Route::match(['put', 'post'], '/temuan/{id}', [DashboardController::class, 'temuanUpdate'])->name('temuan.update');
Route::delete('/temuan/{id}', [DashboardController::class, 'temuanDestroy'])->name('temuan.destroy');
Route::delete('/temuan/{id}/reset', [DashboardController::class, 'temuanReset'])->name('temuan.reset');
Route::get('/master', [DashboardController::class, 'master'])->name('master');
Route::get('/master/export', [DashboardController::class, 'masterExport'])->name('master.export');
Route::get('/print-ik', [DashboardController::class, 'printIk'])->name('print-ik');
Route::get('/print-ik/file/{fileId}', [DashboardController::class, 'printIkFile'])->name('print-ik.file');
Route::get('/draft', [DashboardController::class, 'draft'])->name('draft');
Route::get('/sync', [DashboardController::class, 'syncIndex'])->name('sync.index');
Route::post('/sync/run', [DashboardController::class, 'syncRun'])->name('sync.run');
