<?php

declare(strict_types=1);

use Docuccino\Core\Extensions\BuiltIn\EnumSchema;
use Docuccino\Core\Extensions\Context\RepresentationPolicy;
use Docuccino\Core\Extensions\Context\RouteDependencies;
use Docuccino\Core\Extensions\Schema\ComponentRegistry;
use Docuccino\Core\Extensions\Schema\EnumComponent;
use Docuccino\Core\Extensions\Schema\SchemaConverter;
use Docuccino\Core\Inference\DType\EnumT;
use Docuccino\Core\Inference\NullTypeEngine;
use Docuccino\Core\Tests\Fixtures\DescribedStatus;
use Docuccino\Core\Tests\Support\OutsideSchemaContext;
use Docuccino\Core\Tests\Support\StatedTypes;

it('publishes an enum from what the lookup says, without PHP knowing the type', function (): void {
    $components = new ComponentRegistry;
    $dependencies = new RouteDependencies;
    $converter = new SchemaConverter([new EnumSchema], new NullTypeEngine, $components, new RepresentationPolicy, $dependencies, types: new StatedTypes);

    expect($converter->toSchema(new EnumT(StatedTypes::ENUM))->schema)->toBe(['$ref' => '#/components/schemas/InvoiceStatus'])
        ->and($components->schemas()['InvoiceStatus'])->toEqual([
            'type' => 'integer',
            'enum' => [0, 1],
            'x-enumDescriptions' => (object) ['0' => 'Still owed.', '1' => 'Paid in full.'],
            'x-enum-descriptions' => ['Still owed.', 'Paid in full.'],
            'x-enum-varnames' => ['Open', 'Settled'],
            'x-enumNames' => ['Open', 'Settled'],
            'description' => 'Whether an invoice is paid.',
        ])
        ->and($components->schemaIds())->toBe(['InvoiceStatus' => 'billing-status'])
        ->and($dependencies->files())->toEqualCanonicalizing(['billing/cases', 'billing/status']);
});

it('states an enum inline, and its sentence alone, from what the lookup says', function (): void {
    $components = new ComponentRegistry;
    $dependencies = new RouteDependencies;
    $converter = new SchemaConverter([new EnumSchema], new NullTypeEngine, $components, new RepresentationPolicy(enumComponents: false), $dependencies, types: new StatedTypes);

    expect(EnumComponent::description(StatedTypes::ENUM, $converter))->toBe('Whether an invoice is paid.')
        ->and($dependencies->files())->toBe(['billing/status'])
        ->and($converter->toSchema(new EnumT(StatedTypes::ENUM))->schema)->toEqual([
            'type' => 'integer',
            'enum' => [0, 1],
            'x-enumDescriptions' => (object) ['0' => 'Still owed.', '1' => 'Paid in full.'],
            'x-enum-descriptions' => ['Still owed.', 'Paid in full.'],
            'x-enum-varnames' => ['Open', 'Settled'],
            'x-enumNames' => ['Open', 'Settled'],
            'description' => 'Whether an invoice is paid.',
        ])
        ->and($components->schemas())->toBe([]);
});

it('asks for the name and identity only to mint the component, and for a report of them only inline', function (): void {
    $asked = static function (bool $components, callable $ask): array {
        $types = new StatedTypes;
        $ask(new SchemaConverter([], new NullTypeEngine, new ComponentRegistry, new RepresentationPolicy(enumComponents: $components), types: $types));

        return array_values(array_intersect($types->asked, ['componentName', 'publishedId', 'unreadableIdentity']));
    };
    $body = static fn (SchemaConverter $context) => EnumComponent::body(StatedTypes::ENUM, $context);

    expect($asked(true, $body))->toBe([])
        ->and($asked(false, $body))->toBe(['unreadableIdentity'])
        ->and($asked(true, static fn (SchemaConverter $context) => EnumComponent::reference(StatedTypes::ENUM, ['enum' => [0, 1]], $context)))
        ->toBe(['componentName', 'publishedId']);
});

it('answers a context written outside this repository as it answers its own', function (): void {
    $published = static function (bool $outside): array {
        $components = new ComponentRegistry;
        $converter = new SchemaConverter([], new NullTypeEngine, $components);
        $result = (new EnumSchema)->toSchema(new EnumT(DescribedStatus::class), $outside ? new OutsideSchemaContext($converter) : $converter);

        return [$result?->schema, $components->schemas()];
    };

    expect($published(true))->toEqual($published(false))
        ->and($published(true)[0])->toBe(['$ref' => '#/components/schemas/DescribedStatus'])
        ->and($published(true)[1]['DescribedStatus']['description'])->toBe('How far through review a submission has got.');
});
