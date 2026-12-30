<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Remove properties from a type's schema, or from a Data class's output only.
 *
 * On a field it removes that field. On a type it removes the fields it names.
 *
 * Only a Data class still takes the field in a request. Any other type loses it there too.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_PROPERTY)]
final readonly class Hidden
{
    /**
     * @var list<string>
     */
    public array $properties;

    /**
     * @param  string  ...$properties  The fields to remove; only on a type
     */
    public function __construct(
        string ...$properties,
    ) {
        $this->properties = array_values($properties);
    }
}
