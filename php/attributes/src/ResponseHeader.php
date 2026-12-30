<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Document a response header on a status.
 *
 * `name` and `status` say which header this is. The other options say what it looks like, and one that is not
 * written leaves what is already known of the header as it is.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::IS_REPEATABLE)]
final readonly class ResponseHeader
{
    /**
     * @param  string  $name  The header's name
     * @param  string|null  $type  The type of its value
     * @param  string|null  $description  What it holds, for the consumer
     * @param  int  $status  The status it is sent with
     * @param  bool|null  $required  Whether every response at that status has it; not stated, what is known stays
     */
    public function __construct(
        public string $name,
        public ?string $type = null,
        public ?string $description = null,
        public int $status = 200,
        public ?bool $required = null,
    ) {}
}
