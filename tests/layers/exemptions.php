<?php

declare(strict_types=1);

/*
 * What neutral code still reaches for against its layer: each class, and each use. LayerBoundaryArchTest holds this
 * exact, so removing a use removes its entry. Each says beside it why it stays, or that it is still to be
 * removed. A new entry needs a reason a reviewer accepts.
 */
return [
    // Quotes an exception PHP threw, so it has to take PHP's class names and paths out of the message.
    'Docuccino\Core\Contract\RefusedSchema' => [
        'Docuccino\Core\Provenance\ClassNames',
        'Docuccino\Core\Provenance\MessagePaths',
        'Docuccino\Core\Provenance\RootRelativeSourcePathResolver',
    ],
    // Public: an application hands in its own route filter here, and `defaultTag()` takes a controller's class name.
    'Docuccino\Core\Extensions\Context\DocumentConfig' => [
        'Docuccino\Core\Extensions\Contracts\RouteFilter',
        'Docuccino\Core\Support\Fqcn',
    ],
    // Public: every extension is handed a `RouteContext`, and naming less would break those that read one.
    'Docuccino\Core\Extensions\Contracts\OperationExtension' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    // Public: a type mapper may ask for the engine through `engine()`.
    'Docuccino\Core\Extensions\Contracts\SchemaContext' => [
        'Docuccino\Core\Inference\TypeEngine',
    ],
    // Public: hands on the engine a type mapper may ask for, and `new SchemaConverter(...)` alone still reads classes.
    'Docuccino\Core\Extensions\Schema\SchemaConverter' => [
        'Docuccino\Core\Extensions\Schema\ReflectedTypes',
        'Docuccino\Core\Inference\TypeEngine',
    ],
    // To be removed: placing an error in the application's code belongs to the adapter.
    'Docuccino\Core\Pipeline\Assembler' => [
        'Docuccino\Core\Provenance\ClassNames',
        'Docuccino\Core\Provenance\MessagePaths',
        'Docuccino\Core\Provenance\RootRelativeSourcePathResolver',
        'Docuccino\Core\Support\Fqcn',
    ],
    // Public: `fromLocation()` is deprecated, and forwards to the resolver until it can go.
    'Docuccino\Core\Provenance\Source' => [
        'Docuccino\Core\Provenance\RootRelativeSourcePathResolver',
    ],
    // To be removed: a versioned change should arrive with the published id, once only those that apply are looked up.
    'Docuccino\Laravel\Versioning\SchemaFacet' => [
        'Docuccino\Core\Extensions\Schema\SchemaIdentity',
    ],
];
