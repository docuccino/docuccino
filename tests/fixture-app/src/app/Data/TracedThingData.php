<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;

/** A Data class whose own `withResponseStatus()` keeps the status for its audit trail and sends the usual one. */
class TracedThingData extends Data
{
    public function __construct(
        public string $id,
    ) {}

    public function withResponseStatus(int $statusCode): static
    {
        return $this->additional(['traced' => $statusCode]);
    }
}
