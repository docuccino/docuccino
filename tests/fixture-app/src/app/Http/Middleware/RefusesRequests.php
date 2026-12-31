<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** What the middleware that turn a request away at a status of their own share. */
abstract class RefusesRequests
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->allows($request), $this->status());

        return $next($request);
    }

    abstract protected function allows(Request $request): bool;

    abstract protected function status(): int;
}
