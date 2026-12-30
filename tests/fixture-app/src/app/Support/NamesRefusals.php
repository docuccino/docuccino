<?php

declare(strict_types=1);

namespace App\Support;

/** A constant PHP gives to every class using the trait. */
trait NamesRefusals
{
    public const int REFUSED = ExpiryStatuses::GONE;
}
