<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Add or patch a query parameter.
 *
 * `name` may be left out only on a filter class, whose parameter is named where the filter is registered.
 * On an operation a declaration without one is reported and not applied.
 *
 * On a filter class only the first declaration is read. Its `name`, its `required` and a `default` that is not a
 * string, a number or a boolean are ignored without a report, and what the registration says of the description
 * or the default wins.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::IS_REPEATABLE)]
final readonly class QueryParameter
{
    /**
     * @param  string|null  $name  The parameter's name, as the request spells it; required on an operation
     * @param  string|null  $type  The type of its value
     * @param  string|null  $description  What it does, for the consumer
     * @param  string|null  $format  The JSON Schema format, such as `date-time`
     * @param  bool|null  $required  Whether the server insists on it; not stated, what is known stays
     * @param  mixed  $default  What the server uses where it is not sent
     * @param  mixed  $example  An example value
     * @param  list<string|int|float|bool|null>|null  $enum  Every value the server takes; where no type is stated, it is that of the values
     */
    public function __construct(
        public ?string $name = null,
        public ?string $type = null,
        public ?string $description = null,
        public ?string $format = null,
        public ?bool $required = null,
        public mixed $default = null,
        public mixed $example = null,
        public ?array $enum = null,
    ) {}
}
