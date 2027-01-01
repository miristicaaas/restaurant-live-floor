<?php

namespace App\Enums;

enum ItemStatus: string
{
    case Queued = 'queued';
    case Cooking = 'cooking';
    case Ready = 'ready';
    case Served = 'served';
    case Cancelled = 'cancelled';

    /** Status yang masih membuat tamu menunggu. */
    public const array PENDING = [self::Queued, self::Cooking, self::Ready];

    /** @return list<self> Status asal yang boleh berpindah ke status ini. */
    public function allowedFrom(): array
    {
        return match ($this) {
            self::Queued => [],
            self::Cooking => [self::Queued],
            self::Ready => [self::Queued, self::Cooking],
            self::Served => [self::Ready],
            self::Cancelled => [self::Queued],
        };
    }

    /** @return list<Role> */
    public function allowedRoles(): array
    {
        return match ($this) {
            self::Queued => [],
            self::Cooking, self::Ready => [Role::Kitchen, Role::Manager],
            self::Served, self::Cancelled => [Role::Floor, Role::Manager],
        };
    }
}
