<?php

declare(strict_types=1);

namespace Docuccino\Core\Facts;

use Docuccino\Core\Links\BindingTake;
use Docuccino\Core\Links\BodyGive;
use Docuccino\Core\Links\DeclaredLink;
use Docuccino\Core\Links\OperationLinks;
use Docuccino\Core\Patch\Layer;
use Docuccino\Core\Support\Arr;
use Docuccino\Core\Support\Json;

/**
 * Reads the `links` of an operation. Each part is read whole or left out: one part fewer is a link fewer, and a part
 * half read could be a link to the wrong record.
 *
 * @internal
 */
final class OperationLinksReader
{
    public static function read(mixed $value, string $at, ValueReader $reader): ?OperationLinks
    {
        $sent = $reader->object($value, $at);
        if ($sent === null) {
            return null;
        }
        $reader->reportUnread($sent, ['takes', 'gives', 'declared', 'unreadable'], $at);

        $takes = array_key_exists('takes', $sent) ? $reader->object($sent['takes'], $at.'.takes') ?? [] : [];
        $gives = array_key_exists('gives', $sent) ? $reader->list($sent['gives'], $at.'.gives') : [];
        $declared = array_key_exists('declared', $sent) ? $reader->list($sent['declared'], $at.'.declared') : [];

        return new OperationLinks(
            self::parts($takes, $at.'.takes', $reader, BindingTake::fromArray(...)),
            array_values(self::parts($gives, $at.'.gives', $reader, static fn (array $give): ?BodyGive => preg_match('#\A(/[^/\x00-\x1F]*)+\z#', is_string($give['pointer'] ?? null) ? $give['pointer'] : '') === 1 ? BodyGive::fromArray($give) : null)),
            array_values(self::parts($declared, $at.'.declared', $reader, static fn (array $link): ?DeclaredLink => self::declared($link, $at.'.declared', $reader))),
            array_key_exists('unreadable', $sent) ? $reader->items($sent['unreadable'], $at.'.unreadable', $reader->spelling(...)) ?? [] : [],
        );
    }

    /** @param  array<string, mixed>  $link */
    private static function declared(array $link, string $at, ValueReader $reader): ?DeclaredLink
    {
        $declared = DeclaredLink::fromArray($link);
        $layer = $declared === null ? null : Layer::fromLabel($declared->layer);
        $placed = ! array_key_exists('source', $link) || $reader->source($link['source'], $at.'.source') !== null;

        return $placed && $layer !== null && $layer->value <= Layer::Attribute->value ? $declared : null;
    }

    /**
     * @template T of BindingTake|BodyGive|DeclaredLink
     *
     * @param  array<array-key, mixed>  $sent
     * @param  callable(array<string, mixed>): (T|null)  $read
     * @return array<string, T>
     */
    private static function parts(array $sent, string $at, ValueReader $reader, callable $read): array
    {
        $parts = [];
        foreach ($sent as $key => $value) {
            $value = Arr::stringKeyed($reader->object($value, "{$at}.{$key}") ?? []);
            $part = $read($value);
            // Anything it holds otherwise than it was sent was not understood.
            if ($part === null || Json::stable($value + $part->toArray()) !== Json::stable($part->toArray())) {
                $reader->report("{$at}.{$key}", 'is not something a link can be made of, so it is left out');
            } else {
                $parts[(string) $key] = $part;
            }
        }

        return $parts;
    }
}
