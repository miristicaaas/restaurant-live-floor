<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class OpeningHours
{
    public function opensAt(CarbonImmutable $day): CarbonImmutable
    {
        return $day->setTimezone(config('restaurant.timezone'))->setTimeFromTimeString(config('restaurant.open'));
    }

    public function closesAt(CarbonImmutable $day): CarbonImmutable
    {
        return $day->setTimezone(config('restaurant.timezone'))->setTimeFromTimeString(config('restaurant.close'));
    }

    public function isOpen(CarbonImmutable $at): bool
    {
        return $at->betweenIncluded($this->opensAt($at), $this->closesAt($at));
    }

    public function openHour(): int
    {
        return (int) config('restaurant.open');
    }

    public function closeHour(): int
    {
        return (int) config('restaurant.close');
    }
}
