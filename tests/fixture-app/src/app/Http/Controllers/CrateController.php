<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Keeper;
use Illuminate\Http\JsonResponse;

/** An action that answers with what it reads through a model. */
class CrateController
{
    public function show(Keeper $keeper): JsonResponse
    {
        return response()->json(['keeper' => $keeper->name, 'guild' => $keeper->guild->title]);
    }
}
