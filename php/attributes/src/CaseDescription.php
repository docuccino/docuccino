<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Describe an enum case (`x-enumDescriptions`).
 */
#[Attribute(Attribute::TARGET_CLASS_CONSTANT)]
final readonly class CaseDescription
{
    /**
     * @param  string  $description  What the case means, for the consumer
     */
    public function __construct(
        public string $description,
    ) {}
}
