<?php

namespace App\Services;

use App\Enums\ItemStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Visit;
use App\Support\Clock;
use App\Support\Live;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(private readonly Clock $clock) {}

    /** @param list<array{menu_item_id: int, quantity: int, note?: string|null}> $lines */
    public function place(Visit $visit, array $lines, string $clientKey, string $source): Order
    {
        return DB::transaction(function () use ($visit, $lines, $clientKey, $source): Order {
            // Kunci kunjungan membuat dua ketukan dari meja yang sama diproses bergantian.
            $visit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
            $existing = Order::query()->where('client_key', $clientKey)->first();
            if ($existing?->visit_id === $visit->id) {
                return $existing;
            }
            if ($existing || $visit->closed_at) {
                throw new BusinessRuleException('Kunjungan ini sudah selesai.');
            }

            $menu = MenuItem::query()->whereKey(array_column($lines, 'menu_item_id'))->orderBy('id')->sharedLock()->get()->keyBy('id');
            $soldOut = $menu->where('is_available', false);
            if ($soldOut->isNotEmpty()) {
                throw new BusinessRuleException(
                    $soldOut->pluck('name')->join(', ', ' dan ').' baru saja habis.',
                    $soldOut->map(fn (MenuItem $item) => ['menu_item_id' => $item->id])->values()->all(),
                );
            }

            $order = $visit->orders()->create(['client_key' => $clientKey, 'source' => $source, 'placed_at' => $this->clock->now()]);
            foreach ($lines as $line) {
                $item = $menu[$line['menu_item_id']];
                $order->items()->create([
                    'menu_item_id' => $item->id,
                    'name' => $item->name,
                    'price' => $item->price,
                    'quantity' => $line['quantity'],
                    'note' => $line['note'] ?? null,
                    'status' => ItemStatus::Queued,
                ]);
            }
            $visit->update(['bill_requested_at' => null]); // Memesan lagi berarti belum jadi membayar.
            Live::changed(Live::FLOOR, Live::KITCHEN);

            return $order;
        });
    }

    /** Memindahkan satu menu ke status berikutnya. Mengulang status yang sama tidak dianggap salah. */
    public function advanceItem(OrderItem $item, ItemStatus $to): void
    {
        DB::transaction(function () use ($item, $to): void {
            $item = OrderItem::query()->lockForUpdate()->findOrFail($item->id);
            if ($item->status === $to) {
                return;
            }
            if (! in_array($item->status, $to->allowedFrom(), true)) {
                throw new BusinessRuleException("{$item->name} sudah berubah status. Muat ulang untuk melihat keadaan terbaru.");
            }
            $this->apply(collect([$item]), $to);
        });
    }

    /** Memindahkan semua menu dalam satu pesanan yang memang boleh berpindah ke status tujuan. */
    public function advanceOrder(Order $order, ItemStatus $to): void
    {
        DB::transaction(function () use ($order, $to): void {
            $items = $order->items()->whereIn('status', $to->allowedFrom())->lockForUpdate()->get();
            $this->apply($items, $to);
        });
    }

    public function setAvailability(MenuItem $item, bool $available): void
    {
        DB::transaction(function () use ($item, $available): void {
            $item->update(['is_available' => $available]);
            Live::changed(Live::MENU);
        });
    }

    /** @param Collection<int, OrderItem> $items */
    private function apply(Collection $items, ItemStatus $to): void
    {
        if ($items->isEmpty()) {
            return;
        }
        $now = $this->clock->now();
        foreach ($items as $item) {
            $item->status = $to;
            match ($to) {
                ItemStatus::Cooking => $item->started_at = $now,
                ItemStatus::Ready => $item->fill(['started_at' => $item->started_at ?? $now, 'ready_at' => $now]),
                ItemStatus::Served => $item->served_at = $now,
                default => null,
            };
            $item->save();
        }
        Live::changed(Live::FLOOR, Live::KITCHEN);
    }
}
