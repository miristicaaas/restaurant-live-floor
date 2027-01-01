<?php

namespace App\Enums;

/** Selalu dihitung dari data kunjungan, tidak pernah disimpan, sehingga tidak bisa bertentangan dengannya. */
enum TableStatus: string
{
    case Free = 'free';
    case Reserved = 'reserved';
    case Seated = 'seated';
    case Waiting = 'waiting';
    case Eating = 'eating';
    case Bill = 'bill';
    case Dirty = 'dirty';
}
