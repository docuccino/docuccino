<?php

declare(strict_types=1);

namespace Docuccino\Inference\PhpStan\Tests\Integration;

use Docuccino\Inference\PhpStan\Tests\Support\FixtureRunner;

/**
 * Fragment-cache soundness for what is read through a model: the type of `$keeper->guild->title` is written in
 * two models the body names neither of, and the fragment has to go stale when either changes.
 */
it('goes stale when a model a value is read through changes', function (string $class, string $method, array $models): void {
    ensureFixtureAvailable(FixtureRunner::available());
    /** @var list<string> $dependencies */
    $dependencies = FixtureRunner::analyze('app/Http/'.$class.'.php', 'App\\Http\\'.str_replace('/', '\\', $class), $method)['dependencyFiles'];

    foreach ($models as $model) {
        expect(fragmentAcrossDependencyEdit($dependencies, 'app/Models/'.$model.'.php'))->toBe(['warm' => true, 'staleAfterEdit' => true], $model);
    }
})->with([
    // The relation of the crate does not say it gives a keeper.
    'a resource' => ['Resources/CrateResource', 'toArray', ['Crate', 'Keeper', 'Guild']],
    'an action' => ['Controllers/CrateController', 'show', ['Keeper', 'Guild']],
    'an action that hands on what a model gives' => ['Controllers/CrateMarksController', 'show', ['Keeper', 'Marks']],
])->group('fixture');
