<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\RelayedStatuses;
use Illuminate\Http\JsonResponse;

/** A status written as the value of an enum's case. */
final class CaseValueController extends Controller
{
    public function lapsed(): JsonResponse
    {
        return response()->json(['ok' => false], RelayedStatuses::LAPSED);
    }
}
