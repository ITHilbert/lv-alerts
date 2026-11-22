<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use ITHilbert\Alerts\Http\Controllers\PostfachController;

// API-artig: ohne `web` (keine Session, kein CSRF) und ohne `signed`; geschützt per Bearer-Token und Drosselung.
Route::post('postfach/abholen', [PostfachController::class, 'abholen'])
    ->name('alerts.postfach.abholen');
