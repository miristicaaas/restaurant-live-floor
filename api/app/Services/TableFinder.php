<?php

namespace App\Services;

use App\Models\DiningTable;
use App\Models\Reservation;
use App\Support\Clock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Mencari meja kosong yang paling pas: kursi tersisa paling sedikit, lalu gabungan dua meja berdekatan. */
class TableFinder
{
    private const int NEARBY = 240; // Jarak titik tengah, dalam satuan denah.

    public function __construct(private readonly Clock $clock, private readonly StayEstimator $stay) {}

    /** @return Collection<int, DiningTable> Meja kosong, bersih, dan belum dipesan selama tamu diperkirakan duduk. */
    public function free(int $partySize): Collection
    {
        $until = $this->clock->now()->addMinutes($this->stay->minutes($partySize));

        return DiningTable::query()
            ->whereNull('dirty_since')
            ->whereNotIn('id', DB::table('visit_tables')->whereNull('released_at')->select('dining_table_id'))
            ->whereNotIn('id', Reservation::query()
                ->where('status', 'booked')
                ->where('starts_at', '<', $until)
                ->where('ends_at', '>', $this->clock->now())
                ->select('dining_table_id'))
            ->orderBy('id')
            ->get();
    }

    /** @return list<array{table_ids: list<int>, codes: list<string>, seats: int, spare: int}> */
    public function suggest(int $partySize, int $limit = 3): array
    {
        return self::rank($this->free($partySize), $partySize, $limit);
    }

    /**
     * @param  Collection<int, DiningTable>  $tables
     * @return list<array{table_ids: list<int>, codes: list<string>, seats: int, spare: int}>
     */
    public static function rank(Collection $tables, int $partySize, int $limit = 3): array
    {
        $options = $tables->map(fn (DiningTable $table) => [$table]);
        if ($options->every(fn (array $group) => $group[0]->seats < $partySize)) {
            // Menggabung meja hanya ditawarkan bila tidak ada satu meja pun yang cukup.
            $options = $tables->values()->flatMap(fn (DiningTable $a, int $index) => $tables->values()->slice($index + 1)
                ->filter(fn (DiningTable $b) => $a->area === $b->area && hypot($a->x - $b->x, $a->y - $b->y) <= self::NEARBY)
                ->map(fn (DiningTable $b) => [$a, $b]));
        }

        return $options
            ->map(fn (array $group) => [
                'table_ids' => array_column($group, 'id'),
                'codes' => array_column($group, 'code'),
                'seats' => array_sum(array_column($group, 'seats')),
                'spare' => array_sum(array_column($group, 'seats')) - $partySize,
            ])
            ->filter(fn (array $option) => $option['spare'] >= 0)
            ->sortBy('spare')
            ->take($limit)
            ->values()
            ->all();
    }
}
