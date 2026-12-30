<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;

/** A Data class that can hand back a new object in place of itself. */
class RenewedThingData extends Data
{
    public function __construct(
        public string $id,
    ) {}

    public function renewed(): static
    {
        return static::from(['id' => $this->id.'-2']);
    }
}
