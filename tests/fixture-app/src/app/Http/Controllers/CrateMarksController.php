<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Keeper;
use Illuminate\Http\JsonResponse;

/** An action that hands on what a model gives and reads nothing off it. */
class CrateMarksController
{
    public function show(Keeper $keeper): JsonResponse
    {
        return response()->json(['marks' => iterator_to_array($keeper->marks())]);
    }
}
