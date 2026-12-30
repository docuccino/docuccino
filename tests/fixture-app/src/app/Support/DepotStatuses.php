<?php

declare(strict_types=1);

namespace App\Support;

/** Constants an interface gives, one of them beside a class that cannot be loaded. */
final class DepotStatuses implements NamesWaits
{
    public const int HELD = true ? self::PAUSED : UnloadableStatuses::NONE;
}
