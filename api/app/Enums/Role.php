<?php

namespace App\Enums;

enum Role: string
{
    case Manager = 'manager';
    case Floor = 'floor';
    case Kitchen = 'kitchen';
}
