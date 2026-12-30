<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Declare or refine a response for a status.
 *
 * Repeat it to document several statuses.
 *
 * `ErrorComponent` on the error itself names it wherever it is sent; an `errorComponent` here names it at one
 * status of one operation, and nothing below 400. `SchemaName` on a type names its schema; a `schemaName` here
 * names that of the body, for a union or a body the application wraps, where there is no type to write it on.
 *
 * On a webhook only `status`, `type`, `description` and `mediaType` are read; the others are ignored without a
 * report.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::IS_REPEATABLE)]
final readonly class Response
{
    /**
     * What a null `mediaType` is read as.
     */
    public const string DEFAULT_MEDIA_TYPE = 'application/json';

    /**
     * @param  int  $status  The HTTP status
     * @param  string|null  $type  The type of the body
     * @param  string|null  $description  What the response means, for the consumer
     * @param  string|null  $mediaType  The media type of the body
     * @param  string|null  $errorComponent  The shared component an error at this status is published under
     * @param  string|null  $schemaName  The name of the body's schema
     * @param  string|null  $schemaDescription  What the schema `schemaName` names is; every declaration naming one schema must agree
     */
    public function __construct(
        public int $status = 200,
        public ?string $type = null,
        public ?string $description = null,
        public ?string $mediaType = null,
        public ?string $errorComponent = null,
        public ?string $schemaName = null,
        public ?string $schemaDescription = null,
    ) {}
}
