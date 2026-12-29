<?php

declare(strict_types=1);

/*
 * The language-neutral core is to be shared by adapters for other languages (docs/design/multi-language.md), so code
 * that turns facts into a document may not find those facts itself. The packages do not say which code is which yet:
 * `tests/layers/layers.php` does, and this holds the source to it. What crosses today is listed in
 * `tests/layers/exemptions.php`, exactly, so the list can only be kept true by shrinking it or by arguing for a row.
 */

/** @return array<string, array{class: ?string, uses: list<string>}> */
function layeredSources(): array
{
    static $files = null;
    if ($files === null) {
        $files = [];
        foreach (['core', 'laravel', 'inference-phpstan', 'attributes'] as $package) {
            foreach (phpSourcesIn(dirname(__DIR__, 2).'/php/'.$package.'/src', dirname(__DIR__, 2)) as $path => $absolute) {
                $files[$path] = layerUses((string) file_get_contents($absolute));
            }
        }
    }

    return $files;
}

/** @return array<string, string> */
function layerRows(): array
{
    return require dirname(__DIR__).'/layers/layers.php';
}

it('lets no neutral code reach for PHP or a layer above it, beyond what is listed', function (): void {
    $layers = layerRows();
    $crossings = [];
    foreach (layeredSources() as $file) {
        $crossing = layerCrossings($file, $layers);
        if ($crossing !== []) {
            $crossings[(string) $file['class']] = $crossing;
        }
    }
    ksort($crossings);

    // A new row means neutral code now finds a fact itself: hand it the fact. A missing one is progress: delete it.
    expect($crossings)->toBe(require dirname(__DIR__).'/layers/exemptions.php');
});

it('places every class in a layer, and keeps no row for one that is gone', function (): void {
    $layers = layerRows();
    $classes = array_values(array_filter(array_column(layeredSources(), 'class')));
    $unplaced = array_filter($classes, static fn (string $class): bool => layerOf($class, $layers) === null);
    $stale = array_filter(array_keys($layers), static fn (string $row): bool => str_ends_with($row, '\\')
        ? array_filter($classes, static fn (string $class): bool => str_starts_with($class, $row)) === []
        : ! in_array($row, $classes, true));

    expect(array_values($unplaced))->toBe([])
        ->and(array_values($stale))->toBe([])
        ->and(array_values(array_diff($layers, ['shared', 'assemble', 'source', 'host', 'split'])))->toBe([])
        // A file with no class has no layer to be held to, so each one is named here.
        ->and(array_keys(array_filter(layeredSources(), static fn (array $file): bool => $file['class'] === null)))
        ->toBe(['php/core/src/shutdown.php', 'php/laravel/src/shutdown.php']);
});

it('names each class still to be divided, and adds none', function (): void {
    $split = array_keys(layerRows(), 'split', true);

    // Lower this as each is divided. The rows are classes: a namespace of them would take in new ones unseen.
    expect(count($split))->toBeLessThanOrEqual(50)
        ->and(array_values(array_filter($split, static fn (string $row): bool => str_ends_with($row, '\\'))))->toBe([]);
});

it('sees each way neutral code can reach too far', function (string $body, array $crossing): void {
    $layers = ['App\\Neutral\\' => 'assemble', 'App\\Neutral\\Lower' => 'shared', 'Docuccino\\Low' => 'shared', 'Docuccino\\Same' => 'assemble', 'Docuccino\\Reader' => 'source', 'Docuccino\\Shell' => 'host', 'Docuccino\\Both' => 'split'];
    $source = "<?php\nnamespace App\\Neutral;\nuse Docuccino\\{Low, Same, Reader, Shell, Both};\nfinal class Planted\n{\n    public function run(\$x)\n    {\n        {$body}\n    }\n}\n";

    expect(layerCrossings(layerUses($source), $layers))->toBe($crossing);
})->with([
    'its own layer and the one below' => ['return [new Same, Low::X];', []],
    'an imported reader' => ['return new Reader;', ['Docuccino\\Reader']],
    'a reader named in full' => ['return \\Docuccino\\Reader::class;', ['Docuccino\\Reader']],
    'the shell around it' => ['return Shell::make();', ['Docuccino\\Shell']],
    'a class still to be divided' => ['return $x instanceof Both;', ['Docuccino\\Both']],
    'a class no row places' => ['return new \\Docuccino\\Unplaced;', ['Docuccino\\Unplaced']],
    'reflection' => ['return new \\ReflectionClass($x);', ['ReflectionClass']],
    'a question about a PHP class' => ['return \\enum_exists($x) || class_exists($x);', ['class_exists()', 'enum_exists()']],
    'a package of the application' => ['return new \\Vendor\\Package\\Thing;', ['Vendor\\Package\\Thing']],
    'the two packages it may use' => ['return [new \\Symfony\\Component\\Yaml\\Parser, new \\Opis\\JsonSchema\\Validator, new \\stdClass];', []],
    'the analyser, through a context' => ['return $x->engine()->classMetadata($x);', ['->engine()']],
    'the analyser, through a context that may be absent' => ['return $x?->engine();', ['->engine()']],
]);

it('sees every function that reads PHP, called or passed on', function (string $function): void {
    $uses = static fn (string $body): array => layerUses("<?php\nnamespace App;\nfinal class Planted { public function run(\$x) { return {$body}; } }\n")['uses'];

    expect($uses("{$function}(\$x)"))->toContain($function.'()')
        ->and($uses("array_map(\\{$function}(...), \$x)"))->toContain($function.'()');
})->with(layerReadingFunctions(...));

it('asks a shared class for more than an assembling one', function (): void {
    $file = layerUses("<?php\nnamespace App;\nfinal class Low { public function run() { return new \\Docuccino\\Same; } }\n");

    expect(layerCrossings($file, ['App\\Low' => 'shared', 'Docuccino\\Same' => 'assemble']))->toBe(['Docuccino\\Same'])
        ->and(layerCrossings($file, ['App\\Low' => 'assemble', 'Docuccino\\Same' => 'assemble']))->toBe([])
        ->and(layerCrossings($file, ['App\\Low' => 'source']))->toBe([]);
});
