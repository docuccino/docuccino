<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Hint how a mock server should fake a property.
 *
 * The hint is published as `x-docuccino.mock` and evaluated by nobody here. On a field it applies to that field.
 * On a type it needs `property`, for a member with no field of its own to write it on.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Mock
{
    /**
     * @param  string|null  $faker  The expression a mock server evaluates
     * @param  string|null  $seedGroup  A name shared by properties whose mock values should correlate
     * @param  string|null  $property  The published property it applies to; required on a type
     */
    public function __construct(
        public ?string $faker = null,
        public ?string $seedGroup = null,
        public ?string $property = null,
    ) {}
}
