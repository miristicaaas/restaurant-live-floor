<?php

namespace App\Services;

use App\Support\Clock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Perkiraan lama duduk dari riwayat 30 hari, dikelompokkan menurut jumlah tamu. */
class StayEstimator
{
    private const int MINIMUM_SAMPLES = 20;

    public function __construct(private readonly Clock $clock) {}

    public function minutes(int $partySize): int
    {
        $upTo = $this->bucket($partySize);

        return $this->averages()[$upTo] ?? config('restaurant.stay_minutes')[$upTo];
    }

    private function bucket(int $partySize): int
    {
        foreach (array_keys(config('restaurant.stay_minutes')) as $upTo) {
            if ($partySize <= $upTo) {
                return $upTo;
            }
        }

        return array_key_last(config('restaurant.stay_minutes'));
    }

    /** @return array<int, int> */
    private function averages(): array
    {
        return Cache::remember('stay-averages', 60, fn () => DB::table('visits')
            ->selectRaw('CASE WHEN party_size <= 2 THEN 2 WHEN party_size <= 4 THEN 4 ELSE 99 END AS bucket')
            ->selectRaw('ROUND(AVG(EXTRACT(EPOCH FROM closed_at - seated_at)) / 60) AS minutes')
            ->where('total', '>', 0)
            ->where('closed_at', '>=', $this->clock->now()->subDays(30))
            ->groupBy('bucket')
            ->havingRaw('COUNT(*) >= ?', [self::MINIMUM_SAMPLES])
            ->pluck('minutes', 'bucket')
            ->map(fn ($minutes) => (int) $minutes)
            ->all());
    }
}
