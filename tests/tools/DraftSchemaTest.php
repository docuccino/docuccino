<?php

declare(strict_types=1);

use Opis\JsonSchema\Helper;
use Opis\JsonSchema\Validator;
use Symfony\Component\Yaml\Yaml;

/*
 * The draft schemas beside docs/design/multi-language.md, held to the examples that document points
 * at. No code reads either, so without this they could drift apart unnoticed.
 */

dataset('draft documents', [
    'Laravel PHP' => ['facts', 'laravel-php.json'],
    'Laravel Go' => ['facts', 'laravel-go.json'],
    'Laravel Rust' => ['facts', 'laravel-rust.json'],
    'Symfony' => ['facts', 'symfony.json'],
    'a pack' => ['pack', 'pack.yaml'],
    'performance evidence' => ['performance', 'performance.json'],
]);

it('accepts every example', function (string $schema, string $example): void {
    $root = dirname(__DIR__, 2).'/docs/design/multi-language';
    $document = Yaml::parseFile($root.'/examples/'.$example, Yaml::PARSE_OBJECT_FOR_MAP);
    $draft = json_decode((string) file_get_contents($root.'/'.$schema.'.schema.json'));

    expect((new Validator)->validate(Helper::toJSON($document), $draft)->isValid())->toBeTrue();
})->with('draft documents');

it('has a row for every example', function (): void {
    $files = array_map(basename(...), (array) glob(dirname(__DIR__, 2).'/docs/design/multi-language/examples/*'));
    sort($files);

    expect($files)->toBe(['laravel-go.json', 'laravel-php.json', 'laravel-rust.json', 'pack.yaml', 'performance.json', 'symfony.json']);
});

it('holds a fact to the rules the design states', function (array $fact, bool $accepted): void {
    $root = dirname(__DIR__, 2).'/docs/design/multi-language';
    $bundle = json_decode((string) file_get_contents($root.'/examples/laravel-go.json'), true);
    $bundle['operations'][0]['facts'] = [$fact];
    $draft = json_decode((string) file_get_contents($root.'/facts.schema.json'));

    $document = json_decode((string) json_encode($bundle));

    expect((new Validator)->validate($document, $draft)->isValid())->toBe($accepted);
})->with([
    'a fact nobody has defined yet' => [['fact' => 'acme.new', 'affects' => 'query', 'producer' => 'inference', 'layer' => 'inference'], true],
    'one that does not say what it affects' => [['fact' => 'acme.new', 'producer' => 'inference', 'layer' => 'inference'], false],
    'a known fact missing a member' => [['fact' => 'query.list', 'affects' => 'query', 'producer' => 'inference', 'layer' => 'inference', 'name' => 'sort'], false],
    'an absolute path' => [['fact' => 'acme.new', 'affects' => 'query', 'producer' => 'inference', 'layer' => 'inference', 'source' => ['file' => '/home/app.go']], false],
]);

it('gives performance layers that sum to the total', function (): void {
    $evidence = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/docs/design/multi-language/examples/performance.json'), true);
    $iterations = $evidence['scenarios'][0]['iterations'];

    expect($iterations)->toHaveCount(3);

    foreach ($iterations as $iteration) {
        expect(array_sum($iteration['time']['layers']))->toBe($iteration['time']['total']);
    }
});

it('accepts performance evidence with no plans, which is the default', function (): void {
    $root = dirname(__DIR__, 2).'/docs/design/multi-language';
    $evidence = json_decode((string) file_get_contents($root.'/examples/performance.json'));
    unset($evidence->indexes, $evidence->scenarios[0]->queries[1]->plan);
    $draft = json_decode((string) file_get_contents($root.'/performance.schema.json'));

    expect((new Validator)->validate($evidence, $draft)->isValid())->toBeTrue();
});

it('refuses performance evidence that would mislead', function (Closure $spoil): void {
    $root = dirname(__DIR__, 2).'/docs/design/multi-language';
    $evidence = json_decode((string) file_get_contents($root.'/examples/performance.json'));
    $spoil($evidence);
    $draft = json_decode((string) file_get_contents($root.'/performance.schema.json'));

    expect((new Validator)->validate($evidence, $draft)->isValid())->toBeFalse();
})->with([
    'times taken under a coverage driver' => [function (stdClass $e): void {
        $e->environment->instrumented = true;
    }],
    'fractional times' => [function (stdClass $e): void {
        $e->scenarios[0]->iterations[0]->time->total = 1.5;
    }],
    'no database layer' => [function (stdClass $e): void {
        unset($e->scenarios[0]->iterations[0]->time->layers->database);
    }],
    'bound values' => [function (stdClass $e): void {
        $e->scenarios[0]->queries[0]->bindings = ['secret'];
    }],
    'a condition copied from a plan' => [function (stdClass $e): void {
        $e->scenarios[0]->queries[1]->plan->root->filter = "email = 'someone@example.test'";
    }],
    'a plan that does not say whose statistics it used' => [function (stdClass $e): void {
        unset($e->scenarios[0]->queries[1]->plan->statistics);
    }],
]);
