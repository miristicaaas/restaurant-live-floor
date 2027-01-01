<?php

namespace App\Http\Controllers;

use App\Support\Clock;
use App\Support\Live;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Hanya tersedia di mode peragaan. */
class SimulationController extends Controller
{
    public function __construct(private readonly Clock $clock)
    {
        abort_unless(config('restaurant.demo'), 404);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'running' => ['required', 'boolean'],
            'speed' => ['required', 'integer', Rule::in([1, 30, 60, 120])],
        ]);
        $this->clock->set($this->clock->now(), $data['running'] ? $data['speed'] : 1, $data['running']);
        Live::changed(Live::FLOOR, Live::KITCHEN, Live::RESERVATIONS);

        return response()->json(['clock' => $this->clock->state()]);
    }

    public function reset(DemoSeeder $seeder): JsonResponse
    {
        $seeder->run();
        $this->clock->refresh();
        Live::changed(Live::FLOOR, Live::KITCHEN, Live::MENU, Live::RESERVATIONS);

        return response()->json(['clock' => $this->clock->state()]);
    }
}
