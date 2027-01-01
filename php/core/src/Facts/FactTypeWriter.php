<?php

declare(strict_types=1);

namespace Docuccino\Core\Facts;

use Docuccino\Core\Contract\Pointer;
use Docuccino\Core\Extensions\Schema\ComponentNames;
use Docuccino\Core\Extensions\Schema\EnumDecoration;
use stdClass;

/**
 * A schema as the type that {@see FactType} reads. A schema that the kinds and
 * constraints do not say exactly, keyword for keyword and in order, is sent whole as `schema` instead.
 *
 * @internal
 */
final class FactTypeWriter
{
    /** What a schema that accepts anything says of itself. */
    private const array ANY = ['kind' => 'unknown', 'reason' => 'Nothing is known of its shape.'];

    /**
     * A schema as the members of a fact: a `type` and any `constraints`, or a `schema`.
     *
     * @param  array<string, mixed>  $schema
     * @return array{type?: array<string, mixed>, constraints?: list<array<string, mixed>>, schema?: array<string, mixed>|stdClass}
     */
    public static function toArray(array $schema): array
    {
        [$type, $constraints] = self::split($schema);
        $kind = self::kind($type);
        if ($kind !== null) {
            // What reads it back decides whether it says the same.
            $reader = new ValueReader;
            $read = FactType::read($kind, '', $reader);
            foreach ($constraints as $constraint) {
                $read = $read === null ? null : FactType::constrained($read, $constraint, '', $reader);
            }
            if ($read !== null && $reader->problems() === [] && self::same($read, $schema)) {
                return $constraints === [] ? ['type' => $kind] : ['type' => $kind, 'constraints' => $constraints];
            }
        }

        $sent = LiteralObjects::sent($schema);

        return ['schema' => $sent === [] ? new stdClass : $sent];
    }

    /**
     * Whether two schemas have the same keywords in the same order. A list may have been named in one spelling, which
     * is a setting of the document and not part of the fact.
     *
     * @param  array<string, mixed>  $read
     * @param  array<string, mixed>  $schema
     */
    private static function same(array $read, array $schema): bool
    {
        $items = $schema['items'] ?? null;
        $naming = EnumDecoration::namingOf(is_array($items) ? $items : $schema);
        $spelled = static fn (array $schema): string|false => json_encode($schema, JSON_PRESERVE_ZERO_FRACTION | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return $spelled(EnumDecoration::named($read, $naming, derive: false)) === $spelled($schema);
    }

    /**
     * A schema without what limits it, and those limits as constraints.
     *
     * @param  array<array-key, mixed>  $schema
     * @return array{array<array-key, mixed>, list<array<string, mixed>>}
     */
    private static function split(array $schema): array
    {
        $constraints = [];
        foreach ($schema as $keyword => $value) {
            if (is_string($keyword) && FactType::isConstraint($keyword)) {
                $constraints[] = $keyword === 'enum' ? self::closedList($value, $schema) : ['is' => $keyword, 'value' => $value];
                unset($schema[$keyword]);
            }
        }

        // What names or describes the values went with them.
        return [array_diff_key($schema, array_flip(EnumDecoration::KEYS)), $constraints];
    }

    /**
     * The values of an `enum`, with the names and the descriptions they came with.
     *
     * @param  array<array-key, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function closedList(mixed $values, array $schema): array
    {
        $names = $schema['x-enum-varnames'] ?? $schema['x-enumNames'] ?? null;
        $descriptions = $schema['x-enum-descriptions'] ?? null;

        return [
            'is' => 'oneOf',
            'values' => $values,
            'closed' => true,
            ...($names === null ? [] : ['names' => $names]),
            ...($descriptions === null ? [] : ['descriptions' => $descriptions]),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $schema
     * @return array<string, mixed>|null
     */
    private static function kind(array $schema): ?array
    {
        if ($schema === []) {
            return self::ANY;
        }

        $type = $schema['type'] ?? null;
        $scalar = array_search($type, FactType::SCALARS, true);

        if (is_array($type) && count($type) === 2 && ($type[1] ?? null) === 'null') {
            return self::among('union', [[...$schema, 'type' => $type[0]], ['type' => 'null']]);
        }

        return match (true) {
            is_string($schema['$ref'] ?? null) => ['kind' => 'ref', 'type' => TypeReferences::keyOf($schema['$ref'])],
            is_array($schema['anyOf'] ?? null) => self::among('union', $schema['anyOf']),
            is_array($schema['allOf'] ?? null) => self::among('intersection', $schema['allOf']),
            $type === 'null' => ['kind' => 'null'],
            array_key_exists('const', $schema) => ['kind' => 'literal', 'value' => $schema['const']],
            $scalar !== false => ['kind' => 'scalar', 'scalar' => $scalar, ...(isset($schema['format']) ? ['format' => $schema['format']] : [])],
            $type === 'array' => self::listOf($schema['items'] ?? null),
            $type === 'object' && isset($schema['additionalProperties']) => self::mapOf($schema['additionalProperties']),
            $type === 'object' => self::object($schema),
            default => null,
        };
    }

    /**
     * @param  array<array-key, mixed>  $schemas
     * @return array<string, mixed>|null
     */
    private static function among(string $kind, array $schemas): ?array
    {
        $members = array_map(self::nested(...), array_values($schemas));

        return in_array(null, $members, true) ? null : ['kind' => $kind, 'members' => $members];
    }

    /**
     * @param  array<array-key, mixed>  $schema
     * @return array<string, mixed>|null
     */
    private static function object(array $schema): ?array
    {
        $required = is_array($schema['required'] ?? null) ? $schema['required'] : [];
        $fields = [];
        foreach (is_array($schema['properties'] ?? null) ? $schema['properties'] : [] as $name => $property) {
            $type = is_array($property) ? self::kind(array_diff_key($property, ['description' => true])) : null;
            if (! is_array($property) || $type === null) {
                return null;
            }

            $fields[] = [
                'name' => (string) $name,
                'type' => $type,
                'presence' => in_array((string) $name, $required, true) ? 'required' : 'optional',
                ...(isset($property['description']) ? ['description' => $property['description']] : []),
            ];
        }

        return ['kind' => 'object', 'fields' => $fields];
    }

    /** @return array<string, mixed>|null */
    private static function listOf(mixed $schema): ?array
    {
        [$items, $constraints] = is_array($schema) ? self::split($schema) : [null, []];
        $type = self::nested($items);

        return $type === null ? null : ['kind' => 'list', 'items' => $type, ...($constraints === [] ? [] : ['itemConstraints' => $constraints])];
    }

    /** @return array<string, mixed>|null */
    private static function mapOf(mixed $schema): ?array
    {
        $type = self::nested($schema);

        return $type === null ? null : ['kind' => 'map', 'key' => ['kind' => 'scalar', 'scalar' => 'string'], 'value' => $type];
    }

    /**
     * A schema inside another, where a constraint can go with it only in a list.
     *
     * @return array<string, mixed>|null
     */
    private static function nested(mixed $schema): ?array
    {
        return is_array($schema) ? self::kind($schema) : null;
    }

    /**
     * A fact as data with the types it names renamed, whatever kind of fact it is.
     *
     * @param  array<string, mixed>  $fact
     * @param  array<string, string>  $renames  as {@see ComponentNames::rename()} takes them
     * @return array<string, mixed>
     */
    public static function renamedIn(array $fact, array $renames): array
    {
        if ($renames !== [] && is_array($fact['type'] ?? null)) {
            $fact['type'] = self::renamed($fact['type'], $renames);
        }
        if ($renames !== [] && is_array($fact['schema'] ?? null)) {
            $fact['schema'] = ComponentNames::rename($fact['schema'], $renames);
        }

        return $fact;
    }

    /**
     * @param  array<array-key, mixed>  $type
     * @param  array<string, string>  $renames
     * @return array<array-key, mixed>
     */
    private static function renamed(array $type, array $renames): array
    {
        $kind = $type['kind'] ?? null;
        if ($kind === 'ref' && is_string($type['type'] ?? null)) {
            $key = $renames[Pointer::escape($type['type'])] ?? null;

            return $key === null ? $type : [...$type, 'type' => Pointer::unescape($key)];
        }
        // `value` is data in a literal and a type in a map.
        $each = static fn (mixed $inner): mixed => is_array($inner) ? self::renamed($inner, $renames) : $inner;
        $inField = static fn (mixed $field): mixed => is_array($field) && isset($field['type']) ? [...$field, 'type' => $each($field['type'])] : $field;
        [$member, $rename] = match ($kind) {
            'list' => ['items', $each],
            'map' => ['value', $each],
            'union', 'intersection' => ['members', static fn (mixed $members): mixed => is_array($members) ? array_map($each, $members) : $members],
            'object' => ['fields', static fn (mixed $fields): mixed => is_array($fields) ? array_map($inField, $fields) : $fields],
            default => [null, $each],
        };
        if ($member !== null && isset($type[$member])) {
            $type[$member] = $rename($type[$member]);
        }

        return $type;
    }
}
