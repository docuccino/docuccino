<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Measure;
use Illuminate\Http\JsonResponse;

class MeasureController extends Controller
{
    public function show(Measure $measure): JsonResponse
    {
        return response()->json([
            'label' => $measure->label,
            'weight' => $measure->weight,
            'length' => $measure->length,
        ]);
    }
}
