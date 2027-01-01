<?php

namespace App\Enums;

enum ReservationStatus: string
{
    case Booked = 'booked';
    case Seated = 'seated';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';
}
