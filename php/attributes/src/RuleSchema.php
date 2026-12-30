<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Document what a custom validation rule accepts.
 *
 * Written once, on the rule itself: every field validated by it picks this up. Without options it says that
 * the rule has nothing a schema can state.
 *
 * Any class can carry it, whether or not it implements Laravel's `ValidationRule`.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class RuleSchema
{
    /**
     * @param  string|null  $type  A JSON Schema type name, or a type rule's name such as `email`
     * @param  string|null  $format  The JSON Schema format
     * @param  string|null  $pattern  A regular expression the value matches
     * @param  list<string|int|float>|null  $enum  The allowed values
     * @param  int|float|null  $min  The least value, length or number of items
     * @param  int|float|null  $max  The greatest value, length or number of items
     * @param  string|null  $description  What the rule asks for, for the consumer
     * @param  string|int|float|bool|null  $example  A value the rule accepts
     */
    public function __construct(
        public ?string $type = null,
        public ?string $format = null,
        public ?string $pattern = null,
        public ?array $enum = null,
        public int|float|null $min = null,
        public int|float|null $max = null,
        public ?string $description = null,
        public string|int|float|bool|null $example = null,
    ) {}
}
