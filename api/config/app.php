<?php

// Hanya nilai yang berbeda dari bawaan Laravel; sisanya digabung otomatis oleh framework.
return [
    'name' => env('APP_NAME', 'Selasar'),
    'timezone' => 'UTC', // Disimpan dalam UTC, ditampilkan dalam zona waktu restoran.
    'locale' => env('APP_LOCALE', 'id'),
    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),
];
