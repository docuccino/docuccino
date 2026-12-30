<?php

declare(strict_types=1);

namespace App\Contracts;

use Illuminate\Http\RedirectResponse;

/** Hands back a redirect nothing here says the status of. */
interface Archiver
{
    public function leave(): RedirectResponse;
}
