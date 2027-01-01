<?php

namespace App\Support;

use App\Events\RestaurantChanged;

/** Memberi tahu semua layar yang terbuka bahwa ada data yang berubah. */
class Live
{
    public const string FLOOR = 'floor';

    public const string KITCHEN = 'kitchen';

    public const string MENU = 'menu';

    public const string RESERVATIONS = 'reservations';

    public static function changed(string ...$topics): void
    {
        RestaurantChanged::dispatch($topics);
    }
}
