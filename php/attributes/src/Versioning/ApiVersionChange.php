<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes\Versioning;

use Attribute;

/**
 * Register one API version change, and the sentence consumers read about it.
 *
 * It stands with the attributes that say what changed. They describe what the API did before `since`, never
 * anything the code still does.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class ApiVersionChange
{
    /**
     * @param  string  $since  The API version the change shipped in, such as `2026-09-01`
     * @param  string  $description  One sentence, for the consumer who has to migrate
     */
    public function __construct(
        public string $since,
        public string $description,
    ) {}
}
