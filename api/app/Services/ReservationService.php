<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\Visit;
use App\Support\Clock;
use App\Support\Live;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReservationService
{
    private const string EXCLUSION_VIOLATION = '23P01';

    public function __construct(
        private readonly Clock $clock,
        private readonly StayEstimator $stay,
        private readonly OpeningHours $hours,
    ) {}

    /** @return list<array{starts_at: string, available: bool}> */
    public function slots(CarbonImmutable $day, int $partySize): array
    {
        $tables = $this->tablesFor($partySize);
        $busy = $this->busyPeriods($day, $tables);
        $slots = [];

        for ($at = $this->hours->opensAt($day); $at <= $this->lastSlot($day); $at = $at->addMinutes(config('restaurant.slot_minutes'))) {
            if ($at < $this->clock->now()->addMinutes(config('restaurant.lead_minutes'))) {
                continue;
            }
            $end = $at->addMinutes($this->stay->minutes($partySize));
            $slots[] = [
                'starts_at' => $at->utc()->toIso8601ZuluString(),
                'available' => $tables->contains(fn (DiningTable $table) => $this->isFree($busy, $table->id, $at, $end)),
            ];
        }

        return $slots;
    }

    /**
     * Meja terkecil yang cukup dicoba lebih dulu. Bila meja itu direbut permintaan lain pada saat yang sama,
     * PostgreSQL menolak barisnya (23P01) dan meja berikutnya dicoba.
     *
     * Baris mejanya dikunci dulu supaya permintaan untuk meja yang sama mengantre. Tanpa kunci ini, sisipan yang
     * serentak saling menunggu di exclusion constraint dan sebagian berakhir sebagai deadlock (40P01).
     */
    public function book(string $name, string $phone, int $partySize, CarbonImmutable $startsAt): Reservation
    {
        $this->ensureBookable($startsAt);
        $endsAt = $startsAt->addMinutes($this->stay->minutes($partySize));
        $tables = $this->tablesFor($partySize);
        $busy = $this->busyPeriods($startsAt, $tables);

        foreach ($tables->filter(fn (DiningTable $table) => $this->isFree($busy, $table->id, $startsAt, $endsAt)) as $table) {
            try {
                return DB::transaction(function () use ($name, $phone, $partySize, $startsAt, $endsAt, $table): Reservation {
                    DiningTable::query()->whereKey($table->id)->lockForUpdate()->firstOrFail();
                    $reservation = Reservation::create([
                        'code' => Str::upper(Str::random(8)),
                        'name' => $name,
                        'phone' => $phone,
                        'party_size' => $partySize,
                        'dining_table_id' => $table->id,
                        'starts_at' => $startsAt->utc(),
                        'ends_at' => $endsAt->utc(),
                        'status' => ReservationStatus::Booked,
                    ]);
                    Live::changed(Live::FLOOR, Live::RESERVATIONS);

                    return $reservation->setRelation('table', $table);
                }, 3);
            } catch (QueryException $exception) {
                if ($exception->getCode() !== self::EXCLUSION_VIOLATION) {
                    throw $exception;
                }
            }
        }

        throw new BusinessRuleException('Jam itu baru saja penuh. Pilih jam lain.');
    }

    public function finish(Reservation $reservation, ReservationStatus $status): void
    {
        DB::transaction(function () use ($reservation, $status): void {
            $changed = Reservation::query()->whereKey($reservation->id)->where('status', ReservationStatus::Booked)->update(['status' => $status]);
            if (! $changed) {
                throw new BusinessRuleException('Reservasi ini sudah tidak aktif.');
            }
            Live::changed(Live::FLOOR, Live::RESERVATIONS);
        });
    }

    /** Melepas meja milik tamu yang tidak datang. */
    public function releaseNoShows(): int
    {
        return DB::transaction(function (): int {
            $released = Reservation::query()
                ->where('status', ReservationStatus::Booked)
                ->where('starts_at', '<', $this->clock->now()->subMinutes(config('restaurant.no_show_minutes')))
                ->update(['status' => ReservationStatus::NoShow]);
            if ($released > 0) {
                Live::changed(Live::FLOOR, Live::RESERVATIONS);
            }

            return $released;
        });
    }

    private function ensureBookable(CarbonImmutable $at): void
    {
        $now = $this->clock->now();
        $minutes = $this->hours->opensAt($at)->diffInMinutes($at);

        if ($at < $now->addMinutes(config('restaurant.lead_minutes'))) {
            throw new BusinessRuleException('Jam itu sudah terlalu dekat. Pilih jam lain atau langsung datang.');
        }
        if ($at > $now->addDays(config('restaurant.max_days_ahead') + 1)) {
            throw new BusinessRuleException('Reservasi paling jauh '.config('restaurant.max_days_ahead').' hari ke depan.');
        }
        if ($minutes < 0 || $at > $this->lastSlot($at) || fmod($minutes, config('restaurant.slot_minutes')) !== 0.0) {
            throw new BusinessRuleException('Jam itu tidak tersedia untuk reservasi.');
        }
    }

    private function lastSlot(CarbonImmutable $day): CarbonImmutable
    {
        return $this->hours->closesAt($day)->subMinutes(config('restaurant.last_slot_before_close'));
    }

    /** @return Collection<int, DiningTable> */
    private function tablesFor(int $partySize): Collection
    {
        return DiningTable::query()->where('seats', '>=', $partySize)->orderBy('seats')->orderBy('id')->get();
    }

    /**
     * Reservasi lain dan tamu yang sedang duduk sampai perkiraan selesainya.
     *
     * @param  Collection<int, DiningTable>  $tables
     * @return Collection<int, array{table: int, from: CarbonImmutable, to: CarbonImmutable}>
     */
    private function busyPeriods(CarbonImmutable $day, Collection $tables): Collection
    {
        $reserved = Reservation::query()
            ->whereIn('dining_table_id', $tables->modelKeys())
            ->whereIn('status', [ReservationStatus::Booked, ReservationStatus::Seated])
            ->where('starts_at', '<=', $this->hours->closesAt($day)->utc())
            ->where('ends_at', '>=', $this->hours->opensAt($day)->utc())
            ->get()
            ->map(fn (Reservation $item) => ['table' => $item->dining_table_id, 'from' => $item->starts_at, 'to' => $item->ends_at]);

        $seated = Visit::query()->open()->with('tables')->get()->flatMap(fn (Visit $visit) => $visit->tables->map(fn (DiningTable $table) => [
            'table' => $table->id,
            'from' => $visit->seated_at,
            'to' => $visit->seated_at->addMinutes($this->stay->minutes($visit->party_size))->max($this->clock->now()->addMinutes(15)),
        ]));

        return $reserved->concat($seated);
    }

    /** @param Collection<int, array{table: int, from: CarbonImmutable, to: CarbonImmutable}> $busy */
    private function isFree(Collection $busy, int $tableId, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        return ! $busy->contains(fn (array $period) => $period['table'] === $tableId && $period['from'] < $to && $period['to'] > $from);
    }
}
