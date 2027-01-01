<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Jam yang dipakai semua aturan restoran.
 *
 * Biasanya sama dengan jam asli. Saat simulasi, jam ini berjalan lebih cepat, sehingga lama duduk,
 * lama memasak, dan jam reservasi tetap saling cocok tanpa mengubah satu pun data kunjungan.
 */
class Clock
{
    private ?object $row = null;

    private bool $loaded = false;

    public function now(): CarbonImmutable
    {
        $row = $this->row();
        $now = CarbonImmutable::now();
        if (! $row) {
            return $now;
        }
        $elapsed = CarbonImmutable::parse($row->real_base)->diffInMilliseconds($now);

        return CarbonImmutable::parse($row->restaurant_base)->addMilliseconds((int) round($elapsed * $row->speed));
    }

    public function speed(): int
    {
        return $this->row()->speed ?? 1;
    }

    public function isRunning(): bool
    {
        return (bool) ($this->row()->is_running ?? false);
    }

    /** Apakah jam restoran berbeda dari jam asli. */
    public function isSimulated(): bool
    {
        return $this->row() !== null;
    }

    public function lastTick(): ?CarbonImmutable
    {
        $value = $this->row()->ticked_at ?? null;

        return $value ? CarbonImmutable::parse($value) : null;
    }

    public function set(CarbonImmutable $now, int $speed, bool $running): void
    {
        $this->write([
            'real_base' => $this->format(CarbonImmutable::now()),
            'restaurant_base' => $this->format($now),
            'speed' => $speed,
            'is_running' => $running,
            'ticked_at' => $this->format($now),
        ]);
    }

    public function ticked(CarbonImmutable $at): void
    {
        $this->write(['ticked_at' => $this->format($at)]);
    }

    public function refresh(): void
    {
        $this->loaded = false;
    }

    /** @return array{now: string, speed: int, simulated: bool, running: bool} */
    public function state(): array
    {
        return [
            'now' => $this->now()->toIso8601ZuluString('millisecond'),
            'speed' => $this->speed(),
            'simulated' => $this->isSimulated(),
            'running' => $this->isRunning(),
        ];
    }

    private function row(): ?object
    {
        if (! $this->loaded) {
            // Di luar mode peragaan, jam selalu jam asli walaupun tabelnya berisi.
            $this->row = config('restaurant.demo') ? DB::table('restaurant_clock')->find(1) : null;
            $this->loaded = true;
        }

        return $this->row;
    }

    /** @param array<string, mixed> $values */
    private function write(array $values): void
    {
        DB::table('restaurant_clock')->updateOrInsert(['id' => 1], $values);
        $this->refresh();
    }

    private function format(CarbonImmutable $time): string
    {
        return $time->utc()->format('Y-m-d H:i:s.v');
    }
}
