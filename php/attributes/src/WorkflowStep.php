<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Make this operation a step of a named workflow, published as Arazzo.
 *
 * The workflow needs declaring nowhere else: it is put together from the steps, and `workflows` in
 * `docuccino.yaml` only adds to one.
 *
 * `parameters`, `body` and `outputs` take Arazzo's runtime expressions, such as `$inputs.x`,
 * `$steps.<id>.outputs.<name>` and `$response.body#/pointer`, so a step can use what an earlier one returned.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::IS_REPEATABLE)]
final readonly class WorkflowStep
{
    /**
     * @param  string  $workflow  The workflow it is a step of
     * @param  int  $order  Where the step runs, low to high
     * @param  string  $id  What later steps call this one, or empty to make one from the operation id
     * @param  string  $description  What the step does, for the consumer
     * @param  array<string, mixed>  $parameters  For each parameter, as the operation names it, a literal or a runtime expression
     * @param  array<string, mixed>  $body  The request payload, its members literals or runtime expressions
     * @param  string  $contentType  The media type the body is sent as
     * @param  array<string, string>  $outputs  For each name, the runtime expression that reads it
     */
    public function __construct(
        public string $workflow,
        public int $order,
        public string $id = '',
        public string $description = '',
        public array $parameters = [],
        public array $body = [],
        public string $contentType = 'application/json',
        public array $outputs = [],
    ) {}
}
