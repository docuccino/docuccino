<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Measure;
use Illuminate\Http\JsonResponse;

class FirstMeasureController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['label' => Measure::query()->firstOrFail()->label]);
    }
}
