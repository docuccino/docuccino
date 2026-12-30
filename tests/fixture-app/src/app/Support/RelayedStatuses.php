<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ParcelState;

/** Statuses taken from a class that inherits one and from an enum's case. */
final class RelayedStatuses
{
    public const int LOST = VanStatuses::LOST;

    public const int LAPSED = ParcelState::Lapsed->value;
}
