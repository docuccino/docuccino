<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Add or patch one property of the request body.
 *
 * On an operation it patches that operation's body. On a request type it patches the type, for every
 * operation that takes it.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::IS_REPEATABLE)]
final readonly class BodyParameter
{
    /**
     * @param  string  $name  The property's name; `meta.source` and `lines.*.quantity` reach inside
     * @param  string|null  $type  The type of its value
     * @param  string|null  $description  What it holds, for the consumer
     * @param  string|null  $format  The JSON Schema format, such as `date`
     * @param  bool|null  $required  Whether the server insists on it; not stated, what is known stays
     * @param  mixed  $example  An example value
     * @param  list<string|int|float|bool|null>|null  $enum  Every value the server takes; in a list, every value of an item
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
