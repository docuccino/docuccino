<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Set the one-line `summary` an API consumer reads.
 *
 * The comment above the code is then free to talk to whoever maintains it.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION)]
final readonly class Summary
{
    /**
     * @param  string  $text  The summary
     */
    public function __construct(
        public string $text,
    ) {}
}
