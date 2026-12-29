<?php

declare(strict_types=1);

use Docuccino\Core\Diagnostics\Diagnostic;
use Docuccino\Core\Inference\ActionAnalysis;
use Docuccino\Core\Inference\TypeEngine;
use Docuccino\Core\Pipeline\BuildWorkers;
use Docuccino\Core\Tests\Support\StubTypeEngine;
use Docuccino\Laravel\Facades\Docuccino;
use Docuccino\Laravel\Tests\Fixtures\BuildFailure\ThrowingExtension;
use Docuccino\Laravel\Tests\Support\ThrowingTypeEngine;
use Docuccino\Laravel\Tests\Support\WorkbenchEngine;
use Workbench\App\Http\Controllers\BrokenController;
use Workbench\App\Http\Controllers\FormController;

afterEach(function (): void {
    removeFragmentCacheDirs('route-build-failure');
    removeFragmentCacheDirs('route-build-failure-workers');
});

it('says what an action that is not there names', function (string|array $action, string $why, string $building): void {
    bindStubEngine();
    app('router')->get('api/zz-absent', $action);

    $failure = buildFailureOf('GET /api/zz-absent');

    expect($failure->message)->toBe('GET /api/zz-absent was left out of the document, because it failed to build: '.$why)
        ->and($failure->help)->toBe('Building '.$building.".\nCorrect the route, or remove it. A class that was just added or moved needs `composer dump-autoload`.");
})->with([
    'a method the controller does not have' => [[BrokenController::class, 'ghost'], BrokenController::class.' has no method ghost()', BrokenController::class.'@ghost'],
    'a controller that does not exist' => [['App\\Http\\Controllers\\GoneController', 'index'], 'its action names App\\Http\\Controllers\\GoneController, and no such class can be loaded', 'App\\Http\\Controllers\\GoneController@index'],
]);

it('names the extension that threw, the place, and never an argument', function (): void {
    bindStubEngine();
    Docuccino::extend(new ThrowingExtension);
    app('router')->get('api/zz-thrown', [FormController::class, 'index']);
    app('router')->get('api/zz-framework', static fn () => null);

    $thrown = buildFailureOf('GET /api/zz-thrown');
    $framework = buildFailureOf('GET /api/zz-framework');

    expect($thrown->message)->toEndWith('because it failed to build: The rates service refused 7 characters')
        ->and($thrown->help)->toBe(implode("\n", [
            'Building '.FormController::class.'@index, in the extension '.ThrowingExtension::class.'.',
            'Raised at tests/Fixtures/BuildFailure/ThrowingExtension.php:33.',
            'That extension is not part of Docuccino. Fix it if it is yours, or report it to the package it comes from.',
        ]))
        ->and($thrown->message.$thrown->help)->not->toContain('hunter2')
        // Raised by the framework, so the line of theirs that asked for it is the one to open.
        ->and($framework->help)->toMatch('#^Building the closure of this route, in the extension \S+ThrowingExtension\.\nRaised at vendor/laravel/framework/src/Illuminate/Container/Container\.php:\d+, reached from tests/Fixtures/BuildFailure/ThrowingExtension\.php:26\.\n#');
});

it('points at the application\'s own code where that is what threw', function (): void {
    app()->instance(TypeEngine::class, new ThrowingTypeEngine(WorkbenchEngine::make(), FormController::class.'::index'));

    // The stand-in engine is not one of Docuccino's packages, so it reads as the application's.
    expect(buildFailureOf('GET /api/forms')->help)
        ->toMatch('#^Building '.preg_quote(FormController::class).'@index\.\nRaised at tests/Support/ThrowingTypeEngine\.php:\d+\.\nThat is this application\'s code, #');
});

it('owns up to a throw of its own, and says what to report', function (): void {
    $analysis = (new ReflectionClass(ActionAnalysis::class))->newInstance(diagnostics: ['not a diagnostic']);
    app()->instance(TypeEngine::class, new StubTypeEngine([FormController::class.'::index' => $analysis]));

    expect(buildFailureOf('GET /api/forms')->help)
        ->toContain("\nRaised at src/")
        ->toContain('That is Docuccino\'s own code, so this is a bug in Docuccino. Please report it at https://github.com/docuccino/docuccino/issues with this message and its code');
});

it('says the same cold, warm and in workers', function (): void {
    fragmentCacheDir('route-build-failure');
    Docuccino::extend(new ThrowingExtension);
    app('router')->get('api/zz-thrown', [FormController::class, 'index']);
    bindStubEngine();

    $said = static fn (): array => array_map(
        static fn (Diagnostic $d): array => $d->toArray(),
        diagnosticsCoded(generateDocument()->diagnostics, 'route.build-failed'),
    );

    $cold = $said();
    expect($cold)->toHaveCount(2)->and($said())->toBe($cold);

    if (BuildWorkers::forkable()) {
        fragmentCacheDir('route-build-failure-workers');
        app()->instance(BuildWorkers::class, new BuildWorkers(static fn (): int => 3));
        expect($said())->toBe($cold);
    }
});
