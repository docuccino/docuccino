<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;

/** Rows a client reads by position, so its base fixes how they are encoded. */
class PositionsResponse extends JsonResponse
{
    /** @param list<string> $rows */
    public function __construct(array $rows)
    {
        parent::__construct($rows, 202, [], JSON_FORCE_OBJECT);
    }
}
