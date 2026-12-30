<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/** A redirect that settles its status when it is sent, as 303. */
class SeeOtherResponse extends RedirectResponse
{
    public function prepare(Request $request): static
    {
        return parent::prepare($request)->setStatusCode(303);
    }
}
