<?php

declare(strict_types=1);

namespace Docuccino\Inference\PhpStan\Tests\Integration;

use Docuccino\Core\Draft\OperationDraft;
use Docuccino\Core\Pipeline\FragmentCache;
use Docuccino\Core\Pipeline\OperationFragment;
use Docuccino\Inference\PhpStan\Tests\Support\FixtureEdit;
use Docuccino\Inference\PhpStan\Tests\Support\FixtureRunner;

/**
 * Fragment-cache soundness for a model's columns: Larastan types `$measure->label` from the migrations and the
 * schema dumps, and a cast column from its cast, and neither the action nor the model names those files.
 */
beforeEach(function (): void {
    ensureFixtureAvailable(FixtureRunner::available());
    $this->directory = temporaryDirectory('columns');
    $this->migration = static fn (string $columns): string => "<?php return new class extends Illuminate\\Database\\Migrations\\Migration { public function up(): void { Illuminate\\Support\\Facades\\Schema::create('measures', function (Illuminate\\Database\\Schema\\Blueprint \$table) { {$columns} }); } };";

    foreach (['app/migrations', 'modules/a/migrations', 'schema'] as $directory) {
        mkdir($this->directory.'/'.$directory, recursive: true);
    }
    FixtureEdit::write($this->directory.'/app/migrations/1.php', ($this->migration)('$table->string("label"); $table->string("weight"); $table->string("length");'));
    FixtureEdit::write($this->directory.'/modules/a/migrations/2.php', '<?php');
    FixtureEdit::write($this->directory.'/phpstan.neon', <<<NEON
        parameters:
            databaseMigrationsPath: ['{$this->directory}/app/migrations', '{$this->directory}/modules/*/migrations']
            squashedMigrationsPath: ['{$this->directory}/schema']
        NEON);

    $analysis = FixtureRunner::analyzeWithConfig('app/Http/Controllers/MeasureController.php', 'App\\Http\\Controllers\\MeasureController', 'show', $this->directory.'/phpstan.neon');
    expect(json_encode($analysis['returns']))->toContain('{"key":"label","type":{"kind":"scalar","scalar":"string"}');
    $this->dependencies = $analysis['dependencyFiles'];
});

afterEach(function (): void {
    removeTemporaryDirectory($this->directory ?? null);
});

it('goes stale when what the columns are read from changes', function (string $file, ?string $contents): void {
    $cache = fn (): FragmentCache => new FragmentCache(true, $this->directory.'/cache', 't', 's', 'i');
    $cache()->put('measures', new OperationFragment('/measures', 'get', (new OperationDraft)->freeze(), 'GET /measures'), $this->dependencies);
    expect($cache()->get('measures'))->not->toBeNull();

    $path = $this->directory.'/'.$file;
    if ($contents === null) {
        unlink($path);
    } else {
        @mkdir(dirname($path), recursive: true);
        FixtureEdit::write($path, str_starts_with($contents, '$') ? ($this->migration)($contents) : $contents);
    }
    expect($cache()->get('measures'))->toBeNull();
})->with([
    'a column of another type' => ['app/migrations/1.php', '$table->integer("label");'],
    'a column more' => ['app/migrations/1.php', '$table->string("label"); $table->string("note");'],
    'a migration more' => ['app/migrations/3.php', '$table->integer("label");'],
    'a migration in a directory of its own' => ['app/migrations/2026/3.php', '$table->integer("label");'],
    'a migration less' => ['modules/a/migrations/2.php', null],
    'a module more' => ['modules/b/migrations/3.php', '$table->integer("label");'],
    'a schema dump' => ['schema/mysql-schema.sql', 'CREATE TABLE `measures` (`label` bigint NOT NULL);'],
])->group('fixture');

it('goes stale when a cast changes, or the caster it names', function (string $cast): void {
    expect(fragmentAcrossDependencyEdit($this->dependencies, 'app/Casts/'.$cast.'.php'))->toBe(['warm' => true, 'staleAfterEdit' => true]);
})->with(['Weight', 'Length', 'LengthCast'])->group('fixture');

it('goes stale when the model a query gives changes, or the one it extends, or what names its table', function (string $model): void {
    $dependencies = FixtureRunner::analyze('app/Http/Controllers/FirstMeasureController.php', 'App\\Http\\Controllers\\FirstMeasureController', 'show')['dependencyFiles'];

    expect(fragmentAcrossDependencyEdit($dependencies, 'app/Models/'.$model.'.php'))->toBe(['warm' => true, 'staleAfterEdit' => true]);
})->with(['Measure', 'Measured', 'Tables'])->group('fixture');

it('reads the directories Laravel keeps them in where none is configured', function (string $class, string $method): void {
    $dependencies = FixtureRunner::analyze('app/Http/'.$class.'.php', 'App\\Http\\'.str_replace('/', '\\', $class), $method)['dependencyFiles'];

    expect($dependencies)->toContain(FixtureRunner::path('database/migrations').'/', FixtureRunner::path('database/schema').'/');
})->with([
    'an action' => ['Controllers/MeasureController', 'show'],
    'a resource, whose mixin is the model' => ['Resources/MixinUserResource', 'toArray'],
])->group('fixture');

it('keys an analysis that reads no model on none of them', function (): void {
    $dependencies = FixtureRunner::analyze('app/Http/Controllers/ConstantBodyController.php', 'App\\Http\\Controllers\\ConstantBodyController', 'show')['dependencyFiles'];

    expect(array_filter($dependencies, static fn (string $file): bool => str_ends_with($file, '/')))->toBe([]);
})->group('fixture');
