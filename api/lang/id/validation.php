<?php

return [
    'required' => ':Attribute wajib diisi.',
    'string' => ':Attribute harus berupa teks.',
    'integer' => ':Attribute harus berupa bilangan bulat.',
    'boolean' => ':Attribute harus bernilai ya atau tidak.',
    'array' => ':Attribute tidak valid.',
    'email' => ':Attribute harus berupa alamat email yang valid.',
    'unique' => ':Attribute sudah dipakai.',
    'exists' => ':Attribute tidak ditemukan.',
    'distinct' => ':Attribute tidak boleh sama.',
    'in' => ':Attribute tidak dikenal.',
    'enum' => ':Attribute tidak dikenal.',
    'uuid' => ':Attribute tidak valid.',
    'date_format' => 'Format :attribute tidak valid.',
    'regex' => 'Format :attribute tidak valid.',
    'max' => ['string' => ':Attribute maksimal :max karakter.'],
    'min' => ['string' => ':Attribute minimal :min karakter.'],
    'between' => [
        'numeric' => ':Attribute harus antara :min dan :max.',
        'array' => ':Attribute harus berisi :min sampai :max baris.',
    ],
    'password' => [
        'letters' => ':Attribute harus mengandung huruf.',
        'numbers' => ':Attribute harus mengandung angka.',
    ],
    'custom' => [
        'phone' => ['regex' => 'Nomor telepon hanya boleh berisi angka, spasi, dan tanda hubung.'],
    ],
    'attributes' => [
        'email' => 'email', 'password' => 'kata sandi', 'name' => 'nama', 'role' => 'peran', 'phone' => 'nomor telepon',
        'party_size' => 'jumlah tamu', 'date' => 'tanggal', 'starts_at' => 'jam reservasi', 'table_ids' => 'meja', 'table_ids.*' => 'meja', 'table_id' => 'meja',
        'items' => 'pesanan', 'items.*.menu_item_id' => 'menu', 'items.*.quantity' => 'jumlah', 'items.*.note' => 'catatan',
        'client_key' => 'kunci pesanan', 'payment_method' => 'cara pembayaran', 'status' => 'status', 'is_available' => 'ketersediaan', 'speed' => 'kecepatan', 'running' => 'simulasi',
    ],
];
