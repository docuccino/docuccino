<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Pin example payloads — one, or several named ones — on a response, the request body or a parameter.
 *
 * The value comes from exactly one of `value`, `file` and `externalValue`. At most one of `status`, `request`
 * and `parameter` says what it illustrates; without one it is the success response. A field takes only `value`.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Example
{
    /**
     * @param  mixed  $value  The example itself
     * @param  string|null  $name  Its name, where there are several
     * @param  string|null  $summary  One line about a named example
     * @param  string|null  $externalValue  A URL the example is served from
     * @param  string|null  $description  More about a named example
     * @param  string|null  $file  A JSON or YAML file under the application root
     * @param  int|string|null  $status  The response it illustrates
     * @param  string|null  $mediaType  The media type it illustrates, or null for the first
     * @param  string|null  $parameter  The parameter it illustrates
     * @param  bool  $request  Whether it illustrates the request body
     */
    public function __construct(
        public mixed $value = null,
        public ?string $name = null,
        public ?string $summary = null,
        public ?string $externalValue = null,
        public ?string $description = null,
        public ?string $file = null,
        public int|string|null $status = null,
        public ?string $mediaType = null,
        public ?string $parameter = null,
        public bool $request = false,
    ) {}
}
