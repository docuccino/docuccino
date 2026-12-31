<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Http\Responses\ApiResponse;
use App\Problems\DebugProblem;
use App\Problems\ErrorProblem;
use App\Problems\FieldProblem;
use App\Problems\HttpProblem;
use App\Problems\InstanceProblem;
use App\Problems\LinkedProblem;
use App\Problems\SentProblem;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\GoneHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Callbacks an application hands `$exceptions->respond()`: each receives the response the handler already
 * rendered, the exception, and the request, and returns the response actually sent. Analysed by file+line
 * like a render callback, with the exception parameter narrowed per thrown type.
 */
class RespondCallbacks
{
    /** The one-line idiom: reshape API errors, pass everything else through. */
    public function pathGated(): callable
    {
        return fn (Response $response, Throwable $e, Request $request): Response => $request->is('api/*') ? ProblemEnvelope::from($response, $e) : $response;
    }

    /** The same contract spelled as an early return. */
    public function earlyReturn(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            if (! $request->is('api/*')) {
                return $response;
            }

            return ProblemEnvelope::from($response, $e);
        };
    }

    /** Every error reshaped, unconditionally. */
    public function everywhere(): callable
    {
        return fn (Response $response, Throwable $e): Response => ProblemEnvelope::from($response, $e);
    }

    /** A branch on the exception inside the callback itself. */
    public function perException(): callable
    {
        return function (Response $response, Throwable $e): Response {
            if ($e instanceof ValidationException) {
                return new JsonResponse(['message' => 'invalid', 'fields' => $e->errors()], 422);
            }

            return $response;
        };
    }

    /** One status redirected, every other response passed through. */
    public function statusGated(): callable
    {
        return function (Response $response): Response {
            if ($response->getStatusCode() === 419) {
                return back()->with(['message' => 'expired']);
            }

            return $response;
        };
    }

    /** The same branch as a one-line arrow function, with no exception parameter to narrow. */
    public function statusTernary(): callable
    {
        return fn (Response $response): Response => $response->getStatusCode() === 419 ? back() : $response;
    }

    /** Headers added, body untouched. */
    public function passThrough(): callable
    {
        return function (Response $response): Response {
            $response->headers->set('X-Error', 'true');

            return $response;
        };
    }

    /** The media type rewritten through the header bag: not the response it was handed. */
    public function retyped(): callable
    {
        return function (Response $response): Response {
            $response->headers->set('Content-Type', 'application/problem+json');

            return $response;
        };
    }

    /** Rewritten in place by a helper it is handed to: the response returned is not the one it was handed. */
    public function decoratedInPlace(): callable
    {
        return function (Response $response): Response {
            ProblemEnvelope::decorate($response);

            return $response;
        };
    }

    /** Reshaped where the helper can, handed back where it throws — by which time it may have written to it. */
    public function reshapedElseHandedBack(): callable
    {
        return function (Response $response, Throwable $e): Response {
            try {
                return ProblemEnvelope::from($response, $e);
            } catch (Throwable) {
                return $response;
            }
        };
    }

    /** A missing record reshaped by the class the handler converts it to before this is called. */
    public function notFoundReshaped(): callable
    {
        return function (Response $response, Throwable $e): Response {
            if ($e instanceof NotFoundHttpException) {
                return new JsonResponse(['type' => 'about:blank', 'title' => 'Not Found', 'status' => 404], 404, ['Content-Type' => ProblemEnvelope::CONTENT_TYPE]);
            }

            return $response;
        };
    }

    /** The same branch on the class thrown, which the handler has converted by the time this is called. */
    public function modelNotFoundReshaped(): callable
    {
        return function (Response $response, Throwable $e): Response {
            if ($e instanceof ModelNotFoundException) {
                return new JsonResponse(['type' => 'about:blank', 'title' => 'Not Found', 'status' => 404], 404, ['Content-Type' => ProblemEnvelope::CONTENT_TYPE]);
            }

            return $response;
        };
    }

    /** Every JSON error reshaped, anything else — a view, a redirect, a download — passed through by its class. */
    public function jsonGuarded(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            if (! $response instanceof JsonResponse) {
                return $response;
            }

            return ProblemEnvelope::from($response, $e);
        };
    }

    /** The same guard turned around: the rewrite inside it, the pass-through after. */
    public function jsonGuardedReversed(): callable
    {
        return function (Response $response, Throwable $e): Response {
            if ($response instanceof JsonResponse) {
                return ProblemEnvelope::from($response, $e);
            }

            return $response;
        };
    }

    /** The same guard as a one-line arrow function. */
    public function jsonGuardedTernary(): callable
    {
        return fn (Response $response, Throwable $e): Response => $response instanceof JsonResponse ? ProblemEnvelope::from($response, $e) : $response;
    }

    /** A JSON error rebuilt as problem+json into the variable it arrived in, which is then handed back. */
    public function jsonRebound(): callable
    {
        return function (Response $response): Response {
            if ($response instanceof JsonResponse) {
                $response = response($response->getContent(), $response->getStatusCode(), ['Content-Type' => ProblemEnvelope::CONTENT_TYPE]);
            }

            return $response;
        };
    }

    /** A redirect passed through by its class, negated in parentheses; everything else reshaped. */
    public function redirectGuarded(): callable
    {
        return function (Response $response, Throwable $e): Response {
            if (! ($response instanceof RedirectResponse)) {
                return ProblemEnvelope::from($response, $e);
            }

            return $response;
        };
    }

    /** Anything but JSON, and a response an exception carries, passed through by one guard; the rest reshaped. */
    public function jsonOrHandoffGuarded(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            if (! $request->is('api/*')) {
                return $response;
            }

            if (! $response instanceof JsonResponse || $e instanceof HttpResponseException) {
                return $response;
            }

            return ProblemEnvelope::from($response, $e);
        };
    }

    /** Off the API, or not JSON, passed through by one guard; the rest reshaped. */
    public function pathOrJsonGuarded(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            if (! $request->is('api/*') || ! $response instanceof JsonResponse) {
                return $response;
            }

            return ProblemEnvelope::from($response, $e);
        };
    }

    /** Off the API, or a response an exception carries, passed through by one guard; the rest reshaped. */
    public function pathOrHandoffGuarded(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            if (! $request->is('api/*') || $e instanceof HttpResponseException) {
                return $response;
            }

            return ProblemEnvelope::from($response, $e);
        };
    }

    /** Both halves of one guard required, the guard negated: on the API and JSON, reshaped. */
    public function pathAndJsonRequired(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            if (! ($request->is('api/*') && $response instanceof JsonResponse)) {
                return $response;
            }

            return ProblemEnvelope::from($response, $e);
        };
    }

    /** Not JSON, or a client asking for JSON, passed through: whether a client asks is not known per route. */
    public function jsonOrAskedGuarded(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            if (! $response instanceof JsonResponse || $request->expectsJson()) {
                return $response;
            }

            return ProblemEnvelope::from($response, $e);
        };
    }

    /** The problem built as an object from the rendered response, sent with its status and headers. */
    public function problemObject(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            if (! $request->is('api/*')) {
                return $response;
            }

            return (new JsonResponse(new HttpProblem($response), $response->getStatusCode(), $response->headers->all()))
                ->header('Content-Type', 'application/problem+json');
        };
    }

    /** The problem built through a constructor that hands the rendered response to the one it extends. */
    public function problemThroughParent(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            return (new JsonResponse(new InstanceProblem($response, $request), $response->getStatusCode(), $response->headers->all()))
                ->header('Content-Type', 'application/problem+json');
        };
    }

    /** Validation errors through a factory on a problem whose constructor runs its parent's; the rest as problems carrying Laravel's other members. */
    public function problemFactories(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            if (! $response instanceof JsonResponse) {
                return $response;
            }

            if ($e instanceof ValidationException) {
                return FieldProblem::from($response, $e);
            }

            return DebugProblem::from($response);
        };
    }

    /** Problems carrying Laravel's other members, read through a helper the rendered response is handed to. */
    public function problemReported(): callable
    {
        return function (Response $response): Response {
            if (! $response instanceof JsonResponse) {
                return $response;
            }

            return DebugProblem::reported($response);
        };
    }

    /** The problem built by the name of a class other problems extend, from the rendered response. */
    public function problemByName(): callable
    {
        return function (Response $response): Response {
            if (! $response instanceof JsonResponse) {
                return $response;
            }

            return (new JsonResponse(new ErrorProblem($response), $response->getStatusCode(), $response->headers->all()))
                ->header('Content-Type', 'application/problem+json');
        };
    }

    /** The same problem through a factory on it that builds `self`. */
    public function problemFromSelf(): callable
    {
        return fn (Response $response): Response => $response instanceof JsonResponse ? ErrorProblem::from($response) : $response;
    }

    /** The same problem through a factory on it that builds whichever class it is called on. */
    public function problemFromStatic(): callable
    {
        return fn (Response $response): Response => $response instanceof JsonResponse ? ErrorProblem::make($response) : $response;
    }

    /** A retired resource answered with a problem that sends itself, built by the name of a class other problems extend. */
    public function problemSendingItself(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            if ($e instanceof GoneHttpException) {
                return (new SentProblem(410, 'Gone'))->toResponse($request);
            }

            return $response;
        };
    }

    /** A retired resource answered with a problem that serialises itself as something other than its properties. */
    public function problemSerialisingItself(): callable
    {
        return function (Response $response, Throwable $e): Response {
            if ($e instanceof GoneHttpException) {
                return new JsonResponse(new LinkedProblem(410, 'Gone'), 410, ['Content-Type' => 'application/problem+json']);
            }

            return $response;
        };
    }

    /** The reason phrase read inline off the status it is sent with, through the subclass the table is inherited by. */
    public function statusTextInline(): callable
    {
        return fn (Response $response): Response => new JsonResponse([
            'title' => JsonResponse::$statusTexts[$response->getStatusCode()],
            'status' => $response->getStatusCode(),
        ], $response->getStatusCode());
    }

    /** A reason phrase looked up by a code that is not the status the response is sent with. */
    public function statusTextOtherKey(): callable
    {
        return fn (Response $response, Throwable $e): Response => new JsonResponse([
            'title' => Response::$statusTexts[$e->getCode()] ?? 'Error',
            'status' => $response->getStatusCode(),
        ], $response->getStatusCode());
    }

    /** The reason phrase of the status the response was built with, and then another status sent. */
    public function statusTextRestated(): callable
    {
        return fn (Response $response): Response => (new JsonResponse([
            'title' => Response::$statusTexts[$response->getStatusCode()] ?? 'Error',
            'status' => $response->getStatusCode(),
        ], $response->getStatusCode()))->setStatusCode(500);
    }

    /** The status named in a local, then replaced on the response before the body goes out with the new one. */
    public function statusTextStale(): callable
    {
        return function (Response $response): Response {
            $status = $response->getStatusCode();
            $response->setStatusCode(503);

            return new JsonResponse([
                'title' => Response::$statusTexts[$status] ?? 'Error',
                'status' => $status,
            ], $response->getStatusCode());
        };
    }

    /** A body built before the response's status is replaced, sent with the new one. */
    public function statusStaleBody(): callable
    {
        return function (Response $response): Response {
            $body = ['status' => $response->getStatusCode()];
            $response->setStatusCode(503);

            return new JsonResponse($body, $response->getStatusCode());
        };
    }

    /** A problem built before the response's status is replaced, sent with the new one. */
    public function problemStale(): callable
    {
        return function (Response $response): Response {
            $problem = new HttpProblem($response);
            $response->setStatusCode(503);

            return new JsonResponse($problem, $response->getStatusCode());
        };
    }

    /** The status named in a local, then the message read out of the rendered body before both go out. */
    public function statusTextThenMessage(): callable
    {
        return function (Response $response): Response {
            $status = $response->getStatusCode();
            $rendered = $response instanceof JsonResponse ? $response->getData(true) : [];

            return new JsonResponse([
                'title' => Response::$statusTexts[$status] ?? 'Error',
                'status' => $status,
                'detail' => is_array($rendered) && is_string($rendered['message'] ?? null) ? $rendered['message'] : null,
            ], $response->getStatusCode());
        };
    }

    /** A problem built before the response is handed to a helper that restates its status, sent with the new one. */
    public function problemRestatedByHelper(): callable
    {
        return function (Response $response): Response {
            $problem = new HttpProblem($response);
            $this->retryLater($response);

            return new JsonResponse($problem, $response->getStatusCode());
        };
    }

    /** The reason phrase read through the application's own response class, which inherits the table. */
    public function statusTextThroughApp(): callable
    {
        return fn (Response $response): Response => new JsonResponse([
            'title' => ApiResponse::$statusTexts[$response->getStatusCode()] ?? 'Error',
        ], $response->getStatusCode());
    }

    private function retryLater(Response $response): void
    {
        $response->setStatusCode(503);
        $response->headers->set('Retry-After', '60');
    }

    /** Old clients get their own body in the variable the response arrived in; every error goes out uncached. */
    public function legacyRebound(): callable
    {
        return function (Response $response, Throwable $e, Request $request) {
            if ($request->is('api/legacy/*') && $response instanceof JsonResponse) {
                $response = response()->json([
                    'ok' => false,
                    'code' => $response->getStatusCode(),
                    'error' => data_get($response->getData(), 'message'),
                ]);
            }
            $response->headers->set('Cache-Control', 'no-store');

            return $response;
        };
    }

    /** The same choice as a ternary assigned back to the variable. */
    public function legacyReboundTernary(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            $response = $request->is('api/legacy/*') ? response()->json(['ok' => false]) : $response;
            $response->headers->set('Cache-Control', 'no-store');

            return $response;
        };
    }

    /** Validation errors rebuilt, then given a status and a media type of their own; the rest as they are. */
    public function validationRebound(): callable
    {
        return function (Response $response, Throwable $e): Response {
            if ($e instanceof ValidationException) {
                $response = response()->json(['fields' => $e->errors()]);
                $response->setStatusCode(422);
                $response->headers->set('Content-Type', 'application/problem+json');
            }

            return $response;
        };
    }

    /** JSON errors handed back by the call that adds their headers. */
    public function headersChained(): callable
    {
        return function (Response $response): Response {
            if ($response instanceof JsonResponse) {
                return $response->withHeaders(['X-Error' => 'true', 'Cache-Control' => 'no-store']);
            }

            return $response;
        };
    }

    /** The body is chosen first, and changed through the variable it was built in after it was handed over. */
    public function aliasRebound(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            $legacy = response()->json(['ok' => false], $response->getStatusCode());
            if ($request->is('api/*')) {
                $response = $legacy;
            }
            $legacy->setData(['error' => $e->getMessage()]);

            return $response;
        };
    }

    /** The same through a call that hands the response on. */
    public function aliasChained(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            $legacy = response()->json(['ok' => false], $response->getStatusCode());
            if ($request->is('api/*')) {
                $response = $legacy->header('X-Legacy', '1');
            }
            $legacy->setData(['error' => $e->getMessage()]);

            return $response;
        };
    }

    /** Named a second time once it is chosen, and changed through that name. */
    public function aliasTaken(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            if ($request->is('api/*')) {
                $response = $legacy = response()->json(['ok' => false], $response->getStatusCode());
                $legacy->setData(['error' => $e->getMessage()]);
            }

            return $response;
        };
    }

    /** Named a second time after it is chosen, and changed through that name. */
    public function aliasCopied(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            if ($request->is('api/*')) {
                $response = response()->json(['ok' => false], $response->getStatusCode());
            }
            $sent = $response;
            $sent->setData(['error' => $e->getMessage()]);

            return $response;
        };
    }

    /** One of two bodies, by the exception, where the error was going to be JSON. */
    public function matchRebound(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            if ($response instanceof JsonResponse) {
                $response = match (true) {
                    $e instanceof ValidationException => response()->json(['fields' => $e->errors()], 404),
                    default => response()->json(['error' => $e->getMessage()], 404),
                };
            }

            return $response;
        };
    }

    /** A rewrite whose own status picks the next one. */
    public function statusRebound(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            if ($response->getStatusCode() === 404) {
                $response = response()->json(['first' => true], 503);
            }
            if ($response->getStatusCode() === 503) {
                $response = response()->json(['second' => true], 404);
            }

            return $response;
        };
    }

    /** A body of its own for clients that ask for JSON. */
    public function askedRebound(): callable
    {
        return function (Response $response, Throwable $e, Request $request): Response {
            if ($request->expectsJson()) {
                $response = response()->json(['error' => $e->getMessage()], $response->getStatusCode());
            }

            return $response;
        };
    }
}
