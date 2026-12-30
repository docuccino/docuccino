<?php

declare(strict_types=1);

namespace App\Support;

/** Statuses a courier's answers inherit, one written by a trait as another of this class's. */
abstract class CourierStatuses
{
    use NamesLosses;

    public const int WRITTEN_OFF = ExpiryStatuses::GONE;
}
