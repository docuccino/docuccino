<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Add or patch a request header parameter.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::IS_REPEATABLE)]
final readonly class HeaderParameter
{
    /**
     * @param  string  $name  The header's name
     * @param  string|null  $type  The type of its value
     * @param  string|null  $description  What it does, for the consumer
     * @param  string|null  $format  The JSON Schema format, such as `uuid`
     * @param  bool|null  $required  Whether the server insists on it; not stated, what is known stays
     * @param  mixed  $example  An example value
     * @param  list<string|int|float|bool|null>|null  $enum  Every value the server takes; where no type is stated, it is that of the values
     */
    public function __construct(
        public string $name,
        public ?string $type = null,
        public ?string $description = null,
        public ?string $format = null,
        public ?bool $required = null,
        public mixed $example = null,
        public ?array $enum = null,
    ) {}
}
