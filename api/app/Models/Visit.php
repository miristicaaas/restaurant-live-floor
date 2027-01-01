<?php

namespace App\Models;

use App\Enums\ItemStatus;
use App\Enums\TableStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/** Satu rombongan tamu, sejak duduk sampai membayar. */
class Visit extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'seated_at' => 'immutable_datetime',
            'waiter_called_at' => 'immutable_datetime',
            'bill_requested_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'is_simulated' => 'boolean',
        ];
    }

    /** Hanya meja yang sedang dipakai; meja yang sudah ditinggalkan tidak ikut. */
    public function tables(): BelongsToMany
    {
        return $this->belongsToMany(DiningTable::class, 'visit_tables')
            ->wherePivotNull('released_at')
            ->orderBy('dining_tables.id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->orderBy('id');
    }

    public function items(): HasManyThrough
    {
        return $this->hasManyThrough(OrderItem::class, Order::class)->orderBy('order_items.id');
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('closed_at');
    }

    public function status(): TableStatus
    {
        $items = $this->items->where('status', '!==', ItemStatus::Cancelled);

        return match (true) {
            $this->bill_requested_at !== null => TableStatus::Bill,
            $items->isEmpty() => TableStatus::Seated,
            $items->contains(fn (OrderItem $item) => in_array($item->status, ItemStatus::PENDING, true)) => TableStatus::Waiting,
            default => TableStatus::Eating,
        };
    }

    /** @return array{subtotal: int, service: int, tax: int, total: int} */
    public function bill(): array
    {
        $subtotal = (int) $this->items->where('status', '!==', ItemStatus::Cancelled)->sum(fn (OrderItem $item) => $item->price * $item->quantity);
        $service = (int) round($subtotal * config('restaurant.service_percent') / 100);
        $tax = (int) round(($subtotal + $service) * config('restaurant.tax_percent') / 100);

        return ['subtotal' => $subtotal, 'service' => $service, 'tax' => $tax, 'total' => $subtotal + $service + $tax];
    }
}
