<?php

declare(strict_types=1);

use Docuccino\Core\Diagnostics\Diagnostic;
use Docuccino\Core\Draft\SchemaNotes;
use Docuccino\Core\Extensions\BuiltIn\DefaultTypeMappers;
use Docuccino\Core\Extensions\Context\RepresentationPolicy;
use Docuccino\Core\Extensions\Schema\ComponentRegistry;
use Docuccino\Core\Extensions\Schema\SchemaConverter;
use Docuccino\Core\Extensions\Validation\DefaultValidationRulesToSchema;
use Docuccino\Core\Extensions\Validation\RuleSet;
use Docuccino\Core\Inference\ActionAnalysis;
use Docuccino\Core\Inference\DType\ArrayShapeField;
use Docuccino\Core\Inference\DType\ArrayShapeT;
use Docuccino\Core\Inference\DType\LiteralT;
use Docuccino\Core\Inference\NullTypeEngine;
use Docuccino\Core\Inference\ReturnSite;
use Docuccino\Core\Inference\SourceLocation;
use Docuccino\Core\Inference\TypeEngine;
use Docuccino\Laravel\Integrations\Support\RuleParsing;
use Docuccino\Laravel\Integrations\Validation\RuleOrdering;
use Docuccino\Laravel\Integrations\Validation\ValidationIntegration;
use Docuccino\Laravel\Tests\Fixtures\MockHints\ProfileController;
use Docuccino\Laravel\Tests\Fixtures\MockHints\ProfileRequest;
use Docuccino\Laravel\Tests\Support\WorkbenchEngine;
use Illuminate\Routing\Router;
use Opis\JsonSchema\Validator as SchemaValidator;

/*
 * Rules that together, or by the limit they were given, write a keyword JSON Schema refuses. The route is documented
 * all the same, and the field without that keyword.
 */
beforeEach(function (): void {
    /** @return array{object, list<Diagnostic>} what field `f` publishes under the rules, and what was reported */
    $this->publish = static function (string ...$rules): array {
        $parsed = array_merge(...array_map(static fn (string $rule): array => RuleParsing::tokens($rule), $rules));
        $result = (new DefaultValidationRulesToSchema(ValidationIntegration::transformers()))->convert(
            (new RuleOrdering)->order(ruleSetNormalizer()->normalize(new RuleSet(['f' => $parsed]))),
            new SchemaConverter(DefaultTypeMappers::all(), new NullTypeEngine, new ComponentRegistry, new RepresentationPolicy),
        );

        return [(object) json_decode((string) json_encode(SchemaNotes::rendered($result->schema)['properties']['f'] ?? [])), $result->diagnostics];
    };
});

it('writes a schema a validator reads for every two rules', function (): void {
    $limits = [
        'min' => '-1', 'max' => '2.5', 'between' => '5,2', 'size' => '-1', 'in' => 'x,1', 'not_in' => 'x,1', 'regex' => '/^a+$/', 'starts_with' => 'a', 'ends_with' => 'z',
        'doesnt_start_with' => 'a', 'doesnt_end_with' => 'z', 'digits' => '3', 'digits_between' => '4,2', 'max_digits' => '-1', 'min_digits' => '-1',
        'decimal' => '2', 'multiple_of' => '0', 'gt' => '3', 'gte' => '7', 'lt' => '3', 'lte' => '2', 'date_format' => 'Y-m-d',
    ];
    $rules = [];
    foreach (ValidationIntegration::transformers() as $transformer) {
        foreach ($transformer->handledRuleNames() as $name) {
            $rules[] = isset($limits[$name]) ? "{$name}:{$limits[$name]}" : $name;
        }
    }
    $refused = [];
    foreach ($rules as $first) {
        foreach ($rules as $second) {
            try {
                (new SchemaValidator)->validate(null, ($this->publish)($first, $second)[0]);
            } catch (Throwable $e) {
                $refused["{$first}|{$second}"] = $e->getMessage();
            }
        }
    }

    // A table that went missing would pass this with nothing in it.
    expect(count($rules))->toBeGreaterThan(90)
        ->and($refused)->toBe([]);
});

it('says once for a field which keywords it is documented without', function (array $rules, array $expected, string $named): void {
    [$schema, $diagnostics] = ($this->publish)(...$rules);

    expect(array_intersect_key((array) $schema, ['type' => 1, 'format' => 1, 'const' => 1, 'minLength' => 1, 'maxLength' => 1, 'multipleOf' => 1, 'pattern' => 1]))->toBe($expected)
        ->and(array_map(static fn (Diagnostic $d): array => [$d->severity->value, $d->code, $d->message], $diagnostics))->toBe([[
            'warning', 'validation.rules-contradict', "The rules on field \"f\" contradict each other or hold an impossible limit, so these keywords were left out of its schema: {$named}.",
        ]]);
})->with([
    'accepted beside a url' => [['accepted', 'url'], ['type' => 'string', 'format' => 'uri'], 'const'],
    // Laravel takes "yes" here, which a string is and `true` is not.
    'accepted beside a string' => [['accepted', 'string'], ['type' => 'string'], 'const'],
    'a negative length' => [['string', 'size:-1'], ['type' => 'string'], 'minLength, maxLength'],
    'a step of nothing' => [['integer', 'multiple_of:0'], ['type' => 'integer'], 'multipleOf'],
    'digits between the wrong way round' => [['string', 'digits_between:4,2'], ['type' => 'string'], 'pattern'],
]);

it('leaves a field that no value can meet as its rules say it, and reports nothing', function (): void {
    [$schema, $diagnostics] = ($this->publish)('email', 'in:x,y');

    expect((array) $schema)->toMatchArray(['format' => 'email', 'enum' => ['x', 'y']])
        ->and($diagnostics)->toBe([]);
});

it('keeps the route whose rules contradict each other', function (): void {
    app()->instance(TypeEngine::class, WorkbenchEngine::make(analysisOverrides: [
        ProfileRequest::class.'::rules' => new ActionAnalysis(returns: [new ReturnSite(new ArrayShapeT([
            new ArrayShapeField('email', new LiteralT('declined|date_format:Y-m-d')),
            new ArrayShapeField('per_page', new LiteralT('required|integer')),
        ]), new SourceLocation(''))]),
    ]));

    /** @var Router $router */
    $router = app('router');
    $router->get('api/contradicting', [ProfileController::class, 'index']);
    $router->post('api/contradicting', [ProfileController::class, 'store']);

    $result = generateDocument();
    $path = $result->document->toArray()['paths']['/api/contradicting'];
    $codes = array_count_values(array_column(diagnosticRecords($result->diagnostics), 'code'));

    expect(array_column($path['get']['parameters'], 'name'))->toContain('email', 'per_page')
        ->and($path['post'])->toHaveKey('requestBody')
        ->and($codes)->toHaveKey('validation.rules-contradict');
});
