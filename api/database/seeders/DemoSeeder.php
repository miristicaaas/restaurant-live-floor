<?php

namespace Database\Seeders;

use App\Enums\ItemStatus;
use App\Enums\ReservationStatus;
use App\Enums\Role;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Visit;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Restoran fiktif pada pukul 18.40 yang sedang ramai. Semua nama, nomor, dan pesanan adalah karangan. */
class DemoSeeder extends Seeder
{
    public const string PASSWORD = 'Demo-12345';

    /** kode, area, kursi, bentuk, x, y, lebar, tinggi */
    private const array TABLES = [
        ['A1', 'Jendela', 2, 'square', 120, 90, 78, 78],
        ['A2', 'Jendela', 2, 'square', 290, 90, 78, 78],
        ['A3', 'Jendela', 2, 'square', 460, 90, 78, 78],
        ['A4', 'Jendela', 2, 'square', 630, 90, 78, 78],
        ['B1', 'Ruang tengah', 4, 'round', 130, 285, 112, 112],
        ['B2', 'Ruang tengah', 4, 'round', 350, 285, 112, 112],
        ['B3', 'Ruang tengah', 4, 'round', 570, 285, 112, 112],
        ['B4', 'Ruang tengah', 4, 'square', 120, 490, 128, 88],
        ['B5', 'Ruang tengah', 6, 'square', 345, 490, 180, 88],
        ['B6', 'Ruang tengah', 8, 'square', 600, 490, 226, 88],
        ['T1', 'Teras', 2, 'square', 880, 90, 78, 78],
        ['T2', 'Teras', 4, 'round', 880, 225, 104, 104],
        ['T3', 'Teras', 4, 'round', 880, 370, 104, 104],
        ['T4', 'Teras', 2, 'square', 880, 510, 78, 78],
    ];

    /** nama, kategori, keterangan, harga, menit memasak, foto */
    private const array MENU = [
        ['Sup labu panggang', 'starter', 'Labu kuning, biji labu, keju putih', 38000, 8, 'sup-labu'],
        ['Jagung bakar mentega', 'starter', 'Bawang putih, peterseli, garam merah muda', 32000, 9, 'jagung'],
        ['Salad ayam dan telur', 'starter', 'Selada romaine, ayam panggang, telur setengah matang', 48000, 8, 'salad-ayam'],
        ['Salad kentang ungu', 'starter', 'Bawang merah, cabai, daun ketumbar', 42000, 8, 'salad-kentang'],
        ['Ayam bakar kecap', 'main', 'Paha ayam, kecap manis, sambal', 62000, 16, 'ayam-bakar'],
        ['Mi kuah pedas', 'main', 'Kaldu sapi, pakcoy, jamur kuping, telur', 58000, 12, 'ramen'],
        ['Udon udang', 'main', 'Udang, taoge, brokoli, cabai', 64000, 13, 'udon-udang'],
        ['Pappardelle jamur', 'main', 'Jamur kancing, daun sage, keju parmesan', 72000, 14, 'pasta'],
        ['Burger sapi', 'main', 'Roti brioche, acar bawang, selada', 68000, 14, 'burger'],
        ['Piza arugula', 'main', 'Tomat ceri, arugula, keju serut; untuk dua orang', 95000, 15, 'pizza'],
        ['Kue cokelat lapis', 'dessert', 'Cokelat hitam dan stroberi kering', 42000, 4, 'kue-cokelat'],
        ['Panekuk buah beri', 'dessert', 'Stroberi, bluberi, sirop mapel', 45000, 9, 'pancake'],
        ['Tar aprikot', 'dessert', 'Aprikot karamel di atas adonan mentega', 40000, 4, 'tart'],
        ['Kopi seduh dingin', 'drink', 'Diseduh 16 jam, disajikan dengan es', 32000, 3, 'kopi-es'],
        ['Teh lemon', 'drink', 'Teh hitam, lemon segar, es batu', 24000, 3, 'teh-lemon'],
        ['Kafe latte', 'drink', 'Espreso dan susu hangat', 34000, 5, 'latte'],
    ];

    public function __construct(private readonly Clock $clock) {}

    public function run(): void
    {
        if (! config('restaurant.demo')) {
            throw new RuntimeException('Data contoh hanya untuk mode peragaan (DEMO_MODE=true dan bukan APP_ENV=production).');
        }
        DB::transaction(function (): void {
            DB::statement('TRUNCATE order_items, orders, reservations, visit_tables, visits, menu_items, dining_tables RESTART IDENTITY CASCADE');
            $now = CarbonImmutable::now(config('restaurant.timezone'))->setTime(18, 40)->utc();
            $this->clock->set($now, 1, false);

            $this->users();
            foreach (self::TABLES as [$code, $area, $seats, $shape, $x, $y, $width, $height]) {
                DiningTable::create([...compact('code', 'area', 'seats', 'shape', 'x', 'y', 'width', 'height'), 'token' => sha1("peragaan:{$code}")]);
            }
            foreach (self::MENU as $index => [$name, $category, $description, $price, $minutes, $photo]) {
                MenuItem::create([
                    'name' => $name, 'category' => $category, 'description' => $description, 'price' => $price,
                    'prep_minutes' => $minutes, 'photo' => "/menu/{$photo}.webp", 'position' => $index + 1,
                ]);
            }
            $this->history($now);
            $this->tonight($now);
        });
        Cache::flush();
    }

    private function users(): void
    {
        foreach ([['manajer', 'Raka Manajer', Role::Manager], ['pelayan', 'Dinda Pelayan', Role::Floor], ['dapur', 'Yoga Dapur', Role::Kitchen]] as [$email, $name, $role]) {
            User::query()->firstOrCreate(['email' => "{$email}@contoh.test"], ['name' => $name, 'password' => self::PASSWORD, 'role' => $role]);
        }
    }

    /** Empat minggu kunjungan, bahan untuk grafik jam ramai dan perkiraan lama duduk. */
    private function history(CarbonImmutable $now): void
    {
        mt_srand(2027);
        $perHour = [10 => 1, 11 => 2, 12 => 5, 13 => 4, 14 => 2, 15 => 1, 16 => 1, 17 => 2, 18 => 5, 19 => 5, 20 => 2];
        $rows = [];
        for ($day = 1; $day <= 28; $day++) {
            $date = $now->setTimezone(config('restaurant.timezone'))->subDays($day);
            $factor = $date->isWeekend() ? 1.25 : 0.9;
            foreach ($perHour as $hour => $visits) {
                for ($i = 0; $i < (int) round($visits * $factor); $i++) {
                    $party = [1, 2, 2, 2, 3, 4, 4, 5, 6, 8][mt_rand(0, 9)];
                    $seated = $date->setTime($hour, mt_rand(0, 59));
                    $stay = match (true) {
                        $party <= 2 => mt_rand(38, 66),
                        $party <= 4 => mt_rand(52, 84),
                        default => mt_rand(70, 104),
                    };
                    $subtotal = $party * mt_rand(60, 115) * 1000;
                    $service = (int) round($subtotal * 0.05);
                    $tax = (int) round(($subtotal + $service) * 0.10);
                    $rows[] = [
                        'party_size' => $party, 'seated_at' => $seated->utc(), 'closed_at' => $seated->addMinutes($stay)->utc(),
                        'subtotal' => $subtotal, 'service' => $service, 'tax' => $tax, 'total' => $subtotal + $service + $tax,
                        'payment_method' => ['qris', 'card', 'cash'][mt_rand(0, 2)], 'is_simulated' => true,
                    ];
                }
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('visits')->insert($chunk);
        }
    }

    private function tonight(CarbonImmutable $now): void
    {
        $served = ItemStatus::Served;
        $this->visit($now, ['A1'], 2, 46, [[41, ['Pappardelle jamur' => [1, $served], 'Mi kuah pedas' => [1, $served], 'Teh lemon' => [2, $served]]]], ['bill_requested_at' => 2]);
        $this->visit($now, ['A2'], 2, 31, [[27, ['Burger sapi' => [2, $served], 'Kopi seduh dingin' => [1, $served]]]]);
        $this->visit($now, ['B1'], 4, 52, [[47, ['Piza arugula' => [2, $served], 'Salad ayam dan telur' => [1, $served], 'Teh lemon' => [3, $served]]], [6, ['Kue cokelat lapis' => [2, ItemStatus::Cooking], 'Kafe latte' => [2, ItemStatus::Queued]]]]);
        $this->visit($now, ['B2'], 3, 24, [[22, ['Ayam bakar kecap' => [2, ItemStatus::Cooking], 'Sup labu panggang' => [1, $served], 'Udon udang' => [1, ItemStatus::Ready]]]]);
        $this->visit($now, ['B4'], 4, 13, [[9, ['Mi kuah pedas' => [2, ItemStatus::Cooking], 'Burger sapi' => [1, ItemStatus::Cooking], 'Ayam bakar kecap' => [1, ItemStatus::Queued], 'Kopi seduh dingin' => [2, $served]]]]);
        $this->visit($now, ['B5'], 6, 38, [[33, ['Pappardelle jamur' => [2, $served], 'Ayam bakar kecap' => [3, $served], 'Jagung bakar mentega' => [2, $served], 'Teh lemon' => [5, $served]]]], ['waiter_called_at' => 1]);
        $this->visit($now, ['T1'], 1, 4, []);
        $this->visit($now, ['T2', 'T3'], 7, 19, [[14, ['Piza arugula' => [3, ItemStatus::Cooking], 'Salad kentang ungu' => [2, ItemStatus::Ready], 'Kopi seduh dingin' => [4, $served], 'Kafe latte' => [3, $served]]]]);
        DiningTable::query()->where('code', 'T4')->update(['dirty_since' => $now->subMinutes(3)]);

        foreach ([['B3', 'Nadia Putri', 4, 20], ['B6', 'Keluarga Santoso', 8, 50], ['A3', 'Bima Arya', 2, 110], ['B1', 'Citra Lestari', 4, 80]] as [$code, $name, $party, $inMinutes]) {
            $start = $now->addMinutes($inMinutes);
            Reservation::create([
                'code' => Str::upper(Str::random(8)), 'name' => $name, 'phone' => sprintf('0812-0000-%04d', $inMinutes), 'party_size' => $party,
                'dining_table_id' => DiningTable::query()->where('code', $code)->value('id'),
                'starts_at' => $start, 'ends_at' => $start->addMinutes(75), 'status' => ReservationStatus::Booked,
            ]);
        }
    }

    /**
     * @param  list<string>  $codes
     * @param  list<array{0: int, 1: array<string, array{0: int, 1: ItemStatus}>}>  $orders  menit yang lalu, lalu isi pesanan
     * @param  array<string, int>  $flags  kolom waktu => menit yang lalu
     */
    private function visit(CarbonImmutable $now, array $codes, int $party, int $minutesAgo, array $orders, array $flags = []): void
    {
        $visit = Visit::create([
            'party_size' => $party,
            'seated_at' => $now->subMinutes($minutesAgo),
            'is_simulated' => true,
            ...array_map(fn (int $minutes) => $now->subMinutes($minutes), $flags),
        ]);
        $visit->tables()->attach(DiningTable::query()->whereIn('code', $codes)->pluck('id'));

        foreach ($orders as [$placed, $lines]) {
            $order = $visit->orders()->create(['client_key' => (string) Str::uuid(), 'source' => 'guest', 'placed_at' => $now->subMinutes($placed)]);
            foreach ($lines as $name => [$quantity, $status]) {
                $item = MenuItem::query()->where('name', $name)->firstOrFail();
                $order->items()->create([
                    'menu_item_id' => $item->id, 'name' => $item->name, 'price' => $item->price, 'quantity' => $quantity, 'status' => $status,
                    'started_at' => $status === ItemStatus::Queued ? null : $now->subMinutes($placed - 1),
                    'ready_at' => in_array($status, [ItemStatus::Ready, ItemStatus::Served], true) ? $now->subMinutes(max(1, $placed - 14)) : null,
                    'served_at' => $status === ItemStatus::Served ? $now->subMinutes(max(1, $placed - 16)) : null,
                ]);
            }
        }
    }
}
