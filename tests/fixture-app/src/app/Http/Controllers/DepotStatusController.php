<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\DepotStatuses;
use Illuminate\Http\JsonResponse;

/** A status written beside a constant of a class that cannot be loaded. */
final class DepotStatusController extends Controller
{
    public function held(): JsonResponse
    {
        return response()->json(['ok' => true], DepotStatuses::HELD);
    }
}
