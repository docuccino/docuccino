<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/** Renderers whose `match` arms call what their own condition says the exception has. */
final class ArmScopedRenderer
{
    private const string CONFLICT = ConflictHttpException::class;

    public function tested(Throwable $e): JsonResponse
    {
        return match (true) {
            $e instanceof ValidationException => response()->json(['status' => $e->status, 'errors' => $e->errors()], 422),
            $e instanceof ConflictHttpException, $e instanceof NotFoundHttpException => response()->json(['status' => $e->getStatusCode(), 'known' => true], 400),
            $e instanceof HttpExceptionInterface => response()->json(['status' => $e->getStatusCode(), 'detail' => $e->getMessage()], 400),
            default => response()->json(['status' => 500], 500),
        };
    }

    public function named(Throwable $e): JsonResponse
    {
        return match ($e::class) {
            ConflictHttpException::class => response()->json(['status' => $e->getStatusCode(), 'conflict' => true], 409),
            ValidationException::class, NotFoundHttpException::class => response()->json(['detail' => $e->getMessage()], 404),
            default => response()->json(['status' => 500], 500),
        };
    }

    public function namedByFunction(Throwable $e): JsonResponse
    {
        return match (get_class($e)) {
            HttpException::class => response()->json(['refused' => true], 400),
            ConflictHttpException::class => response()->json(['status' => $e->getStatusCode(), 'conflict' => true], 409),
            default => response()->json(['status' => 500], 500),
        };
    }

    /** An arm testing more than the class, which a conflict passes only by half. */
    public function gated(Throwable $e): JsonResponse
    {
        return match (true) {
            $e instanceof HttpException && $e->getStatusCode() === 404 => response()->json(['code' => $e->getStatusCode()], $e->getStatusCode()),
            $e instanceof HttpException => response()->json(['code' => $e->getStatusCode()], $e->getStatusCode()),
            default => response()->json(['code' => 500], 500),
        };
    }

    /** The exception compared is the one behind the one thrown. */
    public function unwrapped(Throwable $e): JsonResponse
    {
        $e = $e->getPrevious() ?? $e;

        return match ($e::class) {
            ConflictHttpException::class => response()->json(['conflict' => true], 409),
            default => response()->json(['status' => 500], 500),
        };
    }

    /** Class names written as strings: the first is no class's name as PHP spells it. */
    public function namedByValue(Throwable $e): JsonResponse
    {
        return match ($e::class) {
            'symfony\\component\\httpkernel\\exception\\conflicthttpexception' => response()->json(['never' => true], 400),
            'Symfony\\Component\\HttpKernel\\Exception\\NotFoundHttpException' => response()->json(['missing' => true], 404),
            self::CONFLICT => response()->json(['conflict' => true], 409),
            default => response()->json(['status' => 500], 500),
        };
    }

    /** An arm leaving its exception to the framework. */
    public function left(Throwable $e): ?JsonResponse
    {
        return match ($e::class) {
            NotFoundHttpException::class => null,
            default => response()->json(['status' => 500], 500),
        };
    }

    /** The class `abort(404)` throws, below the classes it could be taken for. */
    public function missing(Throwable $e): JsonResponse
    {
        return match ($e::class) {
            NotFoundHttpException::class => response()->json(['missing' => true], 404),
            default => response()->json(['status' => 500], 500),
        };
    }

    public function missingTested(Throwable $e): JsonResponse
    {
        return match (true) {
            $e instanceof NotFoundHttpException => response()->json(['missing' => true], 404),
            default => response()->json(['status' => 500], 500),
        };
    }

    public function missingFirst(Throwable $e): JsonResponse
    {
        if ($e instanceof NotFoundHttpException) {
            return response()->json(['missing' => true], 404);
        }

        return response()->json(['status' => 500], 500);
    }

    /** The default first, as in the three below. */
    public function defaultFirst(Throwable $e): JsonResponse
    {
        return match ($e::class) {
            default => response()->json(['status' => 500], 500),
            ConflictHttpException::class => response()->json(['conflict' => true], 409),
        };
    }

    /** Compared by the parent of its class, not by its class. */
    public function namedByParent(Throwable $e): JsonResponse
    {
        return match (get_parent_class($e)) {
            HttpException::class => response()->json(['refused' => true], 400),
            default => response()->json(['status' => 500], 500),
        };
    }

    public function defaultBeforeStatus(HttpException $e): JsonResponse
    {
        return match ($e->getStatusCode()) {
            default => response()->json(['status' => 500], 500),
            404 => response()->json(['missing' => true], 404),
        };
    }

    public function defaultBeforeMessage(Throwable $e): JsonResponse
    {
        return match (true) {
            default => response()->json(['status' => 500], 500),
            $e->getMessage() === 'x' => response()->json(['refused' => true], 400),
        };
    }

    public function defaultBeforeParent(Throwable $e): JsonResponse
    {
        return match (get_parent_class($e)) {
            default => response()->json(['status' => 500], 500),
            RuntimeException::class => response()->json(['refused' => true], 400),
        };
    }

    /** Answers for an exception of its own. */
    public function wrapped(Throwable $e): JsonResponse
    {
        $e = new ConflictHttpException('Wrapped.', $e);

        return response()->json(['detail' => $e->getMessage()], 409);
    }
}
