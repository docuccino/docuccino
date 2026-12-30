<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Assign an operation to an OAS tag.
 *
 * Repeat it to place an operation under several tags.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::IS_REPEATABLE)]
final readonly class Group
{
    /**
     * @param  string  $name  The tag's name
     * @param  string|null  $description  Not published: a tag is described under `tags.definitions` in `docuccino.yaml`
     */
    public function __construct(
        public string $name,
        public ?string $description = null,
    ) {}
}
