<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\GuestController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\SimulationController;
use App\Http\Controllers\StaffController;
use Illuminate\Support\Facades\Route;

Route::prefix('api')->group(function (): void {
    Route::get('session', [AuthController::class, 'show']);
    Route::post('login', [AuthController::class, 'login']);

    // Calon tamu
    Route::prefix('public')->middleware('throttle:public')->group(function (): void {
        Route::get('status', [PublicController::class, 'status']);
        Route::get('menu', [PublicController::class, 'menu']);
        Route::get('slots', [PublicController::class, 'slots']);
        Route::post('reservations', [PublicController::class, 'reserve'])->middleware('throttle:reservations');
        Route::get('reservations/{code}', [PublicController::class, 'showReservation']);
        Route::post('reservations/{code}/cancel', [PublicController::class, 'cancelReservation']);
    });

    // Tamu yang sudah duduk, lewat kode QR meja
    Route::prefix('table/{token}')->middleware('throttle:public')->group(function (): void {
        Route::get('/', [GuestController::class, 'show']);
        Route::post('orders', [GuestController::class, 'order']);
        Route::post('call', [GuestController::class, 'call']);
        Route::post('bill', [GuestController::class, 'bill']);
    });

    // Staf
    Route::middleware(['auth', 'active'])->group(function (): void {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('floor', [StaffController::class, 'floor']);
        Route::get('kitchen', [StaffController::class, 'kitchen']);
        // Peran diperiksa per status tujuan: dapur memasak, pelayan mengantar.
        Route::put('order-items/{item}', [StaffController::class, 'advanceItem'])->whereNumber('item');
        Route::put('orders/{order}', [StaffController::class, 'advanceOrder'])->whereNumber('order');
        Route::put('menu/{menuItem}', [StaffController::class, 'setAvailability'])->whereNumber('menuItem')->middleware('role:manager,kitchen');

        Route::middleware('role:manager,floor')->group(function (): void {
            Route::get('suggestions', [StaffController::class, 'suggest']);
            Route::get('qr-codes', [StaffController::class, 'qrCodes']);
            Route::post('visits', [StaffController::class, 'seat']);
            Route::post('visits/{visit}/orders', [StaffController::class, 'order'])->whereNumber('visit');
            Route::post('visits/{visit}/answer', [StaffController::class, 'answerCall'])->whereNumber('visit');
            Route::post('visits/{visit}/bill', [StaffController::class, 'requestBill'])->whereNumber('visit');
            Route::post('visits/{visit}/close', [StaffController::class, 'close'])->whereNumber('visit');
            Route::post('visits/{visit}/{action}', [StaffController::class, 'changeTable'])->whereNumber('visit')->whereIn('action', ['move', 'merge', 'split']);
            Route::post('tables/{table}/clean', [StaffController::class, 'clean'])->whereNumber('table');
            Route::get('reservations', [StaffController::class, 'reservations']);
            Route::post('reservations/{reservation}/{action}', [StaffController::class, 'updateReservation'])
                ->whereNumber('reservation')->whereIn('action', ['seat', 'cancel', 'no-show']);
        });

        Route::middleware('role:manager')->group(function (): void {
            Route::post('simulation', [SimulationController::class, 'update']);
            Route::post('simulation/reset', [SimulationController::class, 'reset']);
        });
    });
});
