<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `RefuseWith:402`: the route says which status it refuses with. */
final class RefuseWith
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $code): Response
    {
        if ($request->isMethod('post')) {
            abort_unless($request->isJson(), 415);
        }
        abort_if($request->boolean('refuse'), (int) $code);

        return $next($request);
    }
}
