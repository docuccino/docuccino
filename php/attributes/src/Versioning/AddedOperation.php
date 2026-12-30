<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes\Versioning;

use Attribute;

/**
 * Declare an operation this version added, which older versions did not serve.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class AddedOperation
{
    /**
     * @param  string  $operation  `POST /api/invoices`, an operation id, or either with `*` for any characters
     */
    public function __construct(
        public string $operation,
    ) {}
}
