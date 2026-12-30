<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Errors whose class a renderer tells apart: a 404 `abort()` throws as a class of its own, and the classes above it. */
final class ThrownClassController
{
    public function aborted(): JsonResponse
    {
        abort(404);
    }

    public function abortedIf(Request $request): JsonResponse
    {
        abort_if($request->isMethod('GET'), 404);

        return response()->json(['open' => true]);
    }

    public function abortedUnless(Request $request): JsonResponse
    {
        abort_unless($request->isMethod('POST'), 404);

        return response()->json(['open' => true]);
    }

    public function forbidden(): JsonResponse
    {
        abort(403);
    }

    public function base(): JsonResponse
    {
        throw new HttpException(404, 'Gone.');
    }

    public function failed(): JsonResponse
    {
        throw new RuntimeException('Boom.');
    }

    /** The catch takes a 404 and leaves any other refusal. */
    public function caught(Request $request): JsonResponse
    {
        try {
            abort_if($request->isMethod('POST'), 403);
            abort(404);
        } catch (NotFoundHttpException) {
            return response()->json(['missing' => true]);
        }
    }
}
