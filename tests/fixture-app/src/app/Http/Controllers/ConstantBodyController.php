<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\SentStatuses;

/** A body member written as a constant of another class. */
final class ConstantBodyController extends Controller
{
    /**
     * @return array<string, int>
     */
    public function show(): array
    {
        return ['code' => SentStatuses::ACCEPTED];
    }
}
