<?php

namespace App\Support;

use App\Enums\ItemStatus;
use App\Enums\TableStatus;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Reservation;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Bentuk JSON yang dikirim ke aplikasi web. */
class Present
{
    public static function time(?CarbonImmutable $time): ?string
    {
        return $time?->utc()->toIso8601ZuluString();
    }

    /** @return array<string, mixed> */
    public static function table(DiningTable $table, ?Visit $visit, ?Reservation $next, CarbonImmutable $now): array
    {
        $reservedSoon = $next && $next->starts_at <= $now->addMinutes(config('restaurant.reserved_soon_minutes'));

        return [
            ...self::shape($table),
            'status' => match (true) {
                $visit !== null => $visit->status(),
                $table->dirty_since !== null => TableStatus::Dirty,
                $reservedSoon => TableStatus::Reserved,
                default => TableStatus::Free,
            },
            'dirty_since' => self::time($table->dirty_since),
            'visit_id' => $visit?->id,
            'next_reservation' => $next ? self::reservation($next) : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function shape(DiningTable $table): array
    {
        return $table->only(['id', 'code', 'area', 'seats', 'shape', 'x', 'y', 'width', 'height']);
    }

    /** @return array<string, mixed> */
    public static function visit(Visit $visit): array
    {
        $pending = $visit->orders->filter(fn (Order $order) => $order->items->contains(fn (OrderItem $item) => in_array($item->status, ItemStatus::PENDING, true)));

        return [
            'id' => $visit->id,
            'status' => $visit->status(),
            'table_ids' => $visit->tables->modelKeys(),
            'table_codes' => $visit->tables->pluck('code')->all(),
            'seats' => $visit->tables->sum('seats'),
            'party_size' => $visit->party_size,
            'seated_at' => self::time($visit->seated_at),
            'waiting_since' => self::time($pending->first()?->placed_at),
            'waiter_called_at' => self::time($visit->waiter_called_at),
            'bill_requested_at' => self::time($visit->bill_requested_at),
            'bill' => $visit->bill(),
            'orders' => $visit->orders->map(fn (Order $order) => self::order($order))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function order(Order $order): array
    {
        return [
            'id' => $order->id,
            'source' => $order->source,
            'placed_at' => self::time($order->placed_at),
            'items' => $order->items->map(fn (OrderItem $item) => [
                ...$item->only(['id', 'menu_item_id', 'name', 'price', 'quantity', 'note', 'status']),
                'started_at' => self::time($item->started_at),
                'ready_at' => self::time($item->ready_at),
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function reservation(Reservation $reservation): array
    {
        return [
            ...$reservation->only(['id', 'code', 'name', 'phone', 'party_size', 'status', 'dining_table_id']),
            'starts_at' => self::time($reservation->starts_at),
            'ends_at' => self::time($reservation->ends_at),
        ];
    }

    /**
     * @param  Collection<int, MenuItem>  $items
     * @return list<array<string, mixed>>
     */
    public static function menu(Collection $items): array
    {
        return $items->map(fn (MenuItem $item) => $item->only(['id', 'name', 'category', 'description', 'price', 'prep_minutes', 'photo', 'is_available']))->values()->all();
    }
}
