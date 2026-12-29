<?php

declare(strict_types=1);

namespace Docuccino\Core\Facts;

use Docuccino\Core\Patch\Contribution;
use LogicException;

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
     * @param  int|null  $default  the value a request that sends none gets. This and the bounds are for an `int`
     *                             alone, and null leaves each unstated
     */
    public function __construct(
        public string $in,
        public string $name,
        public string $scalar,
        public bool $required,
        public Contribution $by,
        public ?string $description = null,
        public array $notes = [],
        public ?int $default = null,
        public ?int $minimum = null,
        public ?int $maximum = null,
    ) {}

    /**
     * The fact as a bundle carries it, which {@see FactsBundle} reads back.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        // Neither is read back yet. Losing a specificity would change who wins, and losing a confidence
        // would change the provenance that is published.
        if ($this->by->confidence !== null || $this->by->specificity !== 0) {
            throw new LogicException('A bundled parameter fact cannot carry a confidence or a specificity.');
        }

        if ($this->scalar !== 'int' && ($this->default ?? $this->minimum ?? $this->maximum) !== null) {
            throw new LogicException('A bundled parameter fact can only carry a default or a bound for an int.');
        }

        $constraints = array_map(static fn (string $note): array => ['is' => 'note', 'note' => $note], $this->notes);
        foreach (['minimum' => $this->minimum, 'maximum' => $this->maximum] as $is => $value) {
            if ($value !== null) {
                $constraints[] = ['is' => $is, 'value' => $value];
            }
        }

        return [
            'fact' => 'parameter',
            'affects' => $this->in,
            'producer' => $this->by->producer,
            'layer' => $this->by->layer->label(),
            'name' => $this->name,
            'type' => ['kind' => 'scalar', 'scalar' => $this->scalar],
            'presence' => $this->required ? 'required' : 'optional',
            ...($this->description === null ? [] : ['description' => $this->description]),
            ...($this->default === null ? [] : ['default' => $this->default]),
            ...($constraints === [] ? [] : ['constraints' => $constraints]),
            ...($this->by->source === null ? [] : ['source' => $this->by->source->toArray()]),
        ];
    }
}
