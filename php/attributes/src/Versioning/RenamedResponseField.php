<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes\Versioning;

use Attribute;

/**
 * Declare a response field that older versions publish under another name.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class RenamedResponseField
{
    /**
     * @param  string  $schema  The type that makes the response
     * @param  string  $from  The field's name before the change
     * @param  string  $to  The field's name in the code today
     */
    public function __construct(
        public string $schema,
        public string $from,
        public string $to,
    ) {}
}
