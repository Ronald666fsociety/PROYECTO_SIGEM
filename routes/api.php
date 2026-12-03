<?php

use App\Http\Controllers\AsistenciaController;
use App\Http\Controllers\ComunicacionController;
use App\Http\Controllers\ConteoController;
use App\Http\Controllers\MobileAuthController;
use App\Http\Controllers\MobileDataController;
use App\Http\Controllers\PrediccionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::post('login', [MobileAuthController::class, 'login'])->middleware('throttle:login')->name('login');
    Route::middleware(['auth:api', 'active', 'throttle:mobile-api'])->group(function (): void {
        Route::get('me', [MobileAuthController::class, 'me'])->name('me');
        Route::post('logout', [MobileAuthController::class, 'logout'])->name('logout');
        Route::get('iglesias', [MobileDataController::class, 'iglesias'])->name('iglesias');
        Route::get('resumen', [MobileDataController::class, 'resumen'])->name('resumen');
        Route::get('conteos', [MobileDataController::class, 'conteos'])->name('conteos.index');
        Route::post('conteos', [ConteoController::class, 'store'])->name('conteos.store');
        Route::get('asistencias', [MobileDataController::class, 'asistencias'])->name('asistencias.index');
        Route::post('asistencias', [AsistenciaController::class, 'store'])->name('asistencias.store');
        Route::get('circulares', [MobileDataController::class, 'circulares'])->name('circulares.index');
        Route::get('circulares/{comunicacion}', [MobileDataController::class, 'circular'])->name('circulares.show');
        Route::post('circulares/{comunicacion}/lectura', [MobileDataController::class, 'lectura'])->name('circulares.lectura');
        Route::get('circulares/{comunicacion}/evidencia', [ComunicacionController::class, 'archivo'])->name('circulares.archivo');
        Route::post('circulares/{comunicacion}/evidencia', [ComunicacionController::class, 'subirEvidencia'])->name('circulares.evidencia');
        Route::get('prediccion', [PrediccionController::class, 'apiUltimaPrediccion'])->middleware('role:admin,distrito')->name('prediccion');
    });
});
