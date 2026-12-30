<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Set a type's component display name.
 *
 * Its identity, which `SchemaId` pins, is another matter.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class SchemaName
{
    /**
     * @param  string  $name  The component's name
     */
    public function __construct(
        public string $name,
    ) {}
}
