<?php

namespace App\Http\Controllers;

use App\Enums\ReservationStatus;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\Visit;
use App\Services\CrowdMeter;
use App\Services\ReservationService;
use App\Support\Clock;
use App\Support\Present;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Halaman untuk calon tamu. Tidak ada nama, pesanan, atau tagihan siapa pun di sini. */
class PublicController extends Controller
{
    public function status(Clock $clock, CrowdMeter $crowd): JsonResponse
    {
        $occupied = Visit::query()->open()->with('tables')->get()->flatMap->tables->pluck('id');

        return response()->json([
            'clock' => $clock->state(),
            'open' => config('restaurant.open'),
            'close' => config('restaurant.close'),
            'crowd' => $crowd->now(),
            'busy_hours' => $crowd->busyHours(),
            'tables' => DiningTable::query()->orderBy('id')->get()->map(fn (DiningTable $table) => [
                ...Present::shape($table),
                'occupied' => $occupied->contains($table->id),
            ]),
        ]);
    }

    public function menu(): JsonResponse
    {
        return response()->json(['menu' => Present::menu(MenuItem::query()->orderBy('position')->get())]);
    }

    public function slots(Request $request, ReservationService $reservations): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'party_size' => $this->partySizeRules(),
        ]);
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $data['date'], config('restaurant.timezone'));

        return response()->json(['slots' => $reservations->slots($day, (int) $data['party_size'])]);
    }

    public function reserve(Request $request, ReservationService $reservations): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9][0-9 \-]{7,17}$/'],
            'party_size' => $this->partySizeRules(),
            'starts_at' => ['required', Rule::date()->format('Y-m-d\TH:i:s\Z')],
        ]);
        $reservation = $reservations->book($data['name'], $data['phone'], (int) $data['party_size'], CarbonImmutable::parse($data['starts_at']));

        return response()->json(['reservation' => $this->present($reservation)], 201);
    }

    public function showReservation(string $code): JsonResponse
    {
        return response()->json(['reservation' => $this->present($this->findReservation($code))]);
    }

    public function cancelReservation(string $code, ReservationService $reservations): JsonResponse
    {
        $reservation = $this->findReservation($code);
        $reservations->finish($reservation, ReservationStatus::Cancelled);

        return response()->json(['reservation' => $this->present($reservation->refresh()->load('table'))]);
    }

    private function findReservation(string $code): Reservation
    {
        return Reservation::query()->with('table')->where('code', $code)->firstOrFail();
    }

    /** @return array<string, mixed> Tanpa nomor telepon, karena kode reservasi bisa saja terlihat orang lain. */
    private function present(Reservation $reservation): array
    {
        return [
            ...$reservation->only(['code', 'name', 'party_size', 'status']),
            'starts_at' => Present::time($reservation->starts_at),
            'table' => $reservation->table->code,
            'area' => $reservation->table->area,
        ];
    }

    /** @return list<mixed> */
    private function partySizeRules(): array
    {
        return ['required', 'integer', 'between:1,'.(DiningTable::query()->max('seats') ?? 1)];
    }
}
