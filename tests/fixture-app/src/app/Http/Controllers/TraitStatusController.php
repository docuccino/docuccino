<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\JobStatuses;

/** A status written as a constant a trait gives the class it is named on. */
final class TraitStatusController extends Controller
{
    public function refused(): never
    {
        abort(JobStatuses::REFUSED);
    }
}
