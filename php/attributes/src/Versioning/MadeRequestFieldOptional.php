<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes\Versioning;

use Attribute;

/**
 * Declare a request field that older versions demanded.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class MadeRequestFieldOptional
{
    /**
     * @param  string  $schema  The type the request body is read from
     * @param  string  $field  The field's name in the code today
     */
    public function __construct(
        public string $schema,
        public string $field,
    ) {}
}
