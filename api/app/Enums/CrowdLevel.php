<?php

namespace App\Enums;

enum CrowdLevel: string
{
    case Closed = 'closed';
    case Quiet = 'quiet';
    case Moderate = 'moderate';
    case Busy = 'busy';
    case Full = 'full';

    public static function fromOccupancy(int $occupiedSeats, int $totalSeats, bool $hasFreeTable): self
    {
        $ratio = $totalSeats > 0 ? $occupiedSeats / $totalSeats : 0;

        return match (true) {
            ! $hasFreeTable => self::Full,
            $ratio < 0.35 => self::Quiet,
            $ratio < 0.70 => self::Moderate,
            default => self::Busy,
        };
    }
}
