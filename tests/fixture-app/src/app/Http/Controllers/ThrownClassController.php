<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\InvoiceProblem;
use App\Services\RefusalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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

    /** Laravel compares the status with `==`, so the text is a 404 as the number is. */
    public function quoted(): JsonResponse
    {
        abort('404');
    }

    /** A status an enum's method gives. */
    public function reasoned(): JsonResponse
    {
        abort(InvoiceProblem::NotFound->status());
    }

    public function chosen(Request $request): JsonResponse
    {
        abort($request->isMethod('GET') ? 404 : 403);
    }

    /** A 404 or a base class as the request says, and so are the three below. */
    public function requested(Request $request): JsonResponse
    {
        abort($request->integer('status'));
    }

    public function declared(Request $request, RefusalService $refusals): JsonResponse
    {
        $refusals->refuse($request->integer('status'));

        return response()->json(['open' => true]);
    }

    public function made(Request $request, RefusalService $refusals): JsonResponse
    {
        throw $refusals->make($request->integer('status'));
    }

    public function handed(Request $request): JsonResponse
    {
        $this->refuseWith($request->integer('status'));
    }

    private function refuseWith(int $status): never
    {
        abort($status);
    }

    /** A helper whose docblock promises one status of a request that may ask for any. */
    public function promised(Request $request): JsonResponse
    {
        $this->refuseAt($request->integer('status'));
    }

    /** @param 403 $code */
    private function refuseAt(int $code): never
    {
        abort($code);
    }

    /** A 404 without a body beside the one thrown. */
    public function emptied(Request $request): Response
    {
        if ($request->isMethod('POST')) {
            return response()->noContent(404);
        }

        abort(404);
    }

    /** A 404 with a body beside the one thrown, which a renderer may send without. */
    public function closed(Request $request): JsonResponse
    {
        if ($request->isMethod('POST')) {
            return response()->json(['closed' => true], 404);
        }

        throw new HttpException(404, 'Gone.');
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
