<?php

namespace Tests\Feature;

use App\Enums\ItemStatus;
use App\Enums\Role;
use App\Events\RestaurantChanged;
use App\Models\DiningTable;
use App\Models\Visit;
use App\Services\OrderService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class FloorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->user(Role::Floor));
    }

    private function statusOf(DiningTable $table): string
    {
        return collect($this->getJson('/api/floor')->assertOk()->json('tables'))->firstWhere('id', $table->id)['status'];
    }

    public function test_table_status_follows_the_guests_from_arrival_to_cleaning(): void
    {
        $table = $this->table('A1');
        $item = $this->menuItem();
        $this->assertSame('free', $this->statusOf($table));

        $id = $this->postJson('/api/visits', ['table_ids' => [$table->id], 'party_size' => 3])->assertCreated()->json('visit_id');
        $this->assertSame('seated', $this->statusOf($table));

        $this->postJson("/api/visits/{$id}/orders", ['client_key' => fake()->uuid(), 'items' => [['menu_item_id' => $item->id, 'quantity' => 2]]])->assertNoContent();
        $this->assertSame('waiting', $this->statusOf($table));
        $this->postJson("/api/visits/{$id}/close", ['payment_method' => 'cash'])->assertConflict()->assertJsonPath('message', 'Masih ada 2 pesanan yang belum diantar.');

        $order = Visit::findOrFail($id)->orders()->firstOrFail();
        app(OrderService::class)->advanceOrder($order, ItemStatus::Ready);
        $this->putJson("/api/orders/{$order->id}", ['status' => 'served'])->assertNoContent();
        $this->assertSame('eating', $this->statusOf($table));

        $this->postJson("/api/visits/{$id}/bill")->assertNoContent();
        $this->assertSame('bill', $this->statusOf($table));

        // 100.000 + layanan 5% + pajak 10% dari keduanya.
        $this->postJson("/api/visits/{$id}/close")->assertConflict();
        $this->postJson("/api/visits/{$id}/close", ['payment_method' => 'qris'])->assertOk()->assertJsonPath('total', 115500);
        $this->assertSame('dirty', $this->statusOf($table));

        $this->postJson("/api/tables/{$table->id}/clean")->assertNoContent();
        $this->assertSame('free', $this->statusOf($table));
    }

    public function test_occupied_dirty_or_small_tables_are_refused(): void
    {
        $taken = $this->table('A1');
        $dirty = $this->table('A2', 4, ['dirty_since' => now()]);
        $small = $this->table('A3', 2);
        $this->seat($taken);

        $seat = fn (DiningTable $table) => $this->postJson('/api/visits', ['table_ids' => [$table->id], 'party_size' => 4]);
        $seat($taken)->assertConflict()->assertJsonPath('message', 'Meja A1 sedang dipakai.');
        $seat($dirty)->assertConflict()->assertJsonPath('message', 'Meja A2 belum dibersihkan.');
        $seat($small)->assertConflict();
        $this->assertSame(1, Visit::count());
    }

    public function test_database_itself_refuses_two_open_visits_on_one_table(): void
    {
        $table = $this->table('A1');
        $this->seat($table);
        $other = Visit::create(['party_size' => 2, 'seated_at' => now()]);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('visit_tables')->insert(['visit_id' => $other->id, 'dining_table_id' => $table->id]);
    }

    public function test_moving_guests_takes_their_orders_along(): void
    {
        [$from, $to] = [$this->table('A1'), $this->table('A2')];
        $visit = $this->seat($from);
        $this->placeOrder($visit, $this->menuItem());

        $this->postJson("/api/visits/{$visit->id}/move", ['table_id' => $to->id])->assertNoContent();

        $this->assertSame('dirty', $this->statusOf($from));
        $this->assertSame('waiting', $this->statusOf($to));
    }

    public function test_tables_can_be_merged_and_split(): void
    {
        [$a, $b] = [$this->table('A1', 2), $this->table('A2', 2)];
        $visit = $this->seat($a);

        $this->postJson("/api/visits/{$visit->id}/merge", ['table_id' => $b->id])->assertNoContent();
        $this->getJson('/api/floor')->assertJsonPath('visits.0.table_codes', ['A1', 'A2'])->assertJsonPath('visits.0.seats', 4);

        $this->postJson("/api/visits/{$visit->id}/split", ['table_id' => $a->id])->assertNoContent();
        $this->assertSame('free', $this->statusOf($a));
        $this->postJson("/api/visits/{$visit->id}/split", ['table_id' => $b->id])->assertConflict();
    }

    public function test_leaving_without_ordering_keeps_the_table_clean(): void
    {
        $table = $this->table('A1');
        $visit = $this->seat($table);

        $this->postJson("/api/visits/{$visit->id}/close")->assertOk()->assertJsonPath('total', 0);
        $this->assertSame('free', $this->statusOf($table));
    }

    public function test_suggestion_prefers_the_tightest_fit_then_offers_neighbours(): void
    {
        $this->table('BESAR', 8);
        $this->table('PAS', 4);
        $this->table('KECIL', 2);
        $this->getJson('/api/suggestions?party_size=3')->assertJsonPath('options.0.codes', ['PAS'])->assertJsonPath('options.0.spare', 1);

        DiningTable::query()->where('code', 'BESAR')->delete();
        $this->table('JAUH', 8, ['dirty_since' => now()]);
        $this->getJson('/api/suggestions?party_size=6')->assertJsonPath('options.0.codes', ['PAS', 'KECIL']);
        $this->getJson('/api/suggestions?party_size=7')->assertJsonPath('options', []);
    }

    public function test_every_change_notifies_open_screens_without_guest_data(): void
    {
        Event::fake([RestaurantChanged::class]);
        $visit = $this->seat($this->table('A1'));
        $this->placeOrder($visit, $this->menuItem());

        Event::assertDispatched(RestaurantChanged::class, fn (RestaurantChanged $event) => $event->topics === ['floor', 'kitchen'] && array_keys(get_object_vars($event)) === ['topics']);
    }
}
