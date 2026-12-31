<?php

declare(strict_types=1);

namespace Docuccino\Laravel\Tests\Fixtures\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** An application's own middleware. */
final class RequireTenant
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->hasHeader('X-RequireTenant'), 403);

        return $next($request);
    }
}
