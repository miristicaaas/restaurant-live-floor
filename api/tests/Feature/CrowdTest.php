<?php

namespace Tests\Feature;

use App\Models\DiningTable;
use App\Services\FloorService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CrowdTest extends TestCase
{
    public function test_level_rises_with_occupied_seats(): void
    {
        $tables = collect(range(1, 10))->map(fn (int $number) => $this->table("A{$number}"));
        $expected = [0 => 'quiet', 3 => 'quiet', 4 => 'moderate', 7 => 'busy', 10 => 'full'];

        foreach (range(0, 10) as $occupied) {
            if ($occupied > 0) {
                $this->seat($tables[$occupied - 1]);
            }
            if (isset($expected[$occupied])) {
                $this->getJson('/api/public/status')->assertOk()->assertJsonPath('crowd.level', $expected[$occupied])->assertJsonPath('crowd.tables_occupied', $occupied);
            }
        }
    }

    public function test_wait_estimate_shrinks_as_guests_stay_longer(): void
    {
        $visit = $this->seat($this->table('A1'), 4);
        $wait = fn () => $this->getJson('/api/public/status')->json('crowd.waits.4');

        $this->assertSame(75, $wait()); // 70 menit duduk + 5 menit membersihkan.
        $this->travel(40)->minutes();
        $this->assertSame(35, $wait());

        $this->placeOrder($visit, $this->menuItem());
        app(FloorService::class)->requestBill($visit);
        $this->assertSame(10, $wait());
    }

    public function test_parties_larger_than_any_table_get_no_estimate(): void
    {
        $this->table('A1', 4);

        $this->getJson('/api/public/status')->assertJsonPath('crowd.waits.2', 0)->assertJsonPath('crowd.waits.8', null);
    }

    public function test_closed_outside_opening_hours(): void
    {
        $this->table('A1');
        $this->travelTo(CarbonImmutable::parse('2027-01-06 08:00', 'Asia/Jakarta'));

        $this->getJson('/api/public/status')->assertJsonPath('crowd.level', 'closed')->assertJsonPath('crowd.waits.2', null);
    }

    public function test_busy_hours_average_the_same_weekday(): void
    {
        $this->table('A1');
        foreach ([1, 2, 3, 4] as $week) {
            $this->travelTo(CarbonImmutable::parse('2027-01-06 12:10', 'Asia/Jakarta')->subWeeks($week));
            $this->app->forgetScopedInstances();
            $visit = $this->seat(DiningTable::query()->firstOrFail(), 4);
            $this->travel(60)->minutes();
            $this->app->forgetScopedInstances();
            app(FloorService::class)->close($visit, null);
        }
        $this->travelTo(CarbonImmutable::parse('2027-01-06 12:00', 'Asia/Jakarta'));
        $this->app->forgetScopedInstances();
        Cache::flush();

        $hours = collect($this->getJson('/api/public/status')->json('busy_hours'))->pluck('guests', 'hour');
        $this->assertSame([0, 4, 4, 0], [$hours[11], $hours[12], $hours[13], $hours[14]]);
    }

    public function test_public_page_never_reveals_guest_data(): void
    {
        $visit = $this->seat($this->table('A1'));
        $this->placeOrder($visit, $this->menuItem('Menu rahasia tamu'));

        $tables = $this->getJson('/api/public/status')->assertDontSee('Menu rahasia tamu')->json('tables');
        $this->assertSame(['id', 'code', 'area', 'seats', 'shape', 'x', 'y', 'width', 'height', 'occupied'], array_keys($tables[0]));
    }
}
