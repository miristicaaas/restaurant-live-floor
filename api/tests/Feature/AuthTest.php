<?php

namespace Tests\Feature;

use App\Enums\Role;
use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_user_can_log_in_and_out(): void
    {
        $user = $this->user(Role::Floor);

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Rahasia-12345'])->assertOk()->assertJsonPath('user.role', 'floor');
        $this->postJson('/api/logout')->assertOk();
        $this->assertGuest();
    }

    public function test_login_is_limited_after_five_wrong_passwords(): void
    {
        $user = $this->user();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => $user->email, 'password' => 'salah'])->assertUnprocessable();
        }
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Rahasia-12345'])->assertTooManyRequests();
    }

    public function test_deactivated_account_loses_access_immediately(): void
    {
        $user = $this->user();
        $this->actingAs($user)->getJson('/api/floor')->assertOk();
        $user->update(['is_active' => false]);

        $this->getJson('/api/floor')->assertUnauthorized();
    }

    public function test_guests_cannot_open_staff_pages(): void
    {
        foreach (['floor', 'kitchen', 'reservations', 'qr-codes'] as $path) {
            $this->getJson("/api/{$path}")->assertUnauthorized();
        }
    }

    public function test_roles_only_reach_their_own_actions(): void
    {
        $table = $this->table('A1');
        $item = $this->menuItem();
        $visit = $this->seat($table);
        $this->placeOrder($visit, $item);
        $line = $visit->items()->firstOrFail();

        $this->actingAs($this->user(Role::Kitchen));
        $this->postJson('/api/visits', ['table_ids' => [$table->id], 'party_size' => 2])->assertForbidden();
        $this->getJson('/api/qr-codes')->assertForbidden();
        $this->putJson("/api/order-items/{$line->id}", ['status' => 'served'])->assertForbidden();

        $this->actingAs($this->user(Role::Floor));
        $this->putJson("/api/order-items/{$line->id}", ['status' => 'cooking'])->assertForbidden();
        $this->putJson("/api/menu/{$item->id}", ['is_available' => false])->assertForbidden();
        $this->postJson('/api/simulation', ['running' => true, 'speed' => 30])->assertForbidden();
    }

    public function test_realtime_secret_is_never_sent_to_the_browser(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'kunci-umum', 'broadcasting.connections.reverb.secret' => 'sangat-rahasia']);

        $this->getJson('/api/session')->assertOk()->assertJsonPath('app.realtime_key', 'kunci-umum')->assertDontSee('sangat-rahasia');
    }
}
