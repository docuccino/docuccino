<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Publish a class as a webhook your API delivers.
 *
 * The type it is on is the payload, unless `payload` names another. `Group`, `Response`, `DeprecatedOperation`,
 * `Internal`, `InDocs` and `ExcludeFromDocs` can stand beside it.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Webhook
{
    /**
     * @param  string  $name  The key it is published under
     * @param  string  $method  The HTTP method the receiving endpoint implements
     * @param  string|null  $payload  The type of the body, or null for the type it is on
     * @param  string  $mediaType  The media type the body is delivered as
     */
    public function __construct(
        public string $name,
        public string $method = 'post',
        public ?string $payload = null,
        public string $mediaType = 'application/json',
    ) {}
}
