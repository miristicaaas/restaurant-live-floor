<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Order;
use App\Models\OrderItem;
use Tests\TestCase;

class OrderTest extends TestCase
{
    public function test_guest_orders_from_the_qr_code_at_the_table(): void
    {
        $table = $this->table('A1');
        $item = $this->menuItem();
        $url = "/api/table/{$table->token}";
        $body = ['client_key' => fake()->uuid(), 'items' => [['menu_item_id' => $item->id, 'quantity' => 2, 'note' => 'Tidak pedas']]];

        $this->getJson($url)->assertOk()->assertJsonPath('visit', null);
        $this->postJson("{$url}/orders", $body)->assertConflict();

        $this->seat($table);
        $this->postJson("{$url}/orders", $body)->assertOk()->assertJsonPath('visit.orders.0.items.0.note', 'Tidak pedas');
        // Ketukan kedua dengan kunci yang sama tidak membuat pesanan baru.
        $this->postJson("{$url}/orders", $body)->assertOk();
        $this->assertSame(1, Order::count());
    }

    public function test_old_guests_lose_access_once_their_visit_ends(): void
    {
        $table = $this->table('A1');
        $visit = $this->seat($table);
        $this->actingAs($this->user())->postJson("/api/visits/{$visit->id}/close")->assertOk();

        $this->getJson("/api/table/{$table->token}")->assertJsonPath('visit', null);
        $this->getJson('/api/table/token-salah')->assertNotFound();
    }

    public function test_sold_out_items_cannot_be_ordered(): void
    {
        $table = $this->table('A1');
        $item = $this->menuItem('Udon udang');
        $this->seat($table);
        $this->actingAs($this->user(Role::Kitchen))->putJson("/api/menu/{$item->id}", ['is_available' => false])->assertNoContent();

        $this->postJson("/api/table/{$table->token}/orders", ['client_key' => fake()->uuid(), 'items' => [['menu_item_id' => $item->id, 'quantity' => 1]]])
            ->assertConflict()
            ->assertJsonPath('message', 'Udon udang baru saja habis.')
            ->assertJsonPath('details.0.menu_item_id', $item->id);
        $this->assertSame(0, Order::count());
    }

    public function test_bill_keeps_the_price_from_when_it_was_ordered(): void
    {
        $table = $this->table('A1');
        $item = $this->menuItem(price: 50000);
        $this->placeOrder($this->seat($table), $item);
        $item->update(['price' => 90000]);

        $this->getJson("/api/table/{$table->token}")->assertJsonPath('visit.bill.subtotal', 50000);
    }

    public function test_kitchen_moves_items_forward_only(): void
    {
        $visit = $this->seat($this->table('A1'));
        $this->placeOrder($visit, $this->menuItem());
        $line = OrderItem::query()->firstOrFail();
        $this->actingAs($this->user(Role::Manager));

        $set = fn (string $status) => $this->putJson("/api/order-items/{$line->id}", ['status' => $status]);
        $set('served')->assertConflict();
        $set('cooking')->assertNoContent();
        $set('cooking')->assertNoContent(); // Diketuk dua kali: tidak dianggap salah.
        $set('cancelled')->assertConflict();
        $set('ready')->assertNoContent();
        $set('cooking')->assertConflict();
        $set('served')->assertNoContent();
        $this->getJson('/api/kitchen')->assertJsonPath('orders', []);
    }

    public function test_ordering_again_withdraws_the_bill_request(): void
    {
        $table = $this->table('A1');
        $item = $this->menuItem();
        $visit = $this->seat($table);
        $url = "/api/table/{$table->token}";

        $this->postJson("{$url}/bill")->assertConflict();
        $this->placeOrder($visit, $item);
        $this->assertNotNull($this->postJson("{$url}/bill")->assertOk()->json('visit.bill_requested_at'));
        $this->placeOrder($visit, $item);
        $this->getJson($url)->assertJsonPath('visit.bill_requested_at', null);
    }

    public function test_order_input_is_validated(): void
    {
        $table = $this->table('A1');
        $this->seat($table);

        $this->postJson("/api/table/{$table->token}/orders", ['client_key' => 'x', 'items' => [['menu_item_id' => 999, 'quantity' => 0]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['client_key', 'items.0.menu_item_id', 'items.0.quantity']);
    }
}
