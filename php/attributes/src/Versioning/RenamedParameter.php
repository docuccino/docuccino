<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes\Versioning;

use Attribute;

/**
 * Declare a query, header or cookie parameter that older versions call something else.
 *
 * A path parameter is refused: a client sends the path and never the parameter's name.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class RenamedParameter
{
    /**
     * @param  string  $in  Where it travels: `query`, `header` or `cookie`
     * @param  string  $from  The parameter's name before the change
     * @param  string  $to  The parameter's name in the code today
     */
    public function __construct(
        public string $in,
        public string $from,
        public string $to,
    ) {}
}
