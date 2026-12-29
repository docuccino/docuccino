<?php

declare(strict_types=1);

namespace Docuccino\Core\Facts;

use Docuccino\Core\Support\JsonValue;
use JsonException;

/**
 * The facts read out of a bundle (docs/design/multi-language.md §4), found by the operation they belong to.
 *
 * What cannot be read is left out and named in {@see problems()}, and reading never throws.
 * Nothing here limits how large a bundle may be.
 *
 * @internal
 */
final class FactsBundle
{
    /** The methods an operation may answer, as facts.schema.json lists them. */
    private const array METHODS = ['GET', 'PUT', 'POST', 'DELETE', 'OPTIONS', 'HEAD', 'PATCH', 'TRACE', 'QUERY'];

    /**
     * By method, path and host (`''` for none, and in lower case, since hosts are alike in any). Null for an
     * operation left out, which nothing brings back.
     *
     * @var array<string, array<string, array<string, array{facts: list<Fact>, group: string|null}|null>>>
     */
    private array $operations = [];

    private function __construct(private readonly ValueReader $reader) {}

    public static function read(string $json): self
    {
        $reader = new ValueReader;
        $bundle = new self($reader);

        try {
            $root = $reader->object(JsonValue::decode($json), 'bundle');
        } catch (JsonException) {
            $reader->report('bundle', 'is not JSON, or is nested too deeply to read');

            return $bundle;
        }

        if ($root === null) {
            return $bundle;
        }

        $version = $root['facts'] ?? null;
        if (! is_string($version) || preg_match('/\A0\.\d+\z/', $version) !== 1) {
            $reader->report('bundle.facts', 'is not a version this reads, which is 0.x');

            return $bundle;
        }

        $reader->reportUnread($root, ['facts', 'adapter', 'packages', 'types', 'operations'], 'bundle');

        foreach ($reader->list($root['operations'] ?? null, 'operations') as $index => $operation) {
            $bundle->operation($operation, "operations[{$index}]");
        }

        return $bundle;
    }

    /**
     * Everything a bundle says about one operation, in the order it says it. Which of two wins is the draft's to decide.
     *
     * Null is not an operation with nothing to say: the bundle has none here, or has one it cannot be sure who may
     * call ({@see FactReader::mayRestrict()}, and the rules on an entry in docs/design/multi-language.md §4). Whoever
     * reads a null leaves the operation out of the document, whatever is set for a route that fails to build.
     *
     * @param  string  $method  upper-case, as a bundle spells it
     * @return list<Fact>|null
     */
    public function facts(string $method, string $path, ?string $host = null): ?array
    {
        return $this->operations[$method][$path][strtolower($host ?? '')]['facts'] ?? null;
    }

    /** What the default tag of an operation is made from, where the bundle says. */
    public function group(string $method, string $path, ?string $host = null): ?string
    {
        return $this->operations[$method][$path][strtolower($host ?? '')]['group'] ?? null;
    }

    /**
     * What was left out and where, each safe to print.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        return $this->reader->problems();
    }

    private function operation(mixed $value, string $at): void
    {
        $operation = $this->reader->object($value, $at);
        if ($operation === null) {
            return;
        }

        $this->reader->reportUnread($operation, ['method', 'path', 'host', 'handler', 'group', 'facts'], $at);

        // Where the entry belongs, as near as can be told. One that is not written as it should be may be about an
        // operation that is, and restrict it, so neither is published.
        $method = is_string($operation['method'] ?? null) ? strtoupper(trim($operation['method'])) : '';
        $path = is_string($operation['path'] ?? null) ? self::canonical($operation['path']) : null;
        $host = is_string($operation['host'] ?? null) ? strtolower($operation['host']) : '';

        $read = $this->entry($operation, $path, $at);
        if ($path === null || ! in_array($method, self::METHODS, true)) {
            return;
        }

        if (array_key_exists($host, $this->operations[$method][$path] ?? [])) {
            $this->reader->report($at, 'is a second entry for one operation, so the operation is left out');
            $read = null;
        }

        $this->operations[$method][$path][$host] = $read;
    }

    /**
     * @param  array<array-key, mixed>  $operation
     * @return array{facts: list<Fact>, group: string|null}|null
     */
    private function entry(array $operation, ?string $path, string $at): ?array
    {
        $method = $this->reader->oneOf($operation, 'method', self::METHODS, $at);
        $sent = $this->reader->text($operation, 'path', $at);
        $host = $this->reader->optionalText($operation, 'host', $at);

        if ($sent !== null && ! str_starts_with($sent, '/')) {
            $this->reader->report($at.'.path', 'does not start with a slash');

            return null;
        }

        if ($sent !== null && $sent !== $path) {
            $this->reader->report($at.'.path', "is another way to write `{$path}`, so the operation is left out");

            return null;
        }

        if ($method === null || $sent === null || ($host === null && array_key_exists('host', $operation))) {
            return null;
        }

        $facts = $this->operationFacts($operation['facts'] ?? null, $at.'.facts');

        return $facts === null ? null : ['facts' => $facts, 'group' => $this->reader->optionalText($operation, 'group', $at)];
    }

    /** The one way to write a path. Two that a server would route alike come out the same. */
    private static function canonical(string $path): string
    {
        $path = (string) preg_replace(['/[\x00-\x1F\x7F]/', '/\?(?=})/', '/[?#].*/'], '', $path);
        $path = (string) preg_replace_callback('/%[0-9A-Fa-f]{2}/', static function (array $escape): string {
            $character = rawurldecode($escape[0]);

            return preg_match('/\A[A-Za-z0-9._~-]\z/', $character) === 1 ? $character : strtoupper($escape[0]);
        }, $path);

        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                array_pop($segments);
            } elseif ($segment !== '' && $segment !== '.') {
                $segments[] = $segment;
            }
        }

        return '/'.implode('/', $segments);
    }

    /** @return list<Fact>|null */
    private function operationFacts(mixed $value, string $at): ?array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            $this->reader->report($at, 'is not a list, so its operation is left out');

            return null;
        }

        $facts = [];
        $leftOut = false;
        foreach ($value as $index => $sent) {
            $fact = FactReader::read($sent, "{$at}[{$index}]", $this->reader);
            if ($fact !== null) {
                $facts[] = $fact;
            } elseif (FactReader::mayRestrict($sent)) {
                $this->reader->report("{$at}[{$index}]", 'may say who can use the operation, so the operation is left out');
                $leftOut = true;
            }
        }

        return $leftOut ? null : $facts;
    }
}
