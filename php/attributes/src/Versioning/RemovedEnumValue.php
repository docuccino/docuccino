<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes\Versioning;

use Attribute;

/**
 * Declare a value older versions published that your enum no longer has.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class RemovedEnumValue
{
    /**
     * @param  string  $enum  The enum
     * @param  int|string  $value  The value, exactly as it was sent
     * @param  string  $name  The name older clients know it by, or empty to make one from the value
     * @param  string  $description  What the value meant, for the consumer
     */
    public function __construct(
        public string $enum,
        public int|string $value,
        public string $name = '',
        public string $description = '',
    ) {}
}
