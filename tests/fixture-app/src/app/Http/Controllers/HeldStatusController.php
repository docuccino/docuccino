<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\SentStatuses;
use Illuminate\Http\JsonResponse;

/** A status held in a local before it is sent. */
final class HeldStatusController extends Controller
{
    public function accepted(): JsonResponse
    {
        $status = SentStatuses::ACCEPTED;

        return response()->json(['ok' => true], $status);
    }
}
