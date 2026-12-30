<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\JobStatuses;
use Illuminate\Http\JsonResponse;

/** A status written as a constant that takes its value from another class's. */
final class ChainedStatusController extends Controller
{
    public function queued(): JsonResponse
    {
        return response()->json(['ok' => true], JobStatuses::QUEUED);
    }
}
