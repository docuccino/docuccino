<?php

declare(strict_types=1);

use Docuccino\Core\Emit\UirEmitter;
use Docuccino\Core\Inference\TypeEngine;
use Docuccino\Laravel\Tests\Fixtures\RouteBindings\BindingController;
use Docuccino\Laravel\Tests\Fixtures\RouteConstraints\ConstraintController;
use Docuccino\Laravel\Tests\Support\BundledBuild;
use Docuccino\Laravel\Tests\Support\WorkbenchEngine;
use Illuminate\Routing\Router;

/*
 * The parameters of an operation, written as a bundle and read back: the same document and the same diagnostics,
 * whoever found each part of one and whatever it overruled.
 */
beforeEach(function (): void {
    app()->instance(TypeEngine::class, WorkbenchEngine::make());

    /** @var Router $router */
    $router = app('router');
    // Typed by what is bound, by a constraint, by both in turn, and by neither.
    $router->get('api/path/statuses/{status}', [BindingController::class, 'status']);
    $router->get('api/path/priorities/{priority}', [BindingController::class, 'priority']);
    $router->get('api/path/widgets/{widget}', [BindingController::class, 'widget'])->withTrashed();
    $router->get('api/path/blanks/{blank}', [BindingController::class, 'blank'])->whereUuid('blank');
    $router->get('api/path/pinned/{blank}', [BindingController::class, 'pinnedBlank']);
    $router->get('api/path/numbers/{item}', [ConstraintController::class, 'item'])->whereNumber('item');
    $router->get('api/path/states/{item}', [ConstraintController::class, 'item'])->whereIn('item', ['draft', 'published']);
    $router->get('api/path/versions/{item}', [ConstraintController::class, 'item'])->whereIn('item', ['v1.0', 'v2.0']);
    $router->get('api/path/declared/{item}', [ConstraintController::class, 'declared'])->whereNumber('item');
    $router->get('api/path/described/{item}', [ConstraintController::class, 'described'])->whereAlpha('item');
    $router->get('api/path/pages/{item?}', [ConstraintController::class, 'item'])->defaults('item', 'home');

    setDocuments(['path' => ['info' => ['title' => 'Paths', 'version' => '1.0.0'], 'routes' => ['include' => ['api/path/*']]]]);
});

afterEach(function (): void {
    removeFragmentCacheDirs('parameter-facts');
});

it('builds the same document from its facts, cold, warm and in parallel', function (string $key, array $finders): void {
    expectSameFromBundle($key, 'parameter-facts', $finders);
})->with([
    'of a path' => ['path', ['route-binding.untyped', 'route-constraint.unportable']],
]);

/** Without this the test above would pass on a stand-in that ignored what it was given. */
it('builds another document from a bundle with none of the facts', function (string $key, string $producer): void {
    [$json, $direct] = BundledBuild::collect($key);
    $bundle = json_decode($json);
    $taken = 0;
    foreach ($bundle->operations as $operation) {
        $kept = array_values(array_filter($operation->facts, static fn (stdClass $fact): bool => $fact->fact !== 'parameter' || $fact->producer !== $producer));
        $taken += count($operation->facts) - count($kept);
        $operation->facts = $kept;
    }

    // A path parameter that nothing requires any more is a problem, so none is looked for.
    BundledBuild::standIn(BundledBuild::read((string) json_encode($bundle), $key));

    expect($taken)->toBeGreaterThan(0)
        ->and((new UirEmitter)->emit(generateDocument(key: $key)->document))->not->toBe($direct[0]);
})->with([
    'found of a binding or a constraint' => ['path', 'inference'],
    'found of the path alone' => ['path', 'fallback'],
]);

/** What a value a request may send is has to be the same set, however the fact of it was written. */
it('states a closed set of values whole, and no set it could not read', function (): void {
    setDocuments(['path' => [...documentSettings('path'), 'representation' => ['enums' => ['naming' => 'none']]]]);
    $facts = [];
    foreach (json_decode(BundledBuild::collect('path')[0], true)['operations'] as $operation) {
        $facts[basename(dirname($operation['path']))] = $operation['facts'];
    }
    $text = ['kind' => 'scalar', 'scalar' => 'string'];

    expect(array_column($facts['states'], 'type'))->toBe([$text])
        ->and(array_merge(...array_column($facts['states'], 'constraints')))->toBe([['is' => 'oneOf', 'values' => ['draft', 'published'], 'closed' => true]])
        // The router also answers `v1x0`, so these two are not all it accepts.
        ->and(array_column($facts['versions'], 'type'))->toBe([$text])
        ->and(array_merge(...array_column($facts['versions'], 'constraints')))->toBe([])
        ->and(array_column($facts['statuses'], 'type'))->toBe([['kind' => 'ref', 'type' => 'WidgetStatus']]);
});
