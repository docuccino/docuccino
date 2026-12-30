<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes\Versioning;

use Attribute;

/**
 * Declare a response field that older versions always sent.
 *
 * The older document is only true if the application still puts the field back for a caller of that version,
 * which a contract test with the version pinned can show.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class MadeResponseFieldOptional
{
    /**
     * @param  string  $schema  The type that makes the response
     * @param  string  $field  The field's name in the code today
     */
    public function __construct(
        public string $schema,
        public string $field,
    ) {}
}
