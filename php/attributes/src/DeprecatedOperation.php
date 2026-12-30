<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Mark an operation deprecated.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION)]
final readonly class DeprecatedOperation
{
    /**
     * @param  string|null  $reason  Why, and what to use instead; added to the description
     */
    public function __construct(
        public ?string $reason = null,
    ) {}
}
