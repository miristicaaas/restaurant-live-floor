<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\Visit;
use App\Services\Simulator;
use App\Support\Clock;
use Database\Seeders\DemoSeeder;
use RuntimeException;
use Tests\TestCase;

class SimulationTest extends TestCase
{
    public function test_simulated_restaurant_runs_a_whole_day_without_breaking_a_rule(): void
    {
        mt_srand(7);
        $this->seed(DemoSeeder::class);
        $this->actingAs($this->user())->postJson('/api/simulation', ['running' => true, 'speed' => 120])->assertOk()->assertJsonPath('clock.speed', 120);
        $closedBefore = Visit::query()->whereNotNull('closed_at')->count();
        $levels = [];

        // 120 kali lebih cepat, satu putaran tiap 2 detik: 400 putaran kira-kira 27 jam restoran.
        for ($i = 0; $i < 400; $i++) {
            $this->travel(2)->seconds();
            $this->app->forgetScopedInstances();
            app(Simulator::class)->tick();
            if ($i % 20 === 0) {
                $levels[] = $this->getJson('/api/public/status')->assertOk()->json('crowd.level');
                $this->getJson('/api/floor')->assertOk();
            }
        }

        $this->assertGreaterThan($closedBefore + 25, Visit::query()->whereNotNull('closed_at')->count());
        $this->assertGreaterThan(25, Order::count());
        $this->assertGreaterThanOrEqual(3, count(array_unique($levels)));
        $this->assertSame(0, Reservation::query()->where('status', ReservationStatus::Booked)->where('starts_at', '<', app(Clock::class)->now()->subHour())->count());
    }

    public function test_simulation_leaves_visits_made_by_people_alone(): void
    {
        $visit = $this->seat($this->table('A1'));
        $this->menuItem();
        app(Clock::class)->set(app(Clock::class)->now(), 60, true);
        for ($i = 0; $i < 30; $i++) {
            $this->travel(2)->seconds();
            $this->app->forgetScopedInstances();
            app(Simulator::class)->tick();
        }

        $this->assertNull($visit->refresh()->closed_at);
        $this->assertSame(0, $visit->orders()->count());
    }

    public function test_demo_features_do_not_exist_outside_demo_mode(): void
    {
        app(Clock::class)->set(now()->addDays(3)->toImmutable(), 60, true);
        config(['restaurant.demo' => false]);
        $this->app->forgetScopedInstances();

        $this->actingAs($this->user())->postJson('/api/simulation', ['running' => true, 'speed' => 60])->assertNotFound();
        $this->getJson('/api/floor')->assertJsonPath('clock.simulated', false)->assertJsonPath('clock.speed', 1);
        $this->expectException(RuntimeException::class);
        $this->seed(DemoSeeder::class);
    }

    public function test_demo_accounts_work(): void
    {
        $this->seed(DemoSeeder::class);

        foreach (['manajer' => 'manager', 'pelayan' => 'floor', 'dapur' => 'kitchen'] as $name => $role) {
            $this->postJson('/api/login', ['email' => "{$name}@contoh.test", 'password' => DemoSeeder::PASSWORD])->assertOk()->assertJsonPath('user.role', $role);
            $this->postJson('/api/logout');
        }
    }
}
