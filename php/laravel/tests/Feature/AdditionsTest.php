<?php

declare(strict_types=1);

use Docuccino\Core\Diff\DocumentDiffer;
use Docuccino\Core\Emit\UirEmitter;
use Docuccino\Laravel\Pipeline\DocumentBuilder;
use Docuccino\Laravel\Tests\Support\CountingTypeEngine;
use Docuccino\Laravel\Tests\Support\WorkbenchEngine;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router;
use Workbench\App\Http\Controllers\FormController;

/*
 * `additions`: OpenAPI written by hand, for routes the code does not have. What a file may say and what becomes of it
 * is `AdditionsTest` in core; this is the setting, and what a build makes of it.
 */
beforeEach(function (): void {
    $this->folder = base_path('docuccino-additions');
    mkdir($this->folder);
    $this->write = function (string $summary, string $name = 'later.yaml', string $path = '/api/later/{id}'): void {
        file_put_contents("{$this->folder}/{$name}", "paths:\n  {$path}:\n    get:\n      summary: {$summary}\n      responses: { '200': { description: OK } }\n");
    };
    ($this->write)('By hand');
    $this->build = static function (callable $routes): array {
        app()->forgetScopedInstances();
        app('router')->setRoutes(new RouteCollection);
        $routes(app('router'));
        $engine = new CountingTypeEngine(WorkbenchEngine::make());

        return [app(DocumentBuilder::class)->build('default', $engine), $engine];
    };
});

afterEach(function (): void {
    exec('rm -rf '.escapeshellarg($this->folder));
    removeFragmentCacheDirs('additions');
});

it('adds the routes of a folder, a file or one path without its list', function (mixed $setting): void {
    setBuild('documents.default.additions', $setting);

    $result = app(DocumentBuilder::class)->build('default', WorkbenchEngine::make());
    $operation = $result->document->toArray()['paths']['/api/later/{id}']['get'];

    expect($operation['summary'])->toBe('By hand')
        ->and($operation['x-docuccino']['provenance'][0]['source'])->toBe(['file' => 'docuccino-additions/later.yaml', 'line' => 3])
        ->and(array_filter($result->diagnostics, static fn ($diagnostic): bool => str_starts_with($diagnostic->code, 'additions.')))->toBe([]);
})->with([
    'a folder' => [['docuccino-additions']],
    'a file' => [['docuccino-additions/later.yaml']],
    'no list' => ['docuccino-additions'],
]);

it('adds to one document what that one lists, and nothing to the other', function (): void {
    ($this->write)('Shared', 'shared.yaml', '/api/shared');
    $base = documentSettings('default');
    setDocuments([
        'one' => [...$base, 'additions' => ['docuccino-additions/later.yaml', 'docuccino-additions/shared.yaml']],
        'two' => [...$base, 'additions' => ['docuccino-additions/shared.yaml']],
        'three' => $base,
    ]);
    $added = static fn (string $key): array => array_values(array_intersect(
        array_keys(app(DocumentBuilder::class)->build($key, WorkbenchEngine::make())->document->toArray()['paths']),
        ['/api/later/{id}', '/api/shared'],
    ));

    expect($added('one'))->toBe(['/api/later/{id}', '/api/shared'])
        ->and($added('two'))->toBe(['/api/shared'])
        ->and($added('three'))->toBe([]);
});

it('publishes an edited file from a warm build as a cold one does, and says the same of it', function (): void {
    setBuild('documents.default.additions', ['docuccino-additions', 'docuccino-gone.yaml']);
    $routes = static function (Router $router): void {
        $router->get('api/forms', [FormController::class, 'index']);
    };

    fragmentCacheDir('additions');
    ($this->build)($routes);
    ($this->write)('Edited');
    ($this->write)('Mine', 'taken.yaml', '/api/forms');
    [$warm, $warmEngine] = ($this->build)($routes);
    fragmentCacheDir('additions');
    [$cold, $coldEngine] = ($this->build)($routes);

    expect((new UirEmitter)->emit($warm->document))->toBe((new UirEmitter)->emit($cold->document))
        ->and(diagnosticRecords($warm->diagnostics))->toBe(diagnosticRecords($cold->diagnostics))
        ->and($warm->document->toArray()['paths']['/api/later/{id}']['get']['summary'])->toBe('Edited')
        ->and(diagnosticsCoded($warm->diagnostics, 'additions.already-documented'))->toHaveCount(1)
        ->and(diagnosticsCoded($warm->diagnostics, 'additions.missing'))->toHaveCount(1)
        // The code was not read again for it.
        ->and($warmEngine->analyzeCount)->toBeLessThan($coldEngine->analyzeCount);
});

it('keeps a route the same route when the code takes it over', function (): void {
    setBuild('documents.default.additions', ['docuccino-additions']);
    $byHand = ($this->build)(static function (Router $router): void {})[0]->document;
    exec('rm '.escapeshellarg("{$this->folder}/later.yaml"));
    $byCode = ($this->build)(static function (Router $router): void {
        $router->get('api/later/{form}', [FormController::class, 'index']);
    })[0]->document;

    $codes = array_map(static fn ($change): string => $change->code, (new DocumentDiffer)->diff($byHand, $byCode)->changes);

    expect($byHand->toArray()['paths']['/api/later/{id}']['get']['x-docuccino']['id'])->toBe($byCode->toArray()['paths']['/api/later/{form}']['get']['x-docuccino']['id'])
        ->and(implode(' ', $codes))->toContain('operation.')->not->toContain('operation.removed');
});

it('reads nothing outside the project', function (string $path): void {
    setBuild('documents.default.additions', [$path]);
    $result = app(DocumentBuilder::class)->build('default', WorkbenchEngine::make());

    expect(diagnosticsCoded($result->diagnostics, 'additions.escapes-base-path'))->toHaveCount(1);
})->with(['/etc/hosts', '../../elsewhere.yaml']);

it('leaves a route out of the version of the API that had not got it yet', function (string $version, bool $there): void {
    app()->setBasePath(dirname(__DIR__, 2));
    setDocuments(['v' => [
        'info' => ['title' => 'Forms API', 'version' => $version],
        'routes' => ['include' => ['api/versioned-forms']],
        'additions' => ['tests/Fixtures/Additions'],
        'api_version' => ['changes' => ['tests/Fixtures/Versioning/OperationAdded'], 'header' => 'X-Api-Version'],
    ]]);
    $operation = app(DocumentBuilder::class)->build('v', WorkbenchEngine::make())->document->toArray()['paths']['/api/versioned-forms/archived']['get'] ?? null;

    expect($operation !== null)->toBe($there);
    if ($there) {
        expect(json_encode($operation['parameters']))->toContain('XApiVersion');
    }
})->with([['2026-06-01', false], ['2026-09-01', true]]);
