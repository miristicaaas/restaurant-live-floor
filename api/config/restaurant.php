<?php

return [
    'timezone' => env('RESTAURANT_TIMEZONE', 'Asia/Jakarta'),
    'open' => env('RESTAURANT_OPEN', '10:00'),
    'close' => env('RESTAURANT_CLOSE', '22:00'),

    // Mode peragaan: data contoh, akun contoh, dan simulasi. Selalu ditolak bila APP_ENV=production.
    'demo' => (bool) env('DEMO_MODE', false) && env('APP_ENV') !== 'production',

    // Perkiraan lama duduk (menit) bila riwayat belum cukup. Kunci adalah jumlah tamu terbanyak di kelompoknya.
    'stay_minutes' => [2 => 55, 4 => 70, 99 => 90],
    'clean_minutes' => 5,

    // Batas yang membuat denah memberi tanda.
    'late_minutes' => 20,
    'long_stay_minutes' => 120,

    'slot_minutes' => 30,           // Jarak antarjam reservasi.
    'last_slot_before_close' => 60, // Reservasi terakhir, menit sebelum tutup.
    'lead_minutes' => 30,           // Reservasi paling cepat, menit dari sekarang.
    'max_days_ahead' => 30,
    'no_show_minutes' => 20,        // Meja dilepas bila tamu belum datang selama ini.
    'reserved_soon_minutes' => 60,  // Meja ditandai "dipesan" sejak sekian menit sebelumnya.

    'service_percent' => 5,
    'tax_percent' => 10,
];
