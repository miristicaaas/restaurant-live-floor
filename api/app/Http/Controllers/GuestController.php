<?php

namespace App\Http\Controllers;

use App\Exceptions\BusinessRuleException;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Visit;
use App\Services\FloorService;
use App\Services\OrderService;
use App\Support\Clock;
use App\Support\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Dibuka tamu lewat kode QR di meja. Token QR hanya memberi akses ke kunjungan yang sedang berjalan di meja itu. */
class GuestController extends Controller
{
    public function __construct(private readonly Clock $clock, private readonly FloorService $floor) {}

    public function show(string $token): JsonResponse
    {
        $table = $this->table($token);
        $visit = $this->visit($table);

        return response()->json([
            'clock' => $this->clock->state(),
            'table' => $table->only(['code', 'area']),
            'menu' => Present::menu(MenuItem::query()->orderBy('position')->get()),
            'visit' => $visit ? Present::visit($visit->load('orders.items', 'items', 'tables')) : null,
        ]);
    }

    public function order(Request $request, string $token, OrderService $orders): JsonResponse
    {
        $data = $request->validate(StaffController::orderRules());
        $orders->place($this->visitOrFail($token), $data['items'], $data['client_key'], 'guest');

        return $this->show($token);
    }

    public function call(string $token): JsonResponse
    {
        $this->floor->callWaiter($this->visitOrFail($token));

        return $this->show($token);
    }

    public function bill(string $token): JsonResponse
    {
        $this->floor->requestBill($this->visitOrFail($token));

        return $this->show($token);
    }

    private function table(string $token): DiningTable
    {
        return DiningTable::query()->where('token', $token)->firstOrFail();
    }

    private function visit(DiningTable $table): ?Visit
    {
        return Visit::query()->open()->whereHas('tables', fn ($query) => $query->whereKey($table->id))->first();
    }

    private function visitOrFail(string $token): Visit
    {
        return $this->visit($this->table($token)) ?? throw new BusinessRuleException('Meja ini belum dibuka. Panggil pelayan untuk mulai memesan.');
    }
}
