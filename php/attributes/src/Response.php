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
 * Which attribute names what: `ErrorComponent` names an error where the error is defined, `errorComponent`
 * here names one status of one operation, `SchemaName` names a type's schema, `schemaName` here names the
 * schema of the body this declares (the one name a union, or a body the application wraps, can be given,
 * since neither is a type to annotate), and `type` points at the type. Nothing below 400 shares an error
 * body, so an `errorComponent` there names nothing.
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
