<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Drop an inferred parameter by name.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::IS_REPEATABLE)]
final readonly class IgnoreParam
{
    /**
     * @param  string  $name  The parameter's name, as the request spells it
     * @param  string|null  $in  `query`, `path`, `header` or `cookie`; not stated, wherever it appears
     */
    public function __construct(
        public string $name,
        public ?string $in = null,
    ) {}
}
