<?php

namespace App\Services;

use App\Enums\CrowdLevel;
use App\Models\DiningTable;
use App\Models\Visit;
use App\Support\Clock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Mengubah keadaan meja menjadi jawaban untuk calon tamu: seramai apa, dan berapa lama menunggu. */
class CrowdMeter
{
    public const array PARTY_SIZES = [2, 4, 6, 8];

    public function __construct(
        private readonly Clock $clock,
        private readonly TableFinder $finder,
        private readonly StayEstimator $stay,
        private readonly OpeningHours $hours,
    ) {}

    /** @return array<string, mixed> */
    public function now(): array
    {
        $tables = DiningTable::query()->get();
        $visits = Visit::query()->open()->with('tables')->get();
        $occupied = $visits->flatMap->tables;
        $open = $this->hours->isOpen($this->clock->now());
        $waits = collect(self::PARTY_SIZES)->mapWithKeys(fn (int $size) => [$size => $open ? $this->wait($size, $tables, $visits) : null]);

        return [
            'level' => $open
                ? CrowdLevel::fromOccupancy($occupied->sum('seats'), $tables->sum('seats'), $tables->count() > $occupied->count() + $tables->whereNotNull('dirty_since')->count())
                : CrowdLevel::Closed,
            'guests' => $visits->sum('party_size'),
            'seats' => $tables->sum('seats'),
            'tables' => $tables->count(),
            'tables_occupied' => $occupied->count(),
            'waits' => $waits,
        ];
    }

    /**
     * Menit sampai ada meja, dibulatkan ke 5 menit; 0 berarti langsung duduk, null berarti tidak ada meja yang cukup.
     *
     * @param  Collection<int, DiningTable>  $tables
     * @param  Collection<int, Visit>  $visits
     */
    private function wait(int $partySize, Collection $tables, Collection $visits): ?int
    {
        if ($this->finder->suggest($partySize, 1) !== []) {
            return 0;
        }
        $clean = config('restaurant.clean_minutes');
        $candidates = $tables->whereNotNull('dirty_since')->where('seats', '>=', $partySize)->map(fn () => $clean);

        foreach ($visits as $visit) {
            if ($visit->tables->sum('seats') < $partySize) {
                continue;
            }
            $elapsed = (int) $visit->seated_at->diffInMinutes($this->clock->now());
            $remaining = $visit->bill_requested_at ? 5 : max(10, $this->stay->minutes($visit->party_size) - $elapsed);
            $candidates->push($remaining + $clean);
        }
        // Meja kosong yang segera dipakai reservasi tidak dihitung, jadi bisa saja tidak ada perkiraan.
        $wait = $candidates->min();

        return $wait === null ? null : (int) (ceil($wait / 5) * 5);
    }

    /** @return list<array{hour: int, guests: int}> Rata-rata tamu per jam pada hari yang sama, empat minggu terakhir. */
    public function busyHours(): array
    {
        $zone = config('restaurant.timezone');
        $today = $this->clock->now()->setTimezone($zone)->startOfDay();

        return Cache::remember("busy-hours:{$today->toDateString()}", 600, function () use ($today, $zone): array {
            $days = collect(range(1, 4))->map(fn (int $week) => $today->subWeeks($week));
            $visits = DB::table('visits')
                ->where(function ($query) use ($days): void {
                    foreach ($days as $day) {
                        $query->orWhereBetween('seated_at', [$day->utc(), $day->endOfDay()->utc()]);
                    }
                })
                ->whereNotNull('closed_at')
                ->get(['party_size', 'seated_at', 'closed_at']);
            $hours = array_fill_keys(range($this->hours->openHour(), $this->hours->closeHour() - 1), 0);

            foreach ($visits as $visit) {
                $start = $today->parse($visit->seated_at, 'UTC')->setTimezone($zone);
                $end = $today->parse($visit->closed_at, 'UTC')->setTimezone($zone);
                foreach (array_keys($hours) as $hour) {
                    if ($start < $start->setTime($hour + 1, 0) && $end > $start->setTime($hour, 0)) {
                        $hours[$hour] += $visit->party_size;
                    }
                }
            }

            return collect($hours)->map(fn (int $total, int $hour) => ['hour' => $hour, 'guests' => (int) round($total / 4)])->values()->all();
        });
    }
}
