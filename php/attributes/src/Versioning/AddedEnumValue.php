<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes\Versioning;

use Attribute;

/**
 * Declare a value this version added to a published enum, which older versions never sent or accepted.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class AddedEnumValue
{
    /**
     * @param  string  $enum  The enum
     * @param  int|string  $value  The value, exactly as it is sent
     */
    public function __construct(
        public string $enum,
        public int|string $value,
    ) {}
}
