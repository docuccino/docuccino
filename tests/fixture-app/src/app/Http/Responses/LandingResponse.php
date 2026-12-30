<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;

/** A redirect that changes nothing of how it is sent. */
final class LandingResponse extends RedirectResponse {}
