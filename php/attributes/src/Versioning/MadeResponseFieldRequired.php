<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes\Versioning;

use Attribute;

/**
 * Declare a response field that older versions did not promise to send.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class MadeResponseFieldRequired
{
    /**
     * @param  string  $schema  The type that makes the response
     * @param  string  $field  The field's name in the code today
     */
    public function __construct(
        public string $schema,
        public string $field,
    ) {}
}
