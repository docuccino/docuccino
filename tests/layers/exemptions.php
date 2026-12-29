<?php

declare(strict_types=1);

/*
 * What neutral code still reaches for against its layer: each class, and each use. LayerBoundaryArchTest holds this
 * exact, so removing a use removes its entry. A new entry needs a reason a reviewer accepts, written beside it.
 */
return [
    'Docuccino\Core\Contract\RefusedSchema' => [
        'Docuccino\Core\Provenance\ClassNames',
        'Docuccino\Core\Provenance\MessagePaths',
        'Docuccino\Core\Provenance\RootRelativeSourcePathResolver',
    ],
    'Docuccino\Core\Extensions\BuiltIn\ClassTypeToSchema' => [
        '->engine()',
        'Docuccino\Core\Extensions\Schema\MockHints',
        'Docuccino\Core\Extensions\Schema\PropertyAnnotations',
        'Docuccino\Core\Extensions\Schema\SchemaIdentity',
        'Docuccino\Core\Extensions\Schema\SealedHierarchy',
        'Docuccino\Core\Provenance\ClassNames',
    ],
    'Docuccino\Core\Extensions\BuiltIn\EnumSchema' => [
        'Docuccino\Core\Extensions\Schema\EnumReflection',
    ],
    'Docuccino\Core\Extensions\Context\DocumentConfig' => [
        'Docuccino\Core\Extensions\Contracts\RouteFilter',
        'Docuccino\Core\Support\Fqcn',
    ],
    'Docuccino\Core\Extensions\Contracts\ErrorResponseFinalizer' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Core\Extensions\Contracts\ExceptionToResponse' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Core\Extensions\Contracts\OperationExtension' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Core\Extensions\Contracts\SchemaContext' => [
        'Docuccino\Core\Inference\TypeEngine',
    ],
    'Docuccino\Core\Extensions\Schema\ComponentHoist' => [
        'Docuccino\Core\Extensions\Schema\ClassAnnotations',
        'Docuccino\Core\Extensions\Schema\DeclarationFiles',
        'Docuccino\Core\Extensions\Schema\SchemaIdentity',
        'Docuccino\Core\Support\Fqcn',
    ],
    'Docuccino\Core\Extensions\Schema\DocumentedExamples' => [
        'Docuccino\Core\Provenance\ClassNames',
    ],
    'Docuccino\Core\Extensions\Schema\EnumComponent' => [
        'Docuccino\Core\Extensions\Schema\ClassAnnotations',
        'Docuccino\Core\Extensions\Schema\DeclarationFiles',
        'Docuccino\Core\Extensions\Schema\EnumReflection',
        'Docuccino\Core\Extensions\Schema\SchemaIdentity',
        'Docuccino\Core\Support\Fqcn',
        'enum_exists()',
    ],
    'Docuccino\Core\Extensions\Schema\RequestShape' => [
        '->engine()',
        'Docuccino\Core\Extensions\Schema\DeclarationFiles',
        'Docuccino\Core\Extensions\Schema\PropertyPresence',
        'Docuccino\Core\Extensions\Schema\SchemaIdentity',
        'Docuccino\Core\Extensions\Schema\SealedHierarchy',
    ],
    'Docuccino\Core\Extensions\Schema\SchemaConverter' => [
        'Docuccino\Core\Inference\TypeEngine',
    ],
    'Docuccino\Core\Extensions\Validation\DeclaredFields' => [
        'Docuccino\Core\TypeGrammar\TypeStringParser',
    ],
    'Docuccino\Core\Pipeline\Assembler' => [
        'Docuccino\Core\Provenance\ClassNames',
        'Docuccino\Core\Provenance\MessagePaths',
        'Docuccino\Core\Provenance\RootRelativeSourcePathResolver',
        'Docuccino\Core\Support\Fqcn',
    ],
    'Docuccino\Core\Provenance\Source' => [
        'Docuccino\Core\Provenance\RootRelativeSourcePathResolver',
    ],
    'Docuccino\Laravel\Integrations\QueryBuilder\QueryBuilderParameters' => [
        'Docuccino\Laravel\Integrations\Support\PaginatorPageParameter',
    ],
    'Docuccino\Laravel\Integrations\Support\PageComponent' => [
        'Docuccino\Core\Extensions\Schema\SchemaIdentity',
        'Docuccino\Core\Support\Fqcn',
    ],
    'Docuccino\Laravel\Integrations\Validation\ChoiceValues' => [
        'ReflectionEnum',
        'enum_exists()',
    ],
    'Docuccino\Laravel\Integrations\Validation\Transformers\ChoiceRuleTransformer' => [
        'Docuccino\Core\Extensions\Schema\EnumReflection',
        'enum_exists()',
    ],
    'Docuccino\Laravel\Integrations\Validation\Transformers\DateFormatRuleTransformer' => [
        'Docuccino\Laravel\Integrations\Support\DateWireFormat',
    ],
    'Docuccino\Laravel\Integrations\Validation\Transformers\DateWireRuleTransformer' => [
        'Docuccino\Laravel\Integrations\Support\DateWireFormat',
    ],
    'Docuccino\Laravel\Integrations\Validation\Transformers\RegexRuleTransformer' => [
        'Docuccino\Core\Support\PortablePattern',
    ],
    'Docuccino\Laravel\Support\IgnoredResponses' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Laravel\Versioning\SchemaFacet' => [
        'Docuccino\Core\Extensions\Schema\SchemaIdentity',
    ],
];
