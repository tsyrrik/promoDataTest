<?php

use App\Http\Controllers\ReportProcessController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ReportProcessController::class, 'index'])
    ->name('report-process.index');

Route::get('/reports/{reportProcess}/download', [ReportProcessController::class, 'download'])
    ->name('report-process.download');
