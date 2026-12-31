<?php

declare(strict_types=1);

use Docuccino\Core\Draft\OperationDraft;
use Docuccino\Core\Extensions\BuiltIn\DefaultTypeMappers;
use Docuccino\Core\Extensions\Context\AttributeSet;
use Docuccino\Core\Extensions\Context\DocumentConfig;
use Docuccino\Core\Extensions\Context\RouteContext;
use Docuccino\Core\Extensions\Context\RouteDescriptor;
use Docuccino\Core\Extensions\ResolvedExtensions;
use Docuccino\Core\Inference\ActionRef;
use Docuccino\Core\Tests\Support\StubTypeEngine;
use Docuccino\Laravel\Integrations\QueryBuilder\QueryBuilderParametersExtension;
use Docuccino\Laravel\Tests\Support\TraceScript;

/**
 * The query parameters published for an allow-list written as `$calls`, and how many entries were not read.
 *
 * @return array{0: array<string, array<string, mixed>>, 1: int}
 */
function writtenEntries(string $calls): array
{
    $context = new RouteContext(
        route: new RouteDescriptor(['GET'], 'api/gadgets'),
        actionRef: new ActionRef('', 'App\\Gadgets', 'index'),
        attributes: new AttributeSet([]),
        engine: new StubTypeEngine(traces: ['App\\Gadgets::index' => TraceScript::forChain('QueryBuilder::for(\\Workbench\\App\\Models\\Gadget::class)'.$calls.'->paginate()')]),
        extensions: new ResolvedExtensions(typeToSchema: DefaultTypeMappers::all()),
        document: new DocumentConfig('default', []),
    );
    $operation = new OperationDraft;
    (new QueryBuilderParametersExtension)->handle($operation, $context);

    $byName = [];
    foreach ($operation->freeze()->parameters as $parameter) {
        $byName[(string) $parameter->name] = $parameter->toArray();
    }

    return [$byName, count(diagnosticsCoded($context->components->diagnostics(), 'query-builder.unresolved-entry'))];
}

it('allows the values a filter ignores beside those of its column', function (string $calls, array $ignored): void {
    [$parameters] = writtenEntries('->allowedFilters('.$calls.')');
    $value = $parameters['filter[status]']['schema']['items'];

    // The package drops an ignored value instead of comparing with it, so a request sending one is no mistake.
    expect($value['anyOf'][0]['enum'])->not->toBeEmpty()
        ->and($value['anyOf'][1]['enum'])->toBe($ignored)
        ->and($parameters['filter[status]']['description'])->toContain('Sending `'.implode('` or `', $ignored).'` applies no filter.');
})->with([
    'one' => ["AllowedFilter::exact('status')->ignore('any')", ['any']],
    'several, before a default' => ["AllowedFilter::exact('status')->ignore('any', 0)->default('active')", ['any', '0']],
    'a list, and null, which is what no value is' => ["AllowedFilter::exact('status')->ignore(['any', null], true)", ['any', 'true']],
    'one call after another' => ["AllowedFilter::exact('status')->ignore('any')->ignore('all')", ['any', 'all']],
]);

it('claims no values where an ignored one could not be read', function (): void {
    [$parameters] = writtenEntries("->allowedFilters(AllowedFilter::exact('status')->ignore(\$dynamic))");

    expect($parameters['filter[status]']['schema'])->toMatchArray(['type' => 'string'])->not->toHaveKey('enum');
});

it('does not type a filter by its column where the value may hold an operator', function (): void {
    [$parameters] = writtenEntries("->allowedFilters(AllowedFilter::custom('status', new \\Docuccino\\Laravel\\Tests\\Fixtures\\QueryBuilder\\ScoreRangeFilter), AllowedFilter::exact('status_too', 'status'))");

    expect($parameters['filter[status]']['schema'])->not->toHaveKey('enum')->not->toHaveKey('type')
        // The column does have an enum to be typed by.
        ->and($parameters['filter[status_too]']['schema']['items'])->toHaveKey('enum');
});
