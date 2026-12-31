<?php

declare(strict_types=1);

use Docuccino\Core\Diagnostics\Diagnostic;
use Docuccino\Core\Emit\UirEmitter;
use Docuccino\Core\Inference\ActionAnalysis;
use Docuccino\Core\Inference\DType\ArrayShapeField;
use Docuccino\Core\Inference\DType\ArrayShapeT;
use Docuccino\Core\Inference\DType\ClassT;
use Docuccino\Core\Inference\DType\LiteralT;
use Docuccino\Core\Inference\DType\ScalarT;
use Docuccino\Core\Inference\Frame;
use Docuccino\Core\Inference\ReturnSite;
use Docuccino\Core\Inference\SourceLocation;
use Docuccino\Core\Inference\ThrowConfidence;
use Docuccino\Core\Inference\ThrowDisposition;
use Docuccino\Core\Inference\ThrownException;
use Docuccino\Core\Inference\TypeEngine;
use Docuccino\Inference\PhpStan\Tests\Support\FixtureRunner;
use Docuccino\Laravel\Tests\Fixtures\Middleware\RequireMaintenanceKey;
use Docuccino\Laravel\Tests\Fixtures\Middleware\RequireTenant;
use Docuccino\Laravel\Tests\Support\WorkbenchEngine;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Router;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Workbench\App\Http\Controllers\FormController;

/**
 * What the application's own middleware turns a request away with. The engine's reading of a `handle()` is
 * stubbed here, and pinned for a real one at the end.
 */
function ownMiddlewareEngine(): Closure
{
    $location = new SourceLocation('');
    $json = static fn (string $key, int $status): ReturnSite => new ReturnSite(
        new ClassT('Illuminate\\Http\\JsonResponse', [new ArrayShapeT([new ArrayShapeField($key, ScalarT::string())]), new LiteralT($status)]),
        $location,
    );
    $aborts = static fn (int $status): ThrownException => new ThrownException(HttpException::class, $status, [], ThrowConfidence::Certain, ThrowDisposition::Signal);

    return static fn (): TypeEngine => WorkbenchEngine::make(analysisOverrides: [
        RequireTenant::class.'::handle' => new ActionAnalysis(
            // Handing on the action's response, and refusing with one of its own.
            returns: [new ReturnSite(new ClassT('Symfony\\Component\\HttpFoundation\\Response'), $location), $json('tenant', 409), $json('fine', 200)],
            throws: [$aborts(403)],
        ),
        RequireMaintenanceKey::class.'::handle' => new ActionAnalysis(returns: [$json('key', 409)], throws: [$aborts(423)]),
    ]);
}

/** @return array<array-key, array<string, mixed>> */
function ownMiddlewareResponses(callable $routes, string $path): array
{
    return emittedArray(localityBuild($routes, ownMiddlewareEngine()))['paths'][$path]['get']['responses'];
}

it('documents what a route\'s own middleware aborts and answers with', function (string $middleware): void {
    $responses = ownMiddlewareResponses(static function (Router $router) use ($middleware): void {
        $router->aliasMiddleware('tenant', RequireTenant::class);
        $router->middlewareGroup('desk', ['tenant:any']);
        $router->get('api/zz-open', [FormController::class, 'index']);
        $router->get('api/zz-tenant', [FormController::class, 'index'])->middleware($middleware);
    }, '/api/zz-tenant');

    expect($responses)->toHaveKeys([403, 409])
        ->and(array_keys($responses[409]['content']['application/json']['schema']['properties']))->toBe(['tenant'])
        // Its other returns are the action's answer, or may be, and add nothing to it.
        ->and(json_encode($responses[200]))->not->toContain('fine');
})->with([
    'by class' => [RequireTenant::class],
    'with arguments' => [RequireTenant::class.':read,write'],
    'by alias' => ['tenant'],
    'in a group' => ['desk'],
]);

it('leaves a route without it, or that excludes it, alone', function (): void {
    $document = emittedArray(localityBuild(static function (Router $router): void {
        $router->get('api/zz-open', [FormController::class, 'index']);
        $router->middleware(RequireTenant::class)->group(function (Router $router): void {
            $router->get('api/zz-excluded', [FormController::class, 'index'])->withoutMiddleware(RequireTenant::class);
        });
    }, ownMiddlewareEngine()));

    expect(array_keys($document['paths']['/api/zz-excluded']['get']['responses']))->toBe(array_keys($document['paths']['/api/zz-open']['get']['responses']))
        ->and($document['paths']['/api/zz-open']['get']['responses'])->not->toHaveKey(409);
});

it('documents what two middleware answer at one status as either body', function (): void {
    $responses = ownMiddlewareResponses(static fn (Router $router) => $router->get('api/zz-both', [FormController::class, 'index'])
        ->middleware([RequireTenant::class, RequireMaintenanceKey::class]), '/api/zz-both');

    expect($responses)->toHaveKeys([403, 409, 423])
        ->and(json_encode($responses[409]['content']['application/json']['schema']))->toContain('"tenant"')->toContain('"key"')
        ->and($responses[409]['content']['application/json']['schema'])->toHaveKey('anyOf');
});

it('documents what a global middleware refuses on every route, and keys a warm build on it', function (): void {
    $dir = fragmentCacheDir('own-middleware');
    $routes = static fn (Router $router) => $router->get('api/zz-open', [FormController::class, 'index']);
    $statuses = static fn ($result): array => array_keys(emittedArray($result)['paths']['/api/zz-open']['get']['responses']);

    $before = localityBuild($routes, ownMiddlewareEngine());
    app(Kernel::class)->pushMiddleware(RequireMaintenanceKey::class);
    $after = localityBuild($routes, ownMiddlewareEngine());
    $warm = localityBuild($routes, ownMiddlewareEngine(), $counting);

    expect($statuses($before))->not->toContain(423)
        ->and($statuses($after))->toContain(423)->toContain(409)
        ->and($counting->analyzeCount)->toBe(0)
        ->and((new UirEmitter)->emit($warm->document))->toBe((new UirEmitter)->emit($after->document));

    removeFragmentCacheDirs('own-middleware');
});

it('rebuilds a route when its middleware, a parent of that or a global one changes, and only then', function (string $changed): void {
    $dir = fragmentCacheDir('middleware-files');
    mkdir($dir, recursive: true);
    $name = ucfirst($changed).getmypid();
    $handle = 'public function handle($request, $next) { abort_unless($request->isJson(), $this->status()); return $next($request); }';
    file_put_contents($dir.'/parent.php', "<?php abstract class Refuses{$name} { {$handle} abstract protected function status(): int; }");
    file_put_contents($dir.'/middleware.php', "<?php class Locked{$name} extends Refuses{$name} { protected function status(): int { return 423; } }");
    file_put_contents($dir.'/global.php', "<?php class Global{$name} { {$handle} protected function status(): int { return 409; } }");
    array_map(static fn (string $file) => require $dir.'/'.$file.'.php', ['parent', 'middleware', 'global']);
    app(Kernel::class)->pushMiddleware('Global'.$name);

    $build = static function () use ($name): array {
        $result = localityBuild(static fn (Router $router) => $router->get('api/zz-locked', [FormController::class, 'index'])->middleware('Locked'.$name), ownMiddlewareEngine(), $counting);

        return [(new UirEmitter)->emit($result->document), $counting->analyzeCount];
    };

    [$cold] = $build();
    [$warm, $analysed] = $build();
    file_put_contents($dir.'/'.$changed.'.php', ' // changed', FILE_APPEND);
    [, $again] = $build();

    expect($warm)->toBe($cold)
        ->and($analysed)->toBe(0)
        ->and($again)->toBeGreaterThan(0);

    removeFragmentCacheDirs('middleware-files');
})->with(['middleware', 'parent', 'global']);

it('leaves out a refusal whose status nobody read, and tells the author of one they wrote', function (): void {
    $unread = static fn (string $file): Closure => static fn (): TypeEngine => WorkbenchEngine::make(analysisOverrides: [
        RequireTenant::class.'::handle' => new ActionAnalysis(throws: [
            new ThrownException(HttpException::class, null, [new Frame('RequireTenant::handle', new SourceLocation($file, 7))], ThrowConfidence::Certain, ThrowDisposition::Signal),
        ]),
    ]);
    $routes = static function (Router $router): void {
        $router->get('api/zz-open', [FormController::class, 'index']);
        $router->get('api/zz-tenant', [FormController::class, 'index'])->middleware(RequireTenant::class);
        // Said once, however many routes the middleware is on.
        $router->get('api/zz-tenants', [FormController::class, 'index'])->middleware(RequireTenant::class);
    };
    $codes = static fn ($result): array => array_values(array_filter(array_map(static fn (Diagnostic $diagnostic): string => $diagnostic->code, $result->diagnostics), static fn (string $code): bool => str_starts_with($code, 'middleware.')));

    fragmentCacheDir('unread-refusal');
    $own = localityBuild($routes, $unread((string) (new ReflectionClass(RequireTenant::class))->getFileName()));
    $warm = localityBuild($routes, $unread((string) (new ReflectionClass(RequireTenant::class))->getFileName()), $counting);
    fragmentCacheDir('unread-refusal');
    $packaged = localityBuild($routes, $unread(base_path('vendor/acme/tenancy/RequireTenant.php')));
    $paths = emittedArray($own)['paths'];

    expect(array_keys($paths['/api/zz-tenant']['get']['responses']))->toBe(array_keys($paths['/api/zz-open']['get']['responses']))
        ->and(emittedArray($own)['components'] ?? [])->toBe(emittedArray($packaged)['components'] ?? [])
        ->and($codes($own))->toBe(['middleware.status-unread'])
        ->and($codes($warm))->toBe(['middleware.status-unread'])
        ->and($counting->analyzeCount)->toBe(0)
        ->and($codes($packaged))->toBe([]);

    removeFragmentCacheDirs('unread-refusal');
});

it('publishes no error of a middleware where the document wants none', function (): void {
    setDocuments(['default' => ['info' => ['title' => 'Forms', 'version' => '1.0.0'], 'routes' => ['include' => ['api/*']], 'error_responses' => 'none']]);
    $responses = ownMiddlewareResponses(static fn (Router $router) => $router->get('api/zz-tenant', [FormController::class, 'index'])->middleware(RequireTenant::class), '/api/zz-tenant');

    expect(array_keys($responses))->toBe([200]);
});

it('reads what a real middleware refuses with, beside the response it hands on', function (): void {
    $analysis = ActionAnalysis::fromArray(FixtureRunner::analyze('app/Http/Middleware/RequireStaff.php', 'App\\Http\\Middleware\\RequireStaff', 'handle'));

    $throws = array_values(array_filter($analysis->throws, static fn (ThrownException $throw): bool => $throw->disposition === ThrowDisposition::Signal));
    $status = static fn (ReturnSite $return): mixed => $return->type instanceof ClassT && ($return->type->typeArgs[1] ?? null) instanceof LiteralT ? $return->type->typeArgs[1]->value : null;

    // The handed-on response states no status, which is what tells it from the refusal.
    expect(array_map(static fn (ThrownException $throw): ?int => $throw->httpStatusHint, $throws))->toBe([403])
        ->and(array_map($status, $analysis->returns))->toBe([409, null]);
})->group('fixture');

it('reads no status off an abstract parent or an argument, and says where each refusal is written', function (string $middleware, array $refusals): void {
    $analysis = ActionAnalysis::fromArray(FixtureRunner::analyze('app/Http/Middleware/'.$middleware.'.php', 'App\\Http\\Middleware\\'.$middleware, 'handle'));
    $throws = array_values(array_filter($analysis->throws, static fn (ThrownException $throw): bool => $throw->disposition === ThrowDisposition::Signal));

    expect(array_map(static fn (ThrownException $throw): array => [$throw->httpStatusHint, $throw->callChain[0]->location->line], $throws))->toBe($refusals);
})->with([
    'the parent, whose subclass states 423' => ['RefusesRequests', [[null, 19]]],
    'the argument, after one with a status' => ['RefuseWith', [[415, 20], [null, 22]]],
])->group('fixture');
