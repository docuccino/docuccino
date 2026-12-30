<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes\Versioning;

use Attribute;

/**
 * Declare a response field older versions published that your code no longer has.
 *
 * `type` is a type this document publishes for a response, or one of OpenAPI's type names, with `[]` for a list
 * of them and `?` for one that may be null. Anything else is reported, and the field is published without a type.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class RemovedResponseField
{
    /**
     * @param  string  $schema  The type that makes the response
     * @param  string  $field  The field's name before the change
     * @param  string  $type  The type of its value, or empty where nobody knows
     * @param  bool  $required  Whether older versions always sent it
     * @param  string  $description  What the field held, for the consumer
     */
    public function __construct(
        public string $schema,
        public string $field,
        public string $type = '',
        public bool $required = false,
        public string $description = '',
    ) {}
}
