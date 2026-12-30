<?php

declare(strict_types=1);

use Docuccino\Attributes\IgnoreResponse;
use Docuccino\Core\Inference\ActionAnalysis;
use Docuccino\Core\Inference\DType\ArrayShapeField;
use Docuccino\Core\Inference\DType\ArrayShapeT;
use Docuccino\Core\Inference\DType\ClassT;
use Docuccino\Core\Inference\DType\LiteralT;
use Docuccino\Core\Inference\DType\ScalarT;
use Docuccino\Core\Inference\ReturnSite;
use Docuccino\Core\Inference\SourceLocation;
use Docuccino\Core\Inference\ThrowConfidence;
use Docuccino\Core\Inference\ThrowDisposition;
use Docuccino\Core\Inference\ThrownException;
use Docuccino\Core\Inference\TypeEngine;
use Docuccino\Inference\PhpStan\Tests\Support\FixtureRunner;
use Docuccino\Laravel\Tests\Support\WorkbenchEngine;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Router;
use Symfony\Component\HttpKernel\Exception\LockedHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * An application that answers a throttled request with a response of its own: each row is sent through real
 * Laravel and set beside what the document says of the same route.
 */
final class ThrottledElsewhereController
{
    public function open(): JsonResponse
    {
        return new JsonResponse(['ok' => true]);
    }

    #[IgnoreResponse(423)]
    public function withoutLocked(): JsonResponse
    {
        return new JsonResponse(['ok' => true]);
    }

    #[IgnoreResponse(429)]
    public function withoutThrottled(): JsonResponse
    {
        return new JsonResponse(['ok' => true]);
    }
}

beforeEach(function (): void {
    /** @var Router $router */
    $router = app('router');
    foreach (['open', 'withoutLocked', 'withoutThrottled'] as $action) {
        $router->get('api/elsewhere/'.$action, [ThrottledElsewhereController::class, $action])->middleware('throttle:1,1');
    }

    /** @return array<string, array<string, mixed>> the refusals of one action, by status, resolved, with their body's members */
    $this->refusals = static function (string $action = 'open', array $callables = []): array {
        app()->instance(TypeEngine::class, WorkbenchEngine::make($callables));
        $document = generateDocument()->document->toArray();

        $refusals = [];
        foreach ($document['paths']['/api/elsewhere/'.$action]['get']['responses'] ?? [] as $status => $response) {
            if ((int) $status >= 400) {
                $response = resolveResponse($document, $response);
                $schema = resolveSchema($document, $response['content']['application/json']['schema'] ?? []);
                $refusals[(string) $status] = [...$response, 'members' => array_keys($schema['properties'] ?? [])];
            }
        }

        return $refusals;
    };

    // The status and whether the throttle's headers are on the response a refused request is really sent.
    $this->sent = function (): array {
        $this->getJson('api/elsewhere/open')->assertOk();
        $refused = $this->getJson('api/elsewhere/open');

        return [(string) $refused->status(), $refused->headers->has('Retry-After') || $refused->headers->has('X-RateLimit-Limit')];
    };

    // A render callback answering the throttle at `$status`, and what the engine reads of it.
    $this->rendering = static function (int $status): array {
        $symbol = registerRenderCallback(
            static fn (ThrottleRequestsException $e) => response()->json(['error' => 'locked'], $status),
            ThrottleRequestsException::class,
        );

        return [$symbol => new ActionAnalysis(returns: [new ReturnSite(
            new ClassT(JsonResponse::class, [new ArrayShapeT([new ArrayShapeField('error', ScalarT::string())]), new LiteralT($status)]),
            new SourceLocation(''),
        )])];
    };
});

it('publishes the status a renderer sends for a throttled request, without the throttle headers', function (): void {
    $refusals = ($this->refusals)('open', ($this->rendering)(423));

    expect(($this->sent)())->toBe(['423', false])
        ->and(array_map('strval', array_keys($refusals)))->toBe(['423'])
        ->and($refusals['423'])->not->toHaveKey('headers')
        ->and($refusals['423']['members'])->toBe(['error']);
});

it('publishes the exception a throttle is mapped to, without the throttle headers', function (string $target, string $status): void {
    $symbol = registerExceptionMap(ThrottleRequestsException::class, static fn (ThrottleRequestsException $e) => new $target, ThrottleRequestsException::class);
    $refusals = ($this->refusals)('open', [$symbol => new ActionAnalysis(
        returns: [new ReturnSite(new ClassT($target), new SourceLocation(''))],
        throws: [new ThrownException($target, null, [], ThrowConfidence::Certain, ThrowDisposition::Signal)],
    )]);

    expect(($this->sent)())->toBe([$status, false])
        ->and(array_map('strval', array_keys($refusals)))->toBe([$status])
        ->and($refusals[$status])->not->toHaveKey('headers');
})->with([
    'another status' => [LockedHttpException::class, '423'],
    // The same number, and still not the response the throttle builds: the translation carries no headers.
    'the same status' => [TooManyRequestsHttpException::class, '429'],
]);

it('keeps the 429 and its headers where nothing answers the throttle otherwise', function (): void {
    $refusals = ($this->refusals)();

    expect(($this->sent)())->toBe(['429', true])
        ->and(array_map('strval', array_keys($refusals)))->toBe(['429'])
        ->and($refusals['429']['headers'])->toHaveKeys(['Retry-After', 'X-RateLimit-Limit']);
});

it('drops the response an ignore names by the status really sent', function (): void {
    $callables = ($this->rendering)(423);

    expect(($this->refusals)('withoutLocked', $callables))->toBe([])
        // Nothing is sent at 429, so ignoring it takes nothing away.
        ->and(array_map('strval', array_keys(($this->refusals)('withoutThrottled', $callables))))->toBe(['423']);
});

it('drops the 429 an ignore names, and only that, where nothing else answers', function (): void {
    expect(($this->refusals)('withoutThrottled'))->toBe([])
        ->and(array_map('strval', array_keys(($this->refusals)('withoutLocked'))))->toBe(['429']);
});

it('publishes the same on a warm build', function (): void {
    $callables = ($this->rendering)(423);
    $route = static fn (Router $router) => $router->get('api/elsewhere/warm', [ThrottledElsewhereController::class, 'open'])->middleware('throttle:1,1');

    $warm = assertWarmEqualsCold($route, $route, static fn (): TypeEngine => WorkbenchEngine::make($callables))->document->toArray();

    expect(array_map('strval', array_keys($warm['paths']['/api/elsewhere/warm']['get']['responses'])))->toContain('423')->not->toContain('429');
});

it('publishes what the real engine reads the application answering a throttle with', function (string $file, bool $isMap): void {
    ensureFixtureAvailable(FixtureRunner::available());

    $lines = explode("\n", (string) file_get_contents(FixtureRunner::path($file)));
    $line = array_key_first(array_filter($lines, static fn (string $text): bool => str_contains($text, 'function throttledAsLocked('))) + 3;
    $symbol = $isMap
        ? registerExceptionMap(ThrottleRequestsException::class, static fn (ThrottleRequestsException $e) => new LockedHttpException, ThrottleRequestsException::class)
        : array_key_first(($this->rendering)(423));

    $refusals = ($this->refusals)('open', [$symbol => ActionAnalysis::fromArray(FixtureRunner::analyzeCallable(
        $file, '', '', line: $line, param: 'e', narrowType: ThrottleRequestsException::class, returnsExceptions: $isMap,
    ))]);

    expect(array_map('strval', array_keys($refusals)))->toBe(['423'])
        ->and($refusals['423'])->not->toHaveKey('headers')
        ->and($refusals['423']['members'])->toBe($isMap ? ['message'] : ['error', 'retry']);
})->with([
    'a render callback' => ['app/Exceptions/RenderCallbacks.php', false],
    'an exception map' => ['app/Exceptions/ExceptionMappers.php', true],
])->group('fixture');
