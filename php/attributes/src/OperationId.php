<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Override the `operationId`.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION)]
final readonly class OperationId
{
    /**
     * @param  string  $id  The operation id
     */
    public function __construct(
        public string $id,
    ) {}
}
