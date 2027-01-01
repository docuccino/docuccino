<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ExportLockedException;
use App\Exceptions\LedgerOfflineException;
use App\Exceptions\PortalUnavailableException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Refuses with an exception that fixes its own status, one with none, and one given two. */
final class EnsurePortalOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null) {
            throw new PortalUnavailableException;
        }

        if ($request->is('ledger/*')) {
            throw new LedgerOfflineException('Offline.');
        }

        if ($request->is('exports/*')) {
            throw new ExportLockedException(423);
        }

        if ($request->is('imports/*')) {
            throw new ExportLockedException(409);
        }

        return $next($request);
    }
}
