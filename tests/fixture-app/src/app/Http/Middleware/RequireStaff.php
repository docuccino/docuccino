<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The two ways a middleware turns a request away: it aborts, or it answers itself. */
final class RequireStaff
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && in_array($user->name, $roles, true), 403, 'Staff only.');

        if ($user->email_verified_at === null) {
            return response()->json(['reason' => 'unverified'], 409);
        }

        $response = $next($request);
        $response->headers->set('X-Staff', 'yes');

        return $response;
    }
}
