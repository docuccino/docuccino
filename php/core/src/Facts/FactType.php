<?php

declare(strict_types=1);

namespace Docuccino\Core\Facts;

use Docuccino\Core\Draft\DescriptionAppender;
use Docuccino\Core\Draft\SchemaKeywords;
use Docuccino\Core\Extensions\Schema\EnumDecoration;
use Docuccino\Core\Extensions\Validation\FieldExample;
use Docuccino\Core\Support\Arr;

/**
 * The type a fact states: kinds and constraints any language can say, or a whole `schema`. Read, it is a schema as the
 * draft holds one; {@see FactTypeWriter} is the other way.
 *
 * @internal
 */
final class FactType
{
    public const array SCALARS = ['string' => 'string', 'int' => 'integer', 'float' => 'number', 'bool' => 'boolean'];

    /** The constraints whose value counts something. */
    private const array COUNTS = ['minLength', 'maxLength', 'minItems', 'maxItems'];

    /** The constraints whose value is a number the parameter is compared with. */
    private const array NUMBERS = ['minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum', 'multipleOf'];

    /**
     * The schema that the members of a fact state, or null where they state none or it cannot be read.
     *
     * @param  array<array-key, mixed>  $fact
     * @return array<string, mixed>|null
     */
    public static function stated(array $fact, string $at, ValueReader $reader): ?array
    {
        if (! array_key_exists('type', $fact)) {
            return array_key_exists('schema', $fact) ? TypeReader::literal($fact['schema'], $at.'.schema', $reader) : null;
        }
        if (array_key_exists('schema', $fact)) {
            $reader->report($at, 'has a `type` and a `schema`, which may say two things');

            return null;
        }

        $schema = self::whole($fact['type'], $at.'.type', $reader);
        if ($schema === null) {
            return null;
        }

        // One left out only means the document says less.
        foreach (array_key_exists('constraints', $fact) ? $reader->list($fact['constraints'], $at.'.constraints') : [] as $index => $sent) {
            $where = "{$at}.constraints[{$index}]";
            $constraint = $reader->object($sent, $where);
            $schema = $constraint === null ? $schema : self::constrained($schema, $constraint, $where, $reader);
        }

        return $schema;
    }

    /**
     * The schema a type publishes, or null where any of it was not read: that may be that it takes more, such as null.
     * What only says less without a part of it stands.
     *
     * @return array<string, mixed>|null
     */
    public static function whole(mixed $type, string $at, ValueReader $reader): ?array
    {
        $losses = $reader->losses();
        $schema = self::read($type, $at, $reader);

        return $reader->losses() > $losses ? null : $schema;
    }

    /** Whether a keyword is sent as a constraint beside the type. A scalar's `format` is part of its type. */
    public static function isConstraint(string $keyword): bool
    {
        return in_array($keyword, [...self::COUNTS, ...self::NUMBERS, 'pattern', 'enum'], true);
    }

    /**
     * The schema a type publishes, or null where any part cannot be read: half a union would refuse too much.
     *
     * @return array<string, mixed>|null
     */
    public static function read(mixed $value, string $at, ValueReader $reader, int $levels = TypeReader::MAX_NESTING): ?array
    {
        $type = $reader->object($value, $at);
        $kind = $type === null ? null : $reader->oneOf($type, 'kind', ['scalar', 'literal', 'null', 'list', 'map', 'union', 'intersection', 'object', 'ref', 'unknown'], $at);
        if ($type === null || $kind === null) {
            return null;
        }

        if ($levels === 0) {
            $reader->report($at, 'nests more than '.TypeReader::MAX_NESTING.' deep');

            return null;
        }

        $reader->reportUnread($type, ['kind', ...match ($kind) {
            'scalar' => ['scalar', 'format'],
            'literal' => ['value'],
            'null' => [],
            'list' => ['items', 'itemConstraints'],
            'map' => ['key', 'value'],
            'union', 'intersection' => ['members'],
            'object' => ['fields'],
            'ref' => ['type'],
            'unknown' => ['reason'],
        }], $at);
        $inner = static fn (mixed $value, string $at): ?array => self::read($value, $at, $reader, $levels - 1);

        return match ($kind) {
            'scalar' => self::scalar($type, $at, $reader),
            'literal' => self::literal($type['value'] ?? null, $at.'.value', $reader),
            'null' => ['type' => 'null'],
            'list' => self::holding(self::limited($inner($type['items'] ?? null, $at.'.items'), $type, $at, $reader), 'array', 'items'),
            'map' => self::keyed($inner($type['key'] ?? null, $at.'.key'), $at.'.key', $reader)
                ? self::holding($inner($type['value'] ?? null, $at.'.value'), 'object', 'additionalProperties')
                : null,
            'union', 'intersection' => self::combined($kind, $reader->items($type['members'] ?? null, $at.'.members', $inner), $at.'.members', $reader),
            'object' => FieldReader::object($type['fields'] ?? null, $at.'.fields', $reader, $inner),
            'ref' => self::reference($type, $at, $reader),
            'unknown' => [],
        };
    }

    /**
     * @param  array<array-key, mixed>  $type
     * @return array<string, mixed>|null
     */
    private static function scalar(array $type, string $at, ValueReader $reader): ?array
    {
        $scalar = $reader->oneOf($type, 'scalar', array_keys(self::SCALARS), $at);
        if ($scalar === null) {
            return null;
        }

        $format = $reader->optionalText($type, 'format', $at);

        return ['type' => self::SCALARS[$scalar], ...($format === null ? [] : ['format' => $format])];
    }

    /** @return array<string, mixed>|null */
    private static function literal(mixed $value, string $at, ValueReader $reader): ?array
    {
        $type = match (true) {
            is_string($value) => 'string',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_bool($value) => 'boolean',
            default => null,
        };
        if ($type === null) {
            $reader->report($at, 'is not text, a number, true or false');

            return null;
        }

        return ['type' => $type, 'const' => $value];
    }

    /**
     * What a list holds, with the constraints on each of them.
     *
     * @param  array<string, mixed>|null  $items
     * @param  array<array-key, mixed>  $type
     * @return array<string, mixed>|null
     */
    private static function limited(?array $items, array $type, string $at, ValueReader $reader): ?array
    {
        return $items === null ? null : $reader->sayingLess(static function () use ($items, $type, $at, $reader): array {
            ['schema' => $items, 'format' => $format, 'notes' => $notes, 'paraphrased' => $paraphrased] = FieldReader::limited($items, $type, 'itemConstraints', $at, $reader);
            $note = array_reduce([...$notes, ...$paraphrased], DescriptionAppender::joined(...));

            return $items + ($format === null ? [] : ['format' => $format]) + ($note === null ? [] : ['description' => $note]);
        });
    }

    /** @param  array<string, mixed>|null  $key */
    private static function keyed(?array $key, string $at, ValueReader $reader): bool
    {
        if ($key !== null && $key !== ['type' => 'string']) {
            $reader->report($at, 'is not a string, which is all that is read');
        }

        return $key === ['type' => 'string'];
    }

    /**
     * @param  array<string, mixed>|null  $inner
     * @return array<string, mixed>|null
     */
    private static function holding(?array $inner, string $type, string $keyword): ?array
    {
        return $inner === null ? null : ['type' => $type, $keyword => $inner];
    }

    /**
     * @param  list<array<string, mixed>>|null  $members
     * @return array<string, mixed>|null
     */
    private static function combined(string $kind, ?array $members, string $at, ValueReader $reader): ?array
    {
        if ($members === []) {
            $reader->report($at, 'is empty, so it says nothing of what is accepted');
        }
        if ($members === null || $members === []) {
            return null;
        }

        if ($kind === 'intersection') {
            return ['allOf' => $members];
        }

        // One type that may also be null is spelled in its own `type`. A `const` there would still refuse null.
        $first = $members[0];
        if (count($members) === 2 && $members[1] === ['type' => 'null'] && is_string($first['type'] ?? null) && $first['type'] !== 'null'
            && ! array_key_exists('const', $first)) {
            return [...$first, 'type' => [$first['type'], 'null']];
        }

        return ['anyOf' => $members];
    }

    /**
     * @param  array<array-key, mixed>  $type
     * @return array<string, mixed>|null
     */
    private static function reference(array $type, string $at, ValueReader $reader): ?array
    {
        $key = $reader->spelling($type['type'] ?? null, $at.'.type');

        return $key === null ? null : ['$ref' => TypeReferences::to($key)];
    }

    /**
     * A schema with one more constraint on it, or as it was where the constraint cannot be read.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<array-key, mixed>  $constraint
     * @return array<string, mixed>
     */
    public static function constrained(array $schema, array $constraint, string $at, ValueReader $reader): array
    {
        $is = $constraint['is'] ?? null;
        $keyword = $is === 'oneOf' ? 'enum' : $is;
        if (! is_string($keyword) || $is === 'enum' || ! self::isConstraint($keyword)) {
            $reader->reportLimit($at, 'is not a constraint this reads');

            return $schema;
        }

        $value = $constraint[$is === 'oneOf' ? 'values' : 'value'] ?? null;
        $types = array_filter((array) ($schema['type'] ?? []), is_string(...));
        $about = SchemaKeywords::typesOf($keyword);
        if ($types === [] || ($about !== null && array_intersect($about, $types) === []) || ! self::holds($keyword, $value, $types, $schema)) {
            $reader->reportLimit($at, 'is not a constraint this reads');

            return $schema;
        }

        $reader->reportUnread($constraint, $is === 'oneOf' ? ['is', 'values', 'closed', 'names', 'descriptions'] : ['is', 'value'], $at);
        if ($is === 'oneOf' && ($constraint['closed'] ?? null) !== true) {
            $reader->report($at, 'does not say its values are all there are, so any is accepted');

            return $schema;
        }
        if (array_key_exists($keyword, $schema)) {
            $reader->reportLimit($at, 'states a second `'.($is === 'oneOf' ? 'oneOf' : $keyword).'`, so the first stands');

            return $schema;
        }

        return $is === 'oneOf' && is_array($value)
            ? self::listed($schema, $value, $constraint, $at, $reader)
            : [...$schema, $keyword => $value];
    }

    /**
     * Whether a value is one the type and its limits accept. A `format` says no more than what the text is for, and what
     * another type takes is not known here, so anything is let through where one is named.
     *
     * @param  array<array-key, mixed>  $schema
     * @param  bool  $isLiteral  whether it may refuse what a part of it accepts, so only the items of a list are followed
     */
    public static function accepts(array $schema, mixed $value, bool $isLiteral = false): bool
    {
        $limits = self::limits($schema, $isLiteral);
        $sent = json_encode($value, JSON_PRESERVE_ZERO_FRACTION);

        return $limits === [] || ($sent !== false && FieldExample::rejection($limits, json_decode($sent)) === null);
    }

    /**
     * @param  array<array-key, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function limits(array $schema, bool $isLiteral): array
    {
        $each = static fn (mixed $inner): mixed => is_array($inner) ? (object) self::limits($inner, $isLiteral) : $inner;
        $limits = [];
        foreach (Arr::stringKeyed($schema) as $keyword => $value) {
            $position = $isLiteral && $keyword !== 'items' ? null : SchemaKeywords::positionOf((string) $keyword);
            if ($position === SchemaKeywords::POSITION_SCHEMA) {
                $limits[$keyword] = $each($value);
            } elseif ($position !== null && is_array($value)) {
                $members = array_map($each, $value);
                $limits[$keyword] = $position === SchemaKeywords::POSITION_SCHEMA_MAP ? (object) $members : $members;
            } elseif (in_array($keyword, ['type', 'const', 'required'], true) || self::isConstraint((string) $keyword)) {
                $limits[$keyword] = $value;
            }
        }

        return $limits;
    }

    /**
     * A closed list with a name and a description for each value, where they were sent.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<mixed>  $values
     * @param  array<array-key, mixed>  $constraint
     * @return array<string, mixed>
     */
    private static function listed(array $schema, array $values, array $constraint, string $at, ValueReader $reader): array
    {
        $beside = [
            'names' => array_key_exists('names', $constraint) ? $reader->names($constraint['names'], $at.'.names') : null,
            'descriptions' => array_key_exists('descriptions', $constraint)
                ? $reader->proses($constraint['descriptions'], $at.'.descriptions')
                : null,
        ];
        foreach ($beside as $member => $texts) {
            if ($texts !== null && count($texts) !== count($values)) {
                $reader->report("{$at}.{$member}", 'does not have one for each value');
                $beside[$member] = null;
            }
        }

        $keys = array_map(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '', $values);

        return EnumDecoration::apply(
            [...$schema, 'enum' => $values],
            'names',
            $beside['names'] ?? [],
            $beside['descriptions'] === null ? [] : array_combine($keys, $beside['descriptions']),
        );
    }

    /**
     * @param  array<array-key, string>  $types
     * @param  array<string, mixed>  $schema
     */
    private static function holds(string $keyword, mixed $value, array $types, array $schema): bool
    {
        return match (true) {
            in_array($keyword, self::COUNTS, true) => is_int($value) && $value >= 0,
            // Not a whole number is no bound of one, and a multiple of nothing is nothing.
            in_array($keyword, self::NUMBERS, true) => (is_int($value) || (is_float($value) && ! in_array('integer', $types, true)))
                && ($keyword !== 'multipleOf' || $value > 0),
            $keyword === 'pattern' => is_string($value) && $value !== '',
            // One value the type cannot hold means the list was not understood, and one short refuses too much.
            default => is_array($value) && array_is_list($value) && $value !== []
                && array_filter($value, is_scalar(...)) === $value
                && SchemaKeywords::survivor($schema, 'enum', $value) === [$value],
        };
    }
}
