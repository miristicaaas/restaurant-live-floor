<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\Reservation;
use App\Services\ReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ReservationTest extends TestCase
{
    private function reserve(string $time, int $partySize = 4, string $date = '2027-01-07'): TestResponse
    {
        return $this->postJson('/api/public/reservations', [
            'name' => 'Tamu Uji', 'phone' => '0812 0000 0000', 'party_size' => $partySize,
            'starts_at' => CarbonImmutable::parse("{$date} {$time}", 'Asia/Jakarta')->utc()->format('Y-m-d\TH:i:s\Z'),
        ]);
    }

    public function test_guest_reserves_and_cancels_without_an_account(): void
    {
        $this->table('A1');
        $code = $this->reserve('19:00')->assertCreated()->assertJsonPath('reservation.table', 'A1')->json('reservation.code');

        $this->getJson("/api/public/reservations/{$code}")->assertOk()->assertDontSee('0812');
        $this->postJson("/api/public/reservations/{$code}/cancel")->assertOk()->assertJsonPath('reservation.status', 'cancelled');
        $this->postJson("/api/public/reservations/{$code}/cancel")->assertConflict();
        $this->reserve('19:00')->assertCreated(); // Jamnya terbuka kembali.
    }

    public function test_one_table_is_never_reserved_twice_for_overlapping_times(): void
    {
        $this->table('A1');
        $this->reserve('19:00')->assertCreated();

        $this->reserve('19:30')->assertConflict();
        $this->reserve('18:00')->assertConflict(); // Lama duduk 70 menit melewati pukul 19.00.
        $this->reserve('20:30')->assertCreated();
    }

    public function test_database_itself_refuses_overlapping_reservations(): void
    {
        $this->table('A1');
        $this->reserve('19:00')->assertCreated();
        $copy = Reservation::query()->firstOrFail()->replicate()->fill(['code' => 'LAIN']);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('reservations_no_overlap');
        $copy->save();
    }

    public function test_smallest_table_is_used_first_then_the_next(): void
    {
        $this->table('BESAR', 8);
        $this->table('PAS', 4);

        $this->reserve('19:00')->assertJsonPath('reservation.table', 'PAS');
        $this->reserve('19:00')->assertJsonPath('reservation.table', 'BESAR');
        $this->reserve('19:00')->assertConflict();
    }

    public function test_slots_show_what_is_still_available(): void
    {
        $this->table('A1');
        $this->reserve('19:00')->assertCreated();
        $slots = collect($this->getJson('/api/public/slots?date=2027-01-07&party_size=4')->assertOk()->json('slots'))
            ->mapWithKeys(fn (array $slot) => [CarbonImmutable::parse($slot['starts_at'])->setTimezone('Asia/Jakarta')->format('H:i') => $slot['available']]);

        $this->assertSame(['10:00', '21:00'], [$slots->keys()->first(), $slots->keys()->last()]);
        $this->assertSame([true, false, false, false, true], [$slots['17:30'], $slots['18:00'], $slots['19:00'], $slots['20:00'], $slots['20:30']]);
    }

    public function test_times_outside_the_rules_are_refused(): void
    {
        $this->table('A1');

        $this->reserve('12:10', date: '2027-01-06')->assertConflict(); // Terlalu dekat.
        $this->reserve('09:30')->assertConflict();
        $this->reserve('21:30')->assertConflict();
        $this->reserve('19:15')->assertConflict();
        $this->reserve('19:00', date: '2027-03-01')->assertConflict();
        $this->reserve('19:00', partySize: 9)->assertUnprocessable();
    }

    public function test_reserved_table_is_marked_and_kept_free_for_the_guest(): void
    {
        $table = $this->table('A1');
        $this->reserve('13:00', date: '2027-01-06')->assertCreated();
        $this->actingAs($this->user(Role::Floor));

        $this->travelTo(CarbonImmutable::parse('2027-01-06 12:20', 'Asia/Jakarta'));
        $this->getJson('/api/floor')->assertJsonPath('tables.0.status', 'reserved');
        $this->getJson('/api/suggestions?party_size=2')->assertJsonPath('options', []);

        $id = Reservation::query()->value('id');
        $this->postJson("/api/reservations/{$id}/seat")->assertNoContent();
        $this->getJson('/api/floor')->assertJsonPath('tables.0.status', 'seated')->assertJsonPath('visits.0.table_codes', [$table->code]);
        $this->postJson("/api/reservations/{$id}/seat")->assertConflict();
    }

    public function test_table_is_released_when_the_guest_does_not_come(): void
    {
        $this->table('A1');
        $this->reserve('19:00')->assertCreated();

        $this->travelTo(CarbonImmutable::parse('2027-01-07 19:15', 'Asia/Jakarta'));
        $this->assertSame(0, app(ReservationService::class)->releaseNoShows());
        $this->travelTo(CarbonImmutable::parse('2027-01-07 19:21', 'Asia/Jakarta'));
        $this->app->forgetScopedInstances();
        $this->assertSame(1, app(ReservationService::class)->releaseNoShows());
        $this->assertSame(ReservationStatus::NoShow, Reservation::query()->firstOrFail()->status);
    }
}
