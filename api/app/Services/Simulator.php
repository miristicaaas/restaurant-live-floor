<?php

namespace App\Services;

use App\Enums\ItemStatus;
use App\Enums\ReservationStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Reservation;
use App\Models\Visit;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Menjalankan restoran sendirian untuk peragaan: tamu datang, memesan, makan, membayar, lalu pulang.
 *
 * Setiap langkah memakai layanan yang sama dengan tombol di layar, jadi simulasi ikut menguji aturan aslinya.
 * Kunjungan yang dibuat pengguna tidak ditutup sendiri; hanya dapur dan pelayannya yang ikut membantu.
 */
class Simulator
{
    private const int KITCHEN_CAPACITY = 14;

    /** Peluang relatif tamu datang per jam. */
    private const array ARRIVALS = [10 => 3, 11 => 7, 12 => 12, 13 => 10, 14 => 5, 15 => 4, 16 => 5, 17 => 8, 18 => 12, 19 => 13, 20 => 8, 21 => 2];

    private CarbonImmutable $now;

    public function __construct(
        private readonly Clock $clock,
        private readonly FloorService $floor,
        private readonly OrderService $orders,
        private readonly ReservationService $reservations,
        private readonly TableFinder $finder,
        private readonly OpeningHours $hours,
    ) {}

    public function tick(): void
    {
        if (! $this->clock->isRunning()) {
            return;
        }
        $this->now = $this->clock->now();
        $minutes = max(0, min(10, $this->clock->lastTick()?->diffInSeconds($this->now) / 60));
        $this->clock->ticked($this->now);

        if (! $this->hours->isOpen($this->now) && Visit::query()->open()->doesntExist()) {
            $this->skipToOpening();

            return;
        }
        foreach ([
            fn () => $this->reservations->releaseNoShows(),
            fn () => $this->cleanTables(),
            fn () => $this->cook(),
            fn () => $this->serve(),
            fn () => $this->continueVisits(),
            fn () => $this->seatReservations(),
            fn () => $this->welcomeGuests($minutes),
        ] as $step) {
            try {
                $step();
            } catch (BusinessRuleException) {
                // Pengguna lebih dulu mengubah meja yang sama; coba lagi di putaran berikutnya.
            }
        }
    }

    private function skipToOpening(): void
    {
        $opening = $this->hours->opensAt($this->now);
        $this->clock->set($opening > $this->now ? $opening : $opening->addDay(), $this->clock->speed(), true);
        DiningTable::query()->update(['dirty_since' => null]);
    }

    private function cleanTables(): void
    {
        DiningTable::query()->where('dirty_since', '<', $this->now->subMinutes(5))->get()->each(fn (DiningTable $table) => $this->floor->clean($table));
    }

    private function cook(): void
    {
        $cooking = OrderItem::query()->where('status', ItemStatus::Cooking)->with('menuItem')->get();
        foreach ($cooking as $item) {
            // Sebagian masakan lebih lambat dari rencana, supaya tanda terlambat ikut terlihat.
            $minutes = $item->menuItem->prep_minutes * (0.8 + $this->chance($item->id, 'masak') * 0.9);
            if ($item->started_at->diffInMinutes($this->now) >= $minutes) {
                $this->orders->advanceItem($item, ItemStatus::Ready);
            }
        }
        $room = self::KITCHEN_CAPACITY - $cooking->count();
        if ($room > 0) {
            OrderItem::query()->where('status', ItemStatus::Queued)->orderBy('id')->limit($room)->get()
                ->each(fn (OrderItem $item) => $this->orders->advanceItem($item, ItemStatus::Cooking));
        }
    }

    private function serve(): void
    {
        OrderItem::query()->where('status', ItemStatus::Ready)->where('ready_at', '<', $this->now->subMinutes(2))->orderBy('id')->get()
            ->each(fn (OrderItem $item) => $this->orders->advanceItem($item, ItemStatus::Served));
    }

    private function continueVisits(): void
    {
        foreach (Visit::query()->open()->where('is_simulated', true)->with('orders.items', 'items')->get() as $visit) {
            if ($visit->waiter_called_at) {
                if ($visit->waiter_called_at->diffInMinutes($this->now) > 3) {
                    $this->floor->answerCall($visit);
                }

                continue;
            }
            if ($visit->bill_requested_at) {
                if ($visit->bill_requested_at->diffInMinutes($this->now) > 3 + $this->chance($visit->id, 'bayar') * 4) {
                    $this->floor->close($visit, ['qris', 'qris', 'card', 'cash'][$visit->id % 4]);
                }

                continue;
            }
            if ($visit->orders->isEmpty()) {
                if ($visit->seated_at->diffInMinutes($this->now) > 3 + $this->chance($visit->id, 'pesan') * 5) {
                    $this->orderMeal($visit);
                }

                continue;
            }
            $servedAt = $visit->items->contains(fn (OrderItem $item) => in_array($item->status, ItemStatus::PENDING, true)) ? null : $visit->items->max('served_at');
            if (! $servedAt) {
                continue;
            }
            $eaten = $servedAt->diffInMinutes($this->now);
            if ($visit->orders->count() === 1 && $this->chance($visit->id, 'penutup') < 0.35) {
                if ($eaten > 18) {
                    $this->order($visit, $this->menu('dessert', 'drink')->shuffle()->take(min(3, $visit->party_size)));
                }
            } elseif ($eaten > 20 + $this->chance($visit->id, 'makan') * 30) {
                $this->floor->requestBill($visit);
            } elseif ($this->chance($visit->id, 'panggil') < 0.15 && $eaten > 8 && $eaten < 11) {
                $this->floor->callWaiter($visit);
            }
        }
    }

    private function orderMeal(Visit $visit): void
    {
        $mains = $this->menu('main');
        $drinks = $this->menu('drink');
        $lines = collect(range(1, $visit->party_size))->flatMap(fn () => array_filter([
            $mains->isNotEmpty() ? $mains->random() : null,
            $drinks->isNotEmpty() && random_int(1, 10) <= 8 ? $drinks->random() : null,
        ]));
        if ($visit->party_size > 2) {
            $lines = $lines->concat($this->menu('starter')->shuffle()->take(1));
        }
        $this->order($visit, $lines);
    }

    /** @param Collection<int, MenuItem> $items */
    private function order(Visit $visit, Collection $items): ?Order
    {
        if ($items->isEmpty()) {
            return null;
        }
        $lines = $items->groupBy('id')->map(fn (Collection $same, int $id) => ['menu_item_id' => $id, 'quantity' => $same->count()])->values()->all();

        return $this->orders->place($visit, $lines, (string) Str::uuid(), 'guest');
    }

    /** @return Collection<int, MenuItem> */
    private function menu(string ...$categories): Collection
    {
        return MenuItem::query()->where('is_available', true)->whereIn('category', $categories)->get();
    }

    private function seatReservations(): void
    {
        $arrived = Reservation::query()->where('status', ReservationStatus::Booked)->where('starts_at', '<=', $this->now)->orderBy('starts_at')->get();
        foreach ($arrived as $reservation) {
            if ($this->chance($reservation->id, 'datang') < 0.9) {
                $this->floor->seat([$reservation->dining_table_id], $reservation->party_size, $reservation, simulated: true);
            }
        }
    }

    private function welcomeGuests(float $minutes): void
    {
        $local = $this->now->setTimezone(config('restaurant.timezone'));
        if ($local > $this->hours->closesAt($this->now)->subMinutes(50)) {
            return;
        }
        // Rata-rata satu rombongan setiap 60 / (bobot * 1,6) menit.
        $expected = (self::ARRIVALS[$local->hour] ?? 0) * 1.6 / 60 * $minutes;
        while (mt_rand() / mt_getrandmax() < $expected) {
            $expected -= 1;
            $partySize = [1, 2, 2, 2, 2, 3, 3, 4, 4, 4, 5, 6, 7][array_rand(range(0, 12))];
            $option = $this->finder->suggest($partySize, 1)[0] ?? null;
            if ($option) {
                $this->floor->seat($option['table_ids'], $partySize, simulated: true);
            }
        }
    }

    /** Angka 0 sampai 1 yang selalu sama untuk kunjungan yang sama, sehingga keputusannya tidak berubah tiap putaran. */
    private function chance(int $id, string $topic): float
    {
        return crc32("{$topic}:{$id}") / 0xFFFFFFFF;
    }
}
