<?php

declare(strict_types=1);

namespace Docuccino\Core\Extensions\Validation;

/**
 * Takes out of a field's keywords those that JSON Schema refuses with the value or the type they ended up with. Each rule
 * writes its own, and only once all are applied is it known what an `accepted` stands beside. What is left is wider.
 *
 * @internal
 */
final class RefusedKeywords
{
    private const array LENGTHS = ['minLength', 'maxLength', 'minItems', 'maxItems', 'minProperties', 'maxProperties'];

    /**
     * The keywords without those, and the names of those.
     *
     * @param  array<string, mixed>  $keywords
     * @return array{array<string, mixed>, list<string>}
     */
    public static function without(array $keywords): array
    {
        $domain = array_intersect_key($keywords, ['type' => true, 'enum' => true]);
        $refused = array_keys(array_filter($keywords, static fn (mixed $value, string $keyword): bool => match (true) {
            in_array($keyword, self::LENGTHS, true) => ! is_int($value) || $value < 0,
            $keyword === 'multipleOf' => $value <= 0,
            $keyword === 'pattern' => FieldExample::rejection(['pattern' => $value], '') === FieldExample::UNSTATABLE,
            $keyword === 'const' => FieldExample::rejection($domain, $value) !== null,
            default => false,
        }, ARRAY_FILTER_USE_BOTH));

        return [array_diff_key($keywords, array_flip($refused)), $refused];
    }
}
