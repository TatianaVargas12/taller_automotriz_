<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (file_exists(public_path('app.html'))) {
        return response()->file(public_path('app.html'));
    }

    return response()->json([
        'name' => 'Backend Monolito Modular Taller Automotriz',
        'version' => '1.0.0-MVP',
        'status' => 'operational',
    ]);
});

Route::get('/health', [HealthController::class, 'check'])->name('health');
