<?php

declare(strict_types=1);

use Docuccino\Core\Draft\OperationDraft;
use Docuccino\Core\Emit\UirEmitter;
use Docuccino\Core\Facts\FactReader;
use Docuccino\Core\Facts\ValueReader;
use Docuccino\Core\Inference\TypeEngine;
use Docuccino\Laravel\Facades\Docuccino;
use Docuccino\Laravel\Tests\Fixtures\ParameterFacts\DeclaredParametersController;
use Docuccino\Laravel\Tests\Fixtures\ParameterFacts\ObjectFilterExtension;
use Docuccino\Laravel\Tests\Fixtures\ParameterFacts\ReplacedObjectController;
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
    // Declared by attributes: each action once with a `filter` that is one object, and once with none.
    Docuccino::extend(ObjectFilterExtension::class);
    foreach (['plain', 'objects'] as $filter) {
        $router->get("api/declared/{$filter}/every/{item}", [DeclaredParametersController::class, 'every']);
        $router->get("api/declared/{$filter}/both", [DeclaredParametersController::class, 'both']);
        $router->get("api/declared/{$filter}/neither", [DeclaredParametersController::class, 'neither']);
    }
    foreach (['thenObject', 'thenObjectAlone', 'thenString', 'thenUnion'] as $action) {
        $router->get("api/declared/objects/{$action}", [ReplacedObjectController::class, $action]);
    }

    $documents = [];
    foreach (['path', 'declared'] as $key) {
        $documents[$key] = ['info' => ['title' => $key, 'version' => '1.0.0'], 'routes' => ['include' => ["api/{$key}/*"]]];
    }
    setDocuments($documents);
});

afterEach(function (): void {
    removeFragmentCacheDirs('parameter-facts');
});

it('builds the same document from its facts, cold, warm and in parallel', function (string $key, array $finders): void {
    expectSameFromBundle($key, 'parameter-facts', $finders);
})->with([
    'of a path' => ['path', ['route-binding.untyped', 'route-constraint.unportable']],
    'declared by an author' => ['declared', []],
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
    'declared by an author' => ['declared', 'attribute'],
]);

/** The first declaration of a part is the one published, and the trail lists what it overruled as it was written. */
it('keeps what a class says beneath what its action says', function (): void {
    $paths = json_decode(BundledBuild::from(BundledBuild::collect('declared')[0], 'declared')[0], true)['paths'];
    $plain = paramsByName($paths['/api/declared/plain/both']['get']);
    $objects = paramsByName($paths['/api/declared/objects/both']['get']);
    $overrode = static fn (array $of): array => array_map(
        static fn (array $entry): array => [$entry['field'], $entry['value'] ?? null],
        $of['x-docuccino']['provenance'][0]['overrode'],
    );

    expect($plain['state'])->toMatchArray(['description' => 'Of the action.', 'required' => false])
        ->and($plain['state']['schema'])->toMatchArray(['type' => 'string', 'format' => 'uuid', 'default' => 3])
        ->and($overrode($plain['state']))->toBe([['required', true], ['description', 'Of the class.']])
        ->and($overrode($plain['state']['schema']))->toBe([['type', 'integer']])
        ->and($plain['X-Tenant'])->toMatchArray(['description' => 'Of the action.', 'required' => false])
        ->and($overrode($plain['X-Tenant']))->toBe([['required', true], ['description', 'Of the class.']])
        ->and($objects)->not->toHaveKey('filter[status]')
        ->and($objects['filter']['schema']['properties']['status'])->toMatchArray(['type' => 'string', 'description' => 'Of the action.', 'example' => 'draft'])
        // One list holds every member that is required, and there what is said last is what holds.
        ->and($objects['filter']['schema']['required'])->toBe(['status']);
});

/** What replaces an object takes its members away, and leaves standing which of them the author requires. */
it('lets an object declared after its members replace them', function (string $action, array $schema): void {
    [$json, $direct] = BundledBuild::collect('declared');
    foreach ([$direct[0], BundledBuild::from($json, 'declared')[0]] as $document) {
        $filter = paramsByName(json_decode($document, true)['paths']["/api/declared/objects/{$action}"]['get'])['filter']['schema'];
        unset($filter['x-docuccino'], $filter['properties']['status']['x-docuccino']);

        expect($filter)->toEqual($schema);
    }
})->with([
    'an object' => ['thenObjectAlone', ['type' => 'object', 'properties' => ['x' => ['type' => 'integer'], 'y' => ['type' => 'integer']], 'required' => ['x', 'status']]],
    'an object, and a member again' => ['thenObject', ['type' => 'object', 'properties' => ['status' => []], 'required' => ['x', 'status', 'kept']]],
    'text' => ['thenString', ['type' => 'string', 'required' => ['status']]],
    'either of two types' => ['thenUnion', ['anyOf' => [['type' => 'integer'], ['type' => 'string']], 'required' => ['status']]],
]);

/** What is taken away is gone from the facts, so stating them again in order makes the same parameters. */
it('makes the same parameters from the facts an operation is left with', function (): void {
    $directory = fragmentCacheDir('parameter-facts');
    generateDocument(key: 'declared');
    $replayed = [];
    foreach (glob($directory.'/*.json') ?: [] as $file) {
        $fragment = json_decode((string) file_get_contents($file), true)['fragment'];
        if (! str_starts_with($fragment['path'], '/api/declared/plain/') || str_contains($fragment['path'], 'every')) {
            continue;
        }

        $operation = new OperationDraft;
        foreach ($fragment['facts'] as $index => $fact) {
            $problems = new ValueReader;
            $operation->state(FactReader::read($fact, "facts[{$index}]", $problems));
            expect($problems->problems())->toBe([]);
        }
        $replayed[basename($fragment['path'])] = $operation->parameterKeys();

        expect($operation->freeze()->toArray()['parameters'])->toEqual($fragment['operation']['parameters']);
    }

    ksort($replayed);

    expect($replayed)->toBe([
        'both' => ['cookie:theme', 'header:X-Tenant', 'query:filter[status]', 'query:state'],
        'neither' => ['cookie:theme'],
    ]);
});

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
