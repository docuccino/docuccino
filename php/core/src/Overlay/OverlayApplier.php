<?php

declare(strict_types=1);

namespace Docuccino\Core\Overlay;

use Docuccino\Core\Diagnostics\Diagnostic;
use Docuccino\Core\Diagnostics\Severity;
use Docuccino\Core\Document\DocumentMembers;
use Docuccino\Core\Extensions\Schema\EnumDecoration;
use Docuccino\Core\Support\Arr;

/**
 * Applies an {@see OverlayDocument} to a document array as the Overlay(45) precedence layer
 * (docs/design/uir-and-extensions.md §7). {@see TargetResolver} resolves each action's `target`;
 * `update` deep-merges an object (update wins) or replaces a scalar/array, `remove` deletes the
 * matched node.
 *
 * Every value an `update` changes is recorded in the affected node's `x-docuccino.provenance`
 * (`producer`/`layer: overlay`, prior value in `overrode`), so the "why is it documented this way"
 * trail survives regeneration. A map of names (`paths`, `properties`) is no node and takes no record: each
 * member of it that changed does. An unsupported selector errors, a target matching nothing warns —
 * never a silent skip.
 *
 * @internal
 */
final class OverlayApplier
{
    public function __construct(
        private readonly TargetResolver $resolver = new TargetResolver,
    ) {}

    /**
     * @param  array<string, mixed>  $document
     */
    public function apply(array $document, OverlayDocument $overlay): OverlayResult
    {
        /** @var list<Diagnostic> $diagnostics */
        $diagnostics = [];

        foreach ($overlay->actions as $action) {
            $document = $this->applyAction($document, $action, $diagnostics);
        }

        return new OverlayResult(Arr::stringKeyed($document), $diagnostics);
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  list<Diagnostic>  $diagnostics
     * @return array<string, mixed>
     */
    private function applyAction(array $document, OverlayAction $action, array &$diagnostics): array
    {
        if ($action->remove && $action->hasUpdate) {
            $diagnostics[] = new Diagnostic(
                severity: Severity::Error,
                code: 'overlay.conflicting-operation',
                message: sprintf('Overlay action for target "%s" declares both "update" and "remove"; an action must carry exactly one operation.', $action->target),
                help: 'Split the action into two: one with "update" and one with "remove".',
            );

            return $document;
        }

        try {
            $paths = $this->resolver->resolve($action->target, $document);
        } catch (UnsupportedSelectorException $e) {
            $diagnostics[] = new Diagnostic(
                severity: Severity::Error,
                code: 'overlay.unsupported-selector',
                message: $e->getMessage(),
                help: 'Rewrite the target using the supported subset: object members, array indexes, and [?(@.field==\'value\')] equality filters.',
            );

            return $document;
        }

        if ($paths === []) {
            $diagnostics[] = new Diagnostic(
                severity: Severity::Warning,
                code: 'overlay.target-missing',
                message: sprintf('Overlay target "%s" matched no node; the action had no effect.', $action->target),
            );

            return $document;
        }

        return $action->remove
            ? $this->applyRemove($document, $paths)
            : $this->applyUpdate($document, $paths, $action->update, $diagnostics);
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  list<list<int|string>>  $paths
     * @return array<string, mixed>
     */
    private function applyRemove(array $document, array $paths): array
    {
        // Remove deepest / highest-index matches first so earlier list indexes never shift.
        usort($paths, static function (array $a, array $b): int {
            $n = min(count($a), count($b));
            for ($i = 0; $i < $n; $i++) {
                if ($a[$i] === $b[$i]) {
                    continue;
                }

                if (is_int($a[$i]) && is_int($b[$i])) {
                    return $b[$i] <=> $a[$i];
                }

                return strcmp((string) $b[$i], (string) $a[$i]);
            }

            return count($b) <=> count($a);
        });

        foreach ($paths as $path) {
            $document = Arr::stringKeyed($this->removeAt($document, $path));
        }

        return $document;
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  list<list<int|string>>  $paths
     * @param  list<Diagnostic>  $diagnostics
     * @return array<string, mixed>
     */
    private function applyUpdate(array $document, array $paths, mixed $update, array &$diagnostics): array
    {
        foreach ($paths as $path) {
            $old = Arr::valueAt($document, $path);

            if (self::isMap($update) && ($path === [] || self::holdsNames($document, $path))) {
                foreach ((array) $update as $name => $value) {
                    $document = $this->applyNamed($document, [...$path, $name], $value, $diagnostics);
                }

                continue;
            }

            if (self::isMap($old) && self::isMap($update)) {
                /** @var array<string, mixed> $oldMap */
                $oldMap = $old;
                /** @var array<string, mixed> $updateMap */
                $updateMap = $update;

                $merged = self::deepMerge($oldMap, $updateMap);
                $merged = self::attachProvenance($merged, array_keys($updateMap), $oldMap);
                $document = Arr::stringKeyed($this->setAt($document, $path, $merged));

                continue;
            }

            $document = Arr::stringKeyed($this->setAt($document, $path, $update));
            $parent = array_slice($path, 0, -1);
            $node = Arr::valueAt($document, $parent);
            if (end($path) === 'enum' && is_array($node) && $old !== $update) {
                $document = Arr::stringKeyed($this->setAt($document, $parent, self::withoutNames($node)));
            }
            $document = $this->recordScalarProvenance($document, $path, $old);
        }

        return $document;
    }

    /**
     * One member of a map of names or of the document itself, there already or not.
     *
     * @param  array<string, mixed>  $document
     * @param  non-empty-list<int|string>  $path
     * @param  list<Diagnostic>  $diagnostics
     * @return array<string, mixed>
     */
    private function applyNamed(array $document, array $path, mixed $value, array &$diagnostics): array
    {
        $old = Arr::valueAt($document, $path);
        if (self::isMap($value) && (self::isMap($old) || self::holdsNames($document, $path))) {
            return $this->applyUpdate($document, [$path], $value, $diagnostics);
        }

        if ($old === null && count($path) === 2 && in_array($path[0], ['paths', 'webhooks'], true)) {
            $diagnostics[] = new Diagnostic(
                severity: Severity::Warning,
                code: 'overlay.new-path',
                message: sprintf('An overlay added the %s "%s". It has no identity, so a diff cannot follow it from one version to the next, and nothing checked it.', $path[0] === 'paths' ? 'path' : 'webhook', $path[1]),
                help: 'Write it as OpenAPI in a file of its own, and list that file under `additions` of the document. An overlay is for changing what is there.',
            );
        }

        // Nothing may stand beside a `$ref`, and no member of the document itself is recorded on.
        if (self::isMap($value) && is_array($value) && ! isset($value['$ref']) && count($path) > 1) {
            $value = Arr::stringKeyed($value);
            $value = self::attachProvenance($value, array_keys($value), []);
        }

        return Arr::stringKeyed($this->setAt($document, $path, $value));
    }

    /**
     * Whether what is at the path is a map of names, as {@see DocumentMembers} reads the members on the way.
     *
     * @param  array<string, mixed>  $document
     * @param  list<int|string>  $path
     */
    private static function holdsNames(array $document, array $path): bool
    {
        $node = $document;
        $map = null;
        foreach ($path as $key) {
            $node = is_array($node) ? $node[$key] ?? null : null;
            if (is_int($key)) {
                $map = null;
            } elseif (DocumentMembers::holdsData($key, $node, $map)) {
                return false;
            } else {
                $map = DocumentMembers::nameMap($key, $map);
            }
        }

        return $map !== null && ! (is_array($node) && $node !== [] && array_is_list($node));
    }

    /**
     * Provenance for a replaced scalar/array leaf hangs off the parent node.
     *
     * @param  array<string, mixed>  $document
     * @param  list<int|string>  $path
     * @return array<string, mixed>
     */
    private function recordScalarProvenance(array $document, array $path, mixed $old): array
    {
        if ($path === []) {
            return $document;
        }

        $field = $path[count($path) - 1];
        if (! is_string($field)) {
            return $document;
        }

        $parentPath = array_slice($path, 0, -1);
        if ($parentPath === []) {
            return $document;
        }

        $parent = Arr::valueAt($document, $parentPath);
        if (! self::isMap($parent)) {
            return $document;
        }

        /** @var array<string, mixed> $parentMap */
        $parentMap = $parent;
        $overrode = $old === null ? [] : [$field => $old];
        $parentMap = self::attachProvenance($parentMap, [$field], $overrode);

        return Arr::stringKeyed($this->setAt($document, $parentPath, $parentMap));
    }

    /**
     * @param  array<array-key, mixed>  $document
     * @param  list<int|string>  $path
     * @return array<array-key, mixed>
     */
    private function setAt(array $document, array $path, mixed $value): array
    {
        if ($path === []) {
            return is_array($value) ? $value : $document;
        }

        $key = $path[0];
        $rest = array_slice($path, 1);

        if ($rest === []) {
            $document[$key] = $value;

            return $document;
        }

        $child = $document[$key] ?? null;
        $document[$key] = $this->setAt(is_array($child) ? $child : [], $rest, $value);

        return $document;
    }

    /**
     * @param  array<array-key, mixed>  $document
     * @param  list<int|string>  $path
     * @return array<array-key, mixed>
     */
    private function removeAt(array $document, array $path): array
    {
        if ($path === []) {
            return $document;
        }

        $key = $path[0];
        $rest = array_slice($path, 1);

        if ($rest === []) {
            if (! array_key_exists($key, $document)) {
                return $document;
            }

            $wasList = array_is_list($document);
            unset($document[$key]);

            return $wasList ? array_values($document) : $document;
        }

        $child = $document[$key] ?? null;
        if (is_array($child)) {
            $document[$key] = $this->removeAt($child, $rest);
        }

        return $document;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  list<int|string>  $fields
     * @param  array<string, mixed>  $previousValues  prior values keyed by field, for `overrode`
     * @return array<string, mixed>
     */
    private static function attachProvenance(array $node, array $fields, array $previousValues): array
    {
        $stringFields = array_map(static fn (int|string $f): string => (string) $f, $fields);

        $docuccino = isset($node['x-docuccino']) && is_array($node['x-docuccino']) ? Arr::stringKeyed($node['x-docuccino']) : [];
        $provenance = isset($docuccino['provenance']) && is_array($docuccino['provenance']) ? array_values($docuccino['provenance']) : [];

        $overrode = [];
        foreach ($stringFields as $field) {
            if (array_key_exists($field, $previousValues)) {
                $overrode[] = ['field' => $field, 'value' => $previousValues[$field]];
            }
        }

        $record = ['producer' => 'overlay', 'layer' => 'overlay', 'fields' => $stringFields];
        if ($overrode !== []) {
            $record['overrode'] = $overrode;
        }

        $provenance[] = $record;
        $docuccino['provenance'] = $provenance;
        $node['x-docuccino'] = $docuccino;

        return $node;
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @return array<string, mixed>
     */
    private static function deepMerge(array $a, array $b): array
    {
        if (is_array($b['enum'] ?? null) && $b['enum'] !== ($a['enum'] ?? null)) {
            $a = self::withoutNames($a);
        }

        foreach ($b as $key => $value) {
            if (array_key_exists($key, $a) && self::isMap($a[$key]) && self::isMap($value)) {
                /** @var array<string, mixed> $existing */
                $existing = $a[$key];
                /** @var array<string, mixed> $incoming */
                $incoming = $value;
                $a[$key] = self::deepMerge($existing, $incoming);

                continue;
            }

            $a[$key] = $value;
        }

        return $a;
    }

    /**
     * An enum is named by position, so what named the old list says nothing true of another.
     *
     * @param  array<array-key, mixed>  $node
     * @return ($node is array<string, mixed> ? array<string, mixed> : array<array-key, mixed>)
     */
    private static function withoutNames(array $node): array
    {
        return array_diff_key($node, array_flip(EnumDecoration::KEYS));
    }

    private static function isMap(mixed $value): bool
    {
        return is_array($value) && $value !== [] && ! array_is_list($value);
    }
}
