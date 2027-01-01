<?php

namespace App\Services;

use App\Enums\ItemStatus;
use App\Enums\ReservationStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\DiningTable;
use App\Models\OrderItem;
use App\Models\Reservation;
use App\Models\Visit;
use App\Support\Clock;
use App\Support\Live;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Semua perubahan pada meja dan kunjungan lewat kelas ini. */
class FloorService
{
    public function __construct(private readonly Clock $clock) {}

    /** @param list<int> $tableIds */
    public function seat(array $tableIds, int $partySize, ?Reservation $reservation = null, bool $simulated = false): Visit
    {
        return $this->change(function () use ($tableIds, $partySize, $reservation, $simulated): Visit {
            if ($reservation) {
                $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
                if ($reservation->status !== ReservationStatus::Booked) {
                    throw new BusinessRuleException('Reservasi ini sudah tidak aktif.');
                }
            }
            $tables = $this->lockFreeTables($tableIds);
            $this->ensureEnoughSeats($tables, $partySize);

            $visit = Visit::create(['party_size' => $partySize, 'seated_at' => $this->clock->now(), 'is_simulated' => $simulated]);
            $visit->tables()->attach($tables->modelKeys());
            $reservation?->update(['status' => ReservationStatus::Seated, 'visit_id' => $visit->id]);

            return $visit;
        });
    }

    /** Memindahkan seluruh rombongan ke satu meja lain beserta pesanannya. */
    public function move(Visit $visit, int $tableId): void
    {
        $this->change(function () use ($visit, $tableId): void {
            $visit = $this->lockOpenVisit($visit);
            $target = $this->lockFreeTables([$tableId]);
            $this->ensureEnoughSeats($target, $visit->party_size);
            $this->release($visit, $visit->tables);
            $visit->tables()->attach($target->modelKeys());
        });
    }

    /** Menambahkan meja kosong ke kunjungan yang sedang berjalan. */
    public function merge(Visit $visit, int $tableId): void
    {
        $this->change(function () use ($visit, $tableId): void {
            $visit = $this->lockOpenVisit($visit);
            $visit->tables()->attach($this->lockFreeTables([$tableId])->modelKeys());
        });
    }

    /** Melepas satu meja dari gabungan. */
    public function split(Visit $visit, int $tableId): void
    {
        $this->change(function () use ($visit, $tableId): void {
            $visit = $this->lockOpenVisit($visit);
            [$released, $kept] = $visit->tables->partition('id', $tableId);
            if ($released->isEmpty() || $kept->isEmpty()) {
                throw new BusinessRuleException('Kunjungan harus tetap memiliki minimal satu meja.');
            }
            $this->ensureEnoughSeats($kept, $visit->party_size);
            $this->release($visit, $released);
        });
    }

    public function callWaiter(Visit $visit): void
    {
        $this->change(fn () => $this->lockOpenVisit($visit)->update(['waiter_called_at' => $this->clock->now()]));
    }

    public function answerCall(Visit $visit): void
    {
        $this->change(fn () => $this->lockOpenVisit($visit)->update(['waiter_called_at' => null]));
    }

    public function requestBill(Visit $visit): void
    {
        $this->change(function () use ($visit): void {
            $visit = $this->lockOpenVisit($visit);
            if ($visit->bill()['subtotal'] === 0) {
                throw new BusinessRuleException('Belum ada pesanan untuk dibayar.');
            }
            $visit->update(['bill_requested_at' => $visit->bill_requested_at ?? $this->clock->now()]);
        });
    }

    /** Membayar dan mengosongkan meja. Tanpa pesanan, kunjungan ditutup sebagai batal dan meja tetap bersih. */
    public function close(Visit $visit, ?string $paymentMethod): Visit
    {
        return $this->change(function () use ($visit, $paymentMethod): Visit {
            $visit = $this->lockOpenVisit($visit);
            $pending = $visit->items->filter(fn (OrderItem $item) => in_array($item->status, ItemStatus::PENDING, true));
            if ($pending->isNotEmpty()) {
                throw new BusinessRuleException("Masih ada {$pending->sum('quantity')} pesanan yang belum diantar.");
            }
            $bill = $visit->bill();
            if ($bill['total'] > 0 && $paymentMethod === null) {
                throw new BusinessRuleException('Pilih cara pembayaran.');
            }
            $this->release($visit, $visit->tables);
            $visit->update([...$bill, 'payment_method' => $bill['total'] > 0 ? $paymentMethod : null, 'closed_at' => $this->clock->now(), 'waiter_called_at' => null]);
            Reservation::query()->where('visit_id', $visit->id)->update(['status' => ReservationStatus::Completed]);

            return $visit;
        });
    }

    public function clean(DiningTable $table): void
    {
        $this->change(fn () => $table->update(['dirty_since' => null]));
    }

    /**
     * Kunci diambil dalam urutan id yang tetap, sehingga dua permintaan tidak bisa saling menunggu selamanya.
     *
     * @param  list<int>  $ids
     * @return Collection<int, DiningTable>
     */
    private function lockFreeTables(array $ids): Collection
    {
        $tables = DiningTable::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
        $taken = DB::table('visit_tables')->whereIn('dining_table_id', $ids)->whereNull('released_at')->pluck('dining_table_id');

        foreach ($tables as $table) {
            if ($taken->contains($table->id)) {
                throw new BusinessRuleException("Meja {$table->code} sedang dipakai.");
            }
            if ($table->dirty_since) {
                throw new BusinessRuleException("Meja {$table->code} belum dibersihkan.");
            }
        }

        return $tables;
    }

    private function lockOpenVisit(Visit $visit): Visit
    {
        $visit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
        if ($visit->closed_at) {
            throw new BusinessRuleException('Kunjungan ini sudah selesai.');
        }

        return $visit->load('tables', 'items');
    }

    /** @param Collection<int, DiningTable> $tables */
    private function release(Visit $visit, Collection $tables): void
    {
        $now = $this->clock->now();
        DB::table('visit_tables')
            ->where('visit_id', $visit->id)
            ->whereIn('dining_table_id', $tables->pluck('id'))
            ->whereNull('released_at')
            ->update(['released_at' => $now]);
        if ($visit->items->isNotEmpty()) {
            DiningTable::query()->whereKey($tables->pluck('id'))->update(['dirty_since' => $now]);
        }
    }

    /** @param Collection<int, DiningTable> $tables */
    private function ensureEnoughSeats(Collection $tables, int $partySize): void
    {
        if ($tables->sum('seats') < $partySize) {
            throw new BusinessRuleException("Kursi tidak cukup untuk {$partySize} tamu. Pilih meja yang lebih besar atau gabungkan dua meja.");
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $action
     * @return T
     */
    private function change(Closure $action): mixed
    {
        try {
            return DB::transaction(function () use ($action): mixed {
                $result = $action();
                Live::changed(Live::FLOOR);

                return $result;
            });
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleException('Meja baru saja dipakai tamu lain.');
        }
    }
}
