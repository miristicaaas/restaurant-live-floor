<?php

namespace App\Http\Controllers;

use App\Enums\ItemStatus;
use App\Enums\ReservationStatus;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Reservation;
use App\Models\Visit;
use App\Services\CrowdMeter;
use App\Services\FloorService;
use App\Services\OrderService;
use App\Services\ReservationService;
use App\Services\TableFinder;
use App\Support\Clock;
use App\Support\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class StaffController extends Controller
{
    public function __construct(private readonly Clock $clock) {}

    /** Seluruh keadaan restoran dalam satu jawaban, supaya denah tidak pernah menampilkan dua waktu yang berbeda. */
    public function floor(CrowdMeter $crowd): JsonResponse
    {
        $now = $this->clock->now();
        $visits = Visit::query()->open()->with('tables', 'orders.items', 'items')->orderBy('seated_at')->get();
        $visitByTable = $visits->flatMap(fn (Visit $visit) => $visit->tables->map(fn (DiningTable $table) => [$table->id, $visit]))
            ->mapWithKeys(fn (array $pair) => [$pair[0] => $pair[1]]);
        $next = Reservation::query()
            ->where('status', ReservationStatus::Booked)
            ->where('starts_at', '<=', $now->addHours(12))
            ->orderByDesc('starts_at')
            ->get()
            ->keyBy('dining_table_id');

        return response()->json([
            'clock' => $this->clock->state(),
            'crowd' => $crowd->now(),
            'rules' => ['late_minutes' => config('restaurant.late_minutes'), 'long_stay_minutes' => config('restaurant.long_stay_minutes')],
            'tables' => DiningTable::query()->orderBy('id')->get()
                ->map(fn (DiningTable $table) => Present::table($table, $visitByTable[$table->id] ?? null, $next[$table->id] ?? null, $now)),
            'visits' => $visits->map(fn (Visit $visit) => Present::visit($visit)),
        ]);
    }

    public function kitchen(): JsonResponse
    {
        $orders = Order::query()
            ->whereHas('items', fn ($query) => $query->whereIn('status', ItemStatus::PENDING))
            ->with('items', 'visit.tables')
            ->orderBy('placed_at')->orderBy('id')
            ->get();

        return response()->json([
            'clock' => $this->clock->state(),
            'rules' => ['late_minutes' => config('restaurant.late_minutes')],
            'orders' => $orders->map(fn (Order $order) => [...Present::order($order), 'table_codes' => $order->visit->tables->pluck('code')->all()]),
            'menu' => Present::menu(MenuItem::query()->orderBy('position')->get()),
        ]);
    }

    public function suggest(Request $request, TableFinder $finder): JsonResponse
    {
        $data = $request->validate(['party_size' => ['required', 'integer', 'between:1,40']]);

        return response()->json(['options' => $finder->suggest((int) $data['party_size'])]);
    }

    public function seat(Request $request, FloorService $floor): JsonResponse
    {
        $data = $request->validate([
            'table_ids' => ['required', 'array', 'between:1,4'],
            'table_ids.*' => ['integer', 'distinct', Rule::exists('dining_tables', 'id')],
            'party_size' => ['required', 'integer', 'between:1,40'],
        ]);

        return response()->json(['visit_id' => $floor->seat($data['table_ids'], $data['party_size'])->id], 201);
    }

    public function changeTable(Request $request, Visit $visit, string $action, FloorService $floor): Response
    {
        $data = $request->validate(['table_id' => ['required', 'integer', Rule::exists('dining_tables', 'id')]]);
        match ($action) {
            'move' => $floor->move($visit, $data['table_id']),
            'merge' => $floor->merge($visit, $data['table_id']),
            'split' => $floor->split($visit, $data['table_id']),
        };

        return response()->noContent();
    }

    public function order(Request $request, Visit $visit, OrderService $orders): Response
    {
        $data = $request->validate(self::orderRules());
        $orders->place($visit, $data['items'], $data['client_key'], 'staff');

        return response()->noContent();
    }

    public function answerCall(Visit $visit, FloorService $floor): Response
    {
        $floor->answerCall($visit);

        return response()->noContent();
    }

    public function requestBill(Visit $visit, FloorService $floor): Response
    {
        $floor->requestBill($visit);

        return response()->noContent();
    }

    public function close(Request $request, Visit $visit, FloorService $floor): JsonResponse
    {
        $data = $request->validate(['payment_method' => ['nullable', Rule::in(['cash', 'card', 'qris'])]]);

        return response()->json(['total' => $floor->close($visit, $data['payment_method'] ?? null)->total]);
    }

    public function clean(DiningTable $table, FloorService $floor): Response
    {
        $floor->clean($table);

        return response()->noContent();
    }

    public function advanceItem(Request $request, OrderItem $item, OrderService $orders): Response
    {
        $orders->advanceItem($item, $this->targetStatus($request));

        return response()->noContent();
    }

    public function advanceOrder(Request $request, Order $order, OrderService $orders): Response
    {
        $orders->advanceOrder($order, $this->targetStatus($request));

        return response()->noContent();
    }

    public function setAvailability(Request $request, MenuItem $menuItem, OrderService $orders): Response
    {
        $data = $request->validate(['is_available' => ['required', 'boolean']]);
        $orders->setAvailability($menuItem, $data['is_available']);

        return response()->noContent();
    }

    public function reservations(): JsonResponse
    {
        $zone = config('restaurant.timezone');
        $reservations = Reservation::query()
            ->where('starts_at', '>=', $this->clock->now()->setTimezone($zone)->startOfDay()->utc())
            ->with('table')
            ->orderBy('starts_at')->orderBy('id')
            ->limit(200)
            ->get();

        return response()->json([
            'clock' => $this->clock->state(),
            'reservations' => $reservations->map(fn (Reservation $item) => [...Present::reservation($item), 'table' => $item->table->code]),
        ]);
    }

    public function updateReservation(Reservation $reservation, string $action, FloorService $floor, ReservationService $reservations): Response
    {
        match ($action) {
            'seat' => $floor->seat([$reservation->dining_table_id], $reservation->party_size, $reservation),
            'cancel' => $reservations->finish($reservation, ReservationStatus::Cancelled),
            'no-show' => $reservations->finish($reservation, ReservationStatus::NoShow),
        };

        return response()->noContent();
    }

    public function qrCodes(): JsonResponse
    {
        return response()->json(['tables' => DiningTable::query()->orderBy('id')->get(['id', 'code', 'area', 'seats', 'token'])]);
    }

    /** @return array<string, mixed> */
    public static function orderRules(): array
    {
        return [
            'client_key' => ['required', 'uuid'],
            'items' => ['required', 'array', 'between:1,30'],
            'items.*.menu_item_id' => ['required', 'integer', Rule::exists('menu_items', 'id')],
            'items.*.quantity' => ['required', 'integer', 'between:1,20'],
            'items.*.note' => ['nullable', 'string', 'max:120'],
        ];
    }

    private function targetStatus(Request $request): ItemStatus
    {
        $data = $request->validate(['status' => ['required', Rule::enum(ItemStatus::class)]]);
        $status = ItemStatus::from($data['status']);
        abort_unless(in_array($request->user()->role, $status->allowedRoles(), true), 403, 'Peran Anda tidak memiliki akses ke tindakan ini.');

        return $status;
    }
}
