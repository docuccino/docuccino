<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes\Versioning;

use Attribute;

/**
 * Narrow a version change to the operations it names.
 *
 * Without it a change applies wherever the schema it names is published.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class AppliesTo
{
    /**
     * @param  string  $operation  `GET /api/users/*`, an operation id, or either with `*` for any characters
     */
    public function __construct(
        public string $operation,
    ) {}
}
