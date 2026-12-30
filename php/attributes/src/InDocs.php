<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Restrict a route to named output documents.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION)]
final readonly class InDocs
{
    /**
     * @var list<string>
     */
    public array $documents;

    /**
     * @param  string  ...$documents  The keys of the documents it belongs to
     */
    public function __construct(
        string ...$documents,
    ) {
        $this->documents = array_values($documents);
    }
}
