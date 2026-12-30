<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Request;

final class RequireUnlockedDepot extends RefusesRequests
{
    protected function allows(Request $request): bool
    {
        return ! $request->hasHeader('X-Depot-Locked');
    }

    protected function status(): int
    {
        return 423;
    }
}
