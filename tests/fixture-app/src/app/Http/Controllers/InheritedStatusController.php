<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\RelayedStatuses;
use Illuminate\Http\JsonResponse;

/** A status written as one named on a class that inherits it. */
final class InheritedStatusController extends Controller
{
    public function lost(): JsonResponse
    {
        return response()->json(['ok' => false], RelayedStatuses::LOST);
    }
}
