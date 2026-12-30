<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Set the `description`, inline or from a Markdown file.
 *
 * It takes exactly one of `text` and `file`; both, or neither, is reported and says nothing. An operation may
 * have one that describes it and one with `request`, which describes how to fill in its body.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Description
{
    /**
     * @param  string|null  $text  The description itself
     * @param  string|null  $file  A Markdown file under the application root; only on an operation
     * @param  bool  $request  Describe the request body and not the operation; only on an operation
     */
    public function __construct(
        public ?string $text = null,
        public ?string $file = null,
        public bool $request = false,
    ) {}
}
