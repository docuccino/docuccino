<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2).'/tools/compare-generated.php';

/*
 * What `composer compare:generated` decides on its own: the actions a seed stands for, what counts as a
 * difference, and how a differing action is reduced.
 */

it('generates the same actions for a seed, and others for another', function (): void {
    expect(generated_actions(7, 50))->toBe(generated_actions(7, 50))
        ->and(generated_actions(7, 50))->not->toBe(generated_actions(8, 50));
});

it('follows every action with its attributes in another order', function (): void {
    $moved = 0;
    foreach (array_chunk(generated_actions(1, 50), 2) as [$one, $other]) {
        $moved += (int) ($one !== $other);
        foreach (['class', 'method'] as $level) {
            expect($other[$level])->toEqualCanonicalizing($one[$level]);
        }
        expect($other['body'])->toBe($one['body'])->and($other['route'])->toBe($one['route']);
    }
    expect($moved)->toBeGreaterThan(25);
});

it('generates every attribute, argument, body and route it lists, as code that parses', function (): void {
    $seen = [];
    foreach (generated_actions(1) as $number => $action) {
        // Throws a ParseError on source that is not PHP.
        token_get_all(generated_source($action, $number), TOKEN_PARSE);
        $seen[$action['body']] = $seen[$action['route']] = true;
        foreach (['class', 'method'] as $level) {
            foreach ($action[$level] as [$attribute, $arguments]) {
                $seen[$level.' '.$attribute] = true;
                foreach (array_slice($arguments, 1) as $argument) {
                    $seen[$argument] = true;
                }
            }
        }
    }

    $listed = [...array_keys(GENERATED_BODIES), ...GENERATED_ROUTES];
    foreach (array_keys(GENERATED_ATTRIBUTES) as $attribute) {
        array_push($listed, 'class '.$attribute, 'method '.$attribute);
    }
    foreach (GENERATED_VALUES as $argument => $values) {
        array_push($listed, ...array_map(static fn (string $value): string => $argument.': '.$value, $values));
    }
    expect(array_diff($listed, array_keys($seen)))->toBe([]);
});

it('names arguments the attributes really take', function (): void {
    foreach (GENERATED_ATTRIBUTES as $attribute => $arguments) {
        $taken = array_map(
            static fn (ReflectionParameter $parameter): string => $parameter->getName(),
            (new ReflectionClass('Docuccino\\Attributes\\'.$attribute))->getConstructor()?->getParameters() ?? [],
        );
        expect(array_diff(array_keys($arguments), $taken))->toBe([], $attribute);
    }
});

it('reduces an action to what still differs', function (): void {
    $guilty = [['QueryParameter', ["'filter[status]'", 'required: true']], ['QueryParameter', ["'filter'", "type: 'int'"]]];
    $action = [
        'route' => 'in',
        'body' => 'filters',
        'class' => [['HeaderParameter', ["'X-Trace'"]]],
        'method' => [['Response', ['204']], $guilty[0], ['QueryParameter', ["'filter'", "type: 'int'", "format: 'uuid'"]]],
    ];
    // The defect: a child named before its parent, where the body publishes a filter.
    $differing = static fn (array $candidates): array => array_keys(array_filter($candidates, static function (array $candidate): bool {
        $source = generated_source($candidate, 0);

        return $candidate['body'] === 'filters' && preg_match("/filter\[status\]', required.*'filter', type/s", $source) === 1;
    }));

    expect(generated_reduce($action, $differing))->toEqual(['route' => 'plain', 'body' => 'filters', 'class' => [], 'method' => $guilty]);
});

it('sees every way two answers can part', function (string $base, string $new, array $at): void {
    expect(array_keys(generated_differences(json_decode($base), json_decode($new))))->toBe($at);
})->with([
    'nothing' => ['{"a": {"b": [1, 2]}}', '{"a": {"b": [1, 2]}}', []],
    'a value' => ['{"a": {"b": 1}}', '{"a": {"b": "1"}}', ['/a/b']],
    'a member gone' => ['{"a": {"b": 1, "c": 2}}', '{"a": {"b": 1}}', ['/a/c']],
    'a member gained' => ['{"a": {}}', '{"a": {"c": null}}', ['/a/c']],
    'an empty map for an empty list' => ['{"a": {}}', '{"a": []}', ['/a']],
    'an integer for a float' => ['{"a": 1}', '{"a": 1.0}', ['/a']],
    'another order' => ['{"a": {"b": 1, "c": 2}}', '{"a": {"c": 2, "b": 1}}', ['/a (order)']],
]);

it('knows which action a diagnostic is about', function (string $text, ?int $number): void {
    expect(generated_number($text))->toBe($number);
})->with([
    'its route' => ['GET /api/generated/12/{item} Something.', 12],
    'an optional segment' => ['GET /api/generated/12/{item?} Something.', 12],
    'nothing behind the number' => ['GET /api/generated/12', 12],
    'a JSON pointer' => [' The example at /paths/~1api~1generated~110~1{item}/get does not satisfy it.', 10],
    'no action' => [' More than one shared error body would have taken the name.', null],
]);

it('tells an action a checkout documented from one it left a skeleton of', function (string $made, bool $documented): void {
    expect(generated_documented(json_decode('{"bracketed": '.$made.'}')))->toBe($documented);
})->with([
    'documented' => ['{"paths": {"/a": {"get": {"parameters": [{}]}}}}', true],
    'with something said of it' => ['{"paths": {"/a": {"get": {"parameters": [{}]}}}, "diagnostics": [{"code": "lint"}]}', true],
    'failed' => ['{"paths": {"/a": {"get": {"parameters": [{}]}}}, "diagnostics": [{"code": "route.build-failed"}]}', false],
    'nothing in it' => ['{"paths": {"/a": {"get": {"responses": {}}}}}', false],
]);

it('fails when neither checkout documented the actions, however alike they failed', function (): void {
    $made = json_decode('{"bracketed": {"paths": {"/a": {"get": {"parameters": [{}]}}}}}');
    $failed = json_decode('{"bracketed": {"paths": {"/a": {"get": {}}}}}');

    // One that fails where the other does not is a difference to report.
    generated_require_content(array_fill(0, 10, $failed), array_fill(0, 10, $made));
    expect(fn () => generated_require_content(array_fill(0, 10, $failed), [$made, ...array_fill(0, 9, $failed)]))
        ->toThrow(RuntimeException::class, 'only 1 of 10');
});
