<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\SentStatuses;

/** A case whose value is another class's constant. */
enum ParcelState: int
{
    case Lapsed = SentStatuses::ACCEPTED;
}
