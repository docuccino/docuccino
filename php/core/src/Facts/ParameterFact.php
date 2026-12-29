<?php

declare(strict_types=1);

namespace Docuccino\Core\Facts;

use Docuccino\Core\Patch\Contribution;

/**
 * One parameter an operation takes, as whoever found it states it: the `parameter` fact of
 * docs/design/multi-language.md §4. It says nothing in PHP's or JSON Schema's words, because every
 * language's adapter has to be able to send one.
 *
 * @internal
 */
final readonly class ParameterFact
{
    /**
     * @param  'query'  $in
     * @param  'string'|'int'  $scalar
     * @param  list<string>  $notes  sentences that hold under any description, so they outlive one written over this
     */
    public function __construct(
        public string $in,
        public string $name,
        public string $scalar,
        public bool $required,
        public Contribution $by,
        public ?string $description = null,
        public array $notes = [],
    ) {}
}
