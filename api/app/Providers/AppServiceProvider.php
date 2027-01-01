<?php

namespace App\Providers;

use App\Support\Clock;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Satu jam per permintaan, sehingga seluruh jawaban dihitung dari waktu yang sama.
        $this->app->scoped(Clock::class);
    }

    public function boot(): void
    {
        // Gagal lebih awal di luar produksi: lazy loading, atribut tak dikenal, dan isian yang terbuang.
        Model::shouldBeStrict(! $this->app->isProduction());

        RateLimiter::for('public', fn (Request $request) => Limit::perMinute(240)->by($request->ip()));
        // Dilonggarkan di mode peragaan agar uji reservasi bersamaan bisa dijalankan dari satu komputer.
        RateLimiter::for('reservations', fn (Request $request) => Limit::perMinute(config('restaurant.demo') ? 200 : 20)->by($request->ip()));
    }
}
