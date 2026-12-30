<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Pin a type's stable diff identity.
 *
 * Renaming the type then does not read as a new schema.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class SchemaId
{
    /**
     * @param  string  $id  The identity
     */
    public function __construct(
        public string $id,
    ) {}
}
