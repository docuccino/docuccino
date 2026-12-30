<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * State every value a property takes.
 *
 * For a closed list that the property's type does not show, such as a string with four values. The list is the
 * author's word: a value missing from it is one the document calls invalid. In a list property it is what each item
 * takes. A property that can be null still can.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Enum
{
    /**
     * @var list<string|int|float|bool|null>
     */
    public array $values;

    /**
     * @param  array<array-key, string|int|float|bool|null>  $values  The values, as they are sent
     */
    public function __construct(
        array $values,
    ) {
        $this->values = array_values($values);
    }
}
