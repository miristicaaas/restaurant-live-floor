<?php

use App\Services\ReservationService;
use App\Services\Simulator;
use App\Support\Clock;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => app(ReservationService::class)->releaseNoShows())->name('lepas-reservasi')->everyMinute();

// Simulasi berjalan di proses penjadwal, jadi tidak perlu layanan tambahan.
Schedule::call(function (): void {
    app(Clock::class)->refresh();
    app(Simulator::class)->tick();
})->name('simulasi')->everyTwoSeconds()->when(fn () => config('restaurant.demo'));
