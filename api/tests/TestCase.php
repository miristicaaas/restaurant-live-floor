<?php

namespace Tests;

use App\Enums\Role;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\User;
use App\Models\Visit;
use App\Services\FloorService;
use App\Services\OrderService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Rabu, 6 Januari 2027 pukul 12.00 di Jakarta: jam buka dan jauh dari pergantian hari.
        $this->travelTo(CarbonImmutable::parse('2027-01-06 12:00', 'Asia/Jakarta'));
    }

    protected function user(Role $role = Role::Manager): User
    {
        return User::factory()->role($role)->create()->refresh();
    }

    /** @param array<string, mixed> $attributes */
    protected function table(string $code, int $seats = 4, array $attributes = []): DiningTable
    {
        return DiningTable::create([
            'code' => $code, 'area' => 'Dalam', 'seats' => $seats, 'shape' => 'square',
            'x' => 100, 'y' => 100, 'width' => 80, 'height' => 80, 'token' => Str::random(40), ...$attributes,
        ]);
    }

    /** @param array<string, mixed> $attributes */
    protected function menuItem(string $name = 'Mi kuah', int $price = 50000, array $attributes = []): MenuItem
    {
        return MenuItem::create([
            'name' => $name, 'category' => 'main', 'description' => '-', 'price' => $price,
            'prep_minutes' => 10, 'photo' => '/menu/x.webp', 'position' => 1, ...$attributes,
        ]);
    }

    protected function seat(DiningTable $table, int $partySize = 2): Visit
    {
        return app(FloorService::class)->seat([$table->id], $partySize);
    }

    protected function placeOrder(Visit $visit, MenuItem $item, int $quantity = 1): void
    {
        app(OrderService::class)->place($visit, [['menu_item_id' => $item->id, 'quantity' => $quantity]], (string) Str::uuid(), 'staff');
    }
}
