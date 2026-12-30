<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Link a response to the operation a client can call next.
 *
 * Links the code proves, such as an id in a response that another route looks its record up by, need no
 * declaration. This is for the rest: a body no model shapes, a value a route takes under a name of its own.
 *
 * A target, status, parameter or response member the document does not have is reported and not linked.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::IS_REPEATABLE)]
final readonly class ResponseLink
{
    /**
     * @param  string  $operation  The operation it leads to: an operation id, or `GET /api/things/{thing}`
     * @param  array<string, mixed>  $parameters  For each parameter of the target, as `id` or `path.id`, a runtime expression such as `$response.body#/data/id`, or a literal
     * @param  string  $name  The link's name, or empty for the target's operation id
     * @param  int|null  $status  The response it sits on; not stated, the first success response
     * @param  string  $description  What following the link does, for the consumer
     */
    public function __construct(
        public string $operation,
        public array $parameters = [],
        public string $name = '',
        public ?int $status = null,
        public string $description = '',
    ) {}
}
