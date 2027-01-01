<?php

declare(strict_types=1);

namespace Docuccino\Core\Additions;

use Docuccino\Core\Contract\Pointer;
use Docuccino\Core\Contract\Refs;
use Docuccino\Core\Diagnostics\Diagnostic;
use Docuccino\Core\Diagnostics\Severity;
use Docuccino\Core\Diff\PathOperations;
use Docuccino\Core\Document\DocumentMembers;
use Docuccino\Core\Document\Operation;
use Docuccino\Core\Document\PathItem;
use Docuccino\Core\Emit\OpenApi30Upgrade;
use Docuccino\Core\Extensions\Context\DocumentConfig;
use Docuccino\Core\Identity\IdentityGenerator;
use Docuccino\Core\Identity\OperationIdentities;
use Docuccino\Core\Patch\Layer;
use Docuccino\Core\Provenance\ProvenanceRecord;
use Docuccino\Core\Provenance\Source;
use Docuccino\Core\Reader\DocumentDecoder;
use Docuccino\Core\Reader\DocumentFinding;
use Docuccino\Core\Reader\FindingSource;
use Docuccino\Core\Reader\Inspector;
use Docuccino\Core\Reader\NodeManifest;
use Docuccino\Core\Reader\ReadDocument;
use Docuccino\Core\Reader\SourceMap;
use Docuccino\Core\Reader\Syntax;
use Docuccino\Core\Reader\UnreadableDocumentException;
use Docuccino\Core\Support\Hydrate;
use Docuccino\Core\Support\JsonValue;
use Docuccino\Core\Support\RouteOperationId;
use stdClass;

/**
 * Adds OpenAPI written by hand to a document, for routes the code does not have. What the document already has stays
 * as it is, whatever a file says of it, so a file never changes what the code publishes. A file that is not valid
 * OpenAPI adds nothing; a part with a reference to nothing is left out alone, with what needs it.
 *
 * @phpstan-type Ref array{'operation'|'place'|'scheme', string}
 * @phpstan-type Part array{at: non-empty-list<string>, value: mixed, refs: list<Ref>, ids: list<string>, names: list<string>, file: string, line: ?int, label: string}
 *
 * @internal
 */
final class Additions
{
    /** What a file that states no version is read as. */
    private const string NEWEST = '3.2.0';

    /** Members of a file that have a place in the document, or that every file may have. */
    private const array READ = ['openapi', 'info', 'servers', 'security', 'tags', 'paths', 'webhooks', 'components'];

    /** Members of a path item that are read beside its operations. */
    private const array READ_OF_PATH = [...PathItem::METHODS, 'additionalOperations', 'summary', 'description', 'servers', 'parameters'];

    /** How many faults of one file are spelled out. */
    private const int SHOWN = 3;

    /** @var array<int, Part> what the files add, in the order of their paths */
    private array $parts = [];

    /** @var array<string, int> the part that has each place, so that two of a place contest it */
    private array $placed = [];

    /** @var array<string, array{entry: array<string, mixed>, file: string}> */
    private array $tags = [];

    /** @var array<string, mixed> what the document has already, by the same keys: a component or a tag as it is */
    private array $held = [];

    /** @var array<string, array{name: string, by: ?int}> how each path is written, and by which part, null for the document */
    private array $spelt = [];

    /** @var array<string, ?int> the part that has each operationId, null for the document */
    private array $owners = [];

    /** @var list<array{part: Part, why: string, help: string, winner: ?string}> what lost to another, and to which */
    private array $refused = [];

    /** @var array<string, array<string, true>> what each file states and was not published, by {@see key()} */
    private array $lost = [];

    /** @var list<Diagnostic> */
    private array $diagnostics = [];

    private function __construct(
        private readonly DocumentConfig $document,
        private readonly string $documentId,
        private readonly IdentityGenerator $identity,
    ) {}

    /**
     * @param  array<string, mixed>  $doc  with its components under the names they are published by
     * @param  array<string, string>  $files  the text of each by its path, as {@see AdditionFiles::read()} answers
     * @return array{array<string, mixed>, list<Diagnostic>}
     */
    public static function merge(array $doc, array $files, DocumentConfig $document, string $documentId, IdentityGenerator $identity = new IdentityGenerator): array
    {
        $additions = new self($document, $documentId, $identity);
        $additions->hold($doc);
        // The first by path has what two state.
        ksort($files, SORT_STRING);
        foreach ($files as $file => $text) {
            $additions->read((string) $file, $text);
        }
        $additions->fall($doc);

        return $additions->published($doc);
    }

    /** @param  array<string, mixed>  $doc */
    private function hold(array $doc): void
    {
        foreach (['paths', 'webhooks'] as $section) {
            foreach (self::members($doc[$section] ?? null) as $name => $item) {
                $slot = $this->slot($section, (string) $name);
                $this->spelt["{$section} {$slot}"] = ['name' => (string) $name, 'by' => null];
                foreach (PathOperations::written(self::members($item)) as [, $pointer, $operation]) {
                    $this->held[self::label($section, $slot, $pointer)] = true;
                    if (is_string($operation['operationId'] ?? null)) {
                        $this->owners[$operation['operationId']] = null;
                    }
                }
            }
        }

        foreach (self::members($doc['components'] ?? null) as $bucket => $entries) {
            foreach (self::members($entries) as $name => $entry) {
                $this->held["components.{$bucket}.{$name}"] = self::plain($entry, isLink: $bucket === 'links');
            }
        }

        foreach ($this->document->tagDefinitions() as $tag) {
            $this->held["tags {$tag['name']}"] = $tag;
        }
    }

    private function read(string $file, string $text): void
    {
        $valid = $this->valid($file, $text);
        if ($valid === null) {
            return;
        }

        [$source, $syntax] = $valid;
        $upgrades = [];
        $source = OpenApi30Upgrade::upgrade($source, $upgrades);
        foreach ($upgrades as $upgrade) {
            $this->diagnostics[] = new Diagnostic($upgrade->severity, $upgrade->code, "{$file}: {$upgrade->message}", new Source($file), help: $upgrade->help);
        }

        $unread = array_values(array_diff(array_keys($source), self::READ));
        // Where each is written and goes, what it is, its name, and the operationId it gets. Components first: an operation has to
        // know which of its file's the document took.
        $parts = [];
        foreach (self::members($source['components'] ?? null) as $bucket => $entries) {
            if (str_starts_with($bucket, 'x-')) {
                $unread[] = "components.{$bucket}";

                continue;
            }
            foreach (self::members($entries) as $name => $entry) {
                $parts[] = [['components', $bucket, (string) $name], $entry, "components.{$bucket}.{$name}", null];
            }
        }

        foreach (['paths', 'webhooks'] as $section) {
            foreach (self::members($source[$section] ?? null) as $name => $item) {
                // PHP makes a number of a key that looks like one.
                $name = (string) $name;
                if ($section === 'paths' && str_starts_with($name, 'x-')) {
                    $unread[] = "{$section}.{$name}";

                    continue;
                }

                // An operation that says nothing is one all the same.
                $item = array_map(self::filled(...), self::members($item));
                $item['additionalOperations'] = array_map(self::filled(...), self::members($item['additionalOperations'] ?? null));
                foreach (array_diff(array_keys($item), self::READ_OF_PATH) as $member) {
                    $unread[] = "{$member} at {$name}";
                }

                foreach (PathOperations::written($item) as [, $pointer, $operation]) {
                    $keys = array_map(Pointer::unescape(...), explode('/', substr($pointer, 1)));
                    $minted = $section === 'webhooks' ? $name : RouteOperationId::mint(strtolower($keys[1] ?? $keys[0]), $name);
                    $parts[] = [[$section, $name, ...$keys], self::inherited(self::members($operation), $item, $source), self::label($section, $name, $pointer), $minted];
                }
            }
        }

        // One pass over the text for every place asked about.
        $positions = (new SourceMap($text))->positions($syntax, array_map(Pointer::of(...), array_column($parts, 0)));
        $stamped = false;
        foreach ($parts as [$at, $value, $label, $minted]) {
            $found = ['refs' => [], 'ids' => [], 'stamped' => $stamped];
            $value = self::plain($value, $found, isLink: $at[0] === 'components' && $at[1] === 'links');
            ['ids' => $ids, 'stamped' => $stamped] = $found;
            if ($minted !== null) {
                // Its own first, then those of the operations in it.
                $own = self::members($value)['operationId'] ?? null;
                if (is_string($own)) {
                    unset($ids[array_search($own, $ids, true)]);
                }
                $ids = [Hydrate::stringOr($own, '') ?: $minted, ...$ids];
            }
            $names = [self::key(['place', '#'.Pointer::of($at)]), ...array_map(static fn (string $id): string => self::key(['operation', $id]), $ids)];
            if ($at[1] === 'securitySchemes') {
                $names[] = self::key(['scheme', $at[2] ?? '']);
            }
            $this->add(['at' => $at, 'value' => $value, 'refs' => $found['refs'], 'ids' => $ids, 'names' => $names, 'file' => $file, 'line' => $positions[Pointer::of($at)]->line ?? null, 'label' => $label]);
        }

        foreach (Hydrate::listOfMaps($source['tags'] ?? null) ?? [] as $tag) {
            $name = Hydrate::stringOr($tag['name'] ?? null, '');
            $stamped = $stamped || isset($tag['x-docuccino']);
            unset($tag['x-docuccino']);
            $before = $this->held["tags {$name}"] ?? $this->tags[$name]['entry'] ?? null;
            if ($before === null) {
                $this->tags[$name] = ['entry' => $tag, 'file' => $file];
            } elseif (! JsonValue::same($before, $tag)) {
                $this->contested(['at' => ['tags', $name], 'value' => $tag, 'refs' => [], 'ids' => [], 'names' => [], 'file' => $file, 'line' => null, 'label' => "The tag \"{$name}\""], $this->tags[$name] ?? null);
            }
        }

        if ($stamped) {
            $unread[] = 'x-docuccino';
        }
        if ($unread !== []) {
            $this->notRead($file, array_values(array_unique($unread)));
        }
    }

    /**
     * The file as OpenAPI, or null where it is not valid and was reported.
     *
     * @return array{array<string, mixed>, Syntax}|null
     */
    private function valid(string $file, string $text): ?array
    {
        try {
            [$graph, $syntax] = (new DocumentDecoder)->decode($text, null);
            // JSON keeps the last of two members of one name, so what the first says would go without a word.
            $twice = $syntax === Syntax::Json ? (new SourceMap($text))->jsonDuplicate() : null;
            if ($twice !== null) {
                $this->invalid($file, "line {$twice->line}, column {$twice->column}: its object has a member of this name already", $twice->line);

                return null;
            }
            $graph->openapi ??= self::NEWEST;
            // What a file says of itself is not read, so whether it says it all is its author's affair.
            $graph->info = (object) ['title' => '', 'version' => ''];
            $graph->paths ??= new stdClass;
            $source = self::members(JsonValue::normalize($graph));
            (new NodeManifest)->admit($source, strlen($text));
        } catch (UnreadableDocumentException $failure) {
            $this->invalid($file, $failure->getMessage(), $failure->parsedLine);

            return null;
        }

        // A reference may name a component of the code, and an operationId may clash with the code's: both are
        // judged over the whole document.
        $faults = array_values(array_filter(
            (new ReadDocument($graph, $source, Inspector::inspect($graph, $syntax), $text))->validate(PHP_INT_MAX)->findingsFrom(FindingSource::OpenApi),
            static fn (DocumentFinding $finding): bool => $finding->schemaPointer !== null || ! in_array($finding->keyword, ['$ref', 'operationId'], true),
        ));
        if ($faults === []) {
            return [$source, $syntax];
        }

        $shown = array_map(
            static fn (DocumentFinding $fault): string => ($fault->position === null ? '' : "line {$fault->position->line}, ").$fault->finding(),
            array_slice($faults, 0, self::SHOWN),
        );
        $more = count($faults) - count($shown);
        $this->invalid($file, implode('; ', $shown).($more > 0 ? "; and {$more} more" : ''), $faults[0]->position?->line);

        return null;
    }

    /**
     * Adds a part, unless the document or one before it has its place, its path in another spelling or its operationId.
     * One that falls later keeps what it took, so that who has what never depends on it.
     *
     * @param  Part  $part
     */
    private function add(array $part): void
    {
        [$section, $name] = $part['at'];
        $slot = $this->slot($section, $name);
        $place = self::isOperation($part) ? self::label($section, $slot, Pointer::of($part['at'])) : $part['label'];
        $before = $this->parts[$this->placed[$place] ?? -1] ?? null;
        $taken = array_values(array_filter($part['ids'], fn (string $id): bool => array_key_exists($id, $this->owners)));
        $twice = array_diff_key($part['ids'], array_unique($part['ids']));
        $spelt = $this->spelt["{$section} {$slot}"] ?? null;

        if ($before !== null || array_key_exists($place, $this->held)) {
            // Two may share a component by each stating it alike.
            if (! self::isOperation($part) && JsonValue::same($before === null ? $this->held[$place] : $before['value'], $part['value'])) {
                if ($before !== null) {
                    $this->parts[] = $part;
                }

                return;
            }
            $this->contested($part, $before);
        } elseif ($spelt !== null && $spelt['name'] !== $name) {
            $by = $this->parts[$spelt['by'] ?? -1] ?? null;
            $this->refuse($part, sprintf('%s writes this path as %s, and OpenAPI takes the two for one path', $by['file'] ?? 'the document', $spelt['name']), "Write the path as {$spelt['name']}, with its parameters named as there.", $by);
        } elseif ($taken !== [] || $twice !== []) {
            $id = $taken[0] ?? reset($twice);
            $by = $taken === [] ? $part : $this->parts[$this->owners[$id] ?? -1] ?? null;
            $this->refuse($part, sprintf('another operation in %s has its operationId "%s", and a client names a function after each', $by['file'] ?? 'the document', $id), 'Give it an `operationId` of its own.', $taken === [] ? null : $by);
        } else {
            $this->parts[] = $part;
            $index = count($this->parts) - 1;
            $this->placed[$place] = $index;
            $this->spelt["{$section} {$slot}"] = ['name' => $name, 'by' => $index];
            $this->owners += array_fill_keys($part['ids'], $index);

            return;
        }

        $this->lose($part);
    }

    /** @param  Part  $part */
    private function lose(array $part): void
    {
        foreach ($part['names'] as $name) {
            $this->lost[$part['file']][$name] = true;
        }
    }

    /**
     * Takes out each part that refers to what nobody has, or to what its file lost, and with it each that needs it.
     *
     * @param  array<string, mixed>  $doc
     */
    private function fall(array $doc): void
    {
        $named = [];
        foreach ($this->parts as $index => $part) {
            foreach ($part['names'] as $name) {
                $named[$name][] = $index;
            }
        }

        $givers = $given = $needs = $broken = [];
        foreach ($this->parts as $index => $part) {
            foreach ($part['refs'] as $ref) {
                $key = self::key($ref);
                if (! array_key_exists($key, $givers)) {
                    $givers[$key] = $this->givers($doc, $ref, $named);
                    foreach ($givers[$key] ?? [] as $giver => $_) {
                        $given[$giver][] = $key;
                    }
                }
                $needs[$key][$part['file']][] = [$index, $ref];
                if ($givers[$key] === [] || $this->isLost($part['file'], $ref)) {
                    $broken[] = [$index, $ref];
                }
            }
        }

        for ($next = 0; isset($broken[$next]); $next++) {
            [$index, $ref] = $broken[$next];
            if (! isset($this->parts[$index])) {
                continue;
            }
            $part = $this->parts[$index];
            $this->unresolved($part, $ref);
            unset($this->parts[$index]);
            $this->lose($part);
            foreach ($given[$index] ?? [] as $key) {
                unset($givers[$key][$index]);
                // Another's of that name is not the one its own file means.
                array_push($broken, ...$needs[$key][$part['file']] ?? [], ...($givers[$key] === [] ? array_merge(...array_values($needs[$key])) : []));
            }
        }
    }

    /**
     * The parts that have what a reference names, or null where it needs none of them.
     *
     * @param  array<string, mixed>  $doc
     * @param  Ref  $ref
     * @param  array<string, list<int>>  $named
     * @return array<int, true>|null
     */
    private function givers(array $doc, array $ref, array $named): ?array
    {
        [$kind, $name] = $ref;
        $found = [];
        foreach (self::named($ref) as $depth => $key) {
            foreach ($named[$key] ?? [] as $index) {
                if ($depth === 0 || Pointer::read([$this->parts[$index]['value']], ['0', ...array_slice(self::keys($name), $depth)]) !== null) {
                    $found[$index] = true;
                }
            }
        }

        $held = match ($kind) {
            'operation' => array_key_exists($name, $this->owners) && $this->owners[$name] === null,
            // One nobody defines is reported of every operation, by hand or not.
            'scheme' => $found === [],
            'place' => str_starts_with($name, '#/') && Pointer::read($doc, self::keys($name)) !== null,
        };

        return $held ? null : $found;
    }

    /**
     * Whether $file states what $ref names, and that was not published.
     *
     * @param  Ref  $ref
     */
    private function isLost(string $file, array $ref): bool
    {
        return array_intersect_key($this->lost[$file] ?? [], array_flip(self::named($ref))) !== [];
    }

    /**
     * The names a reference may find, by how much of it each is: all of it, or a part and then a place in that part.
     *
     * @param  Ref  $ref
     * @return array<int, string>
     */
    private static function named(array $ref): array
    {
        $names = [self::key($ref)];
        foreach ($ref[0] === 'place' ? [3, 4] : [] as $depth) {
            $names[$depth] = self::key(['place', '#'.Pointer::of(array_slice(self::keys($ref[1]), 0, $depth))]);
        }

        return $names;
    }

    /** @param  Ref  $ref */
    private static function key(array $ref): string
    {
        return implode(' ', $ref);
    }

    /** @return list<string> */
    private static function keys(string $pointer): array
    {
        return array_map(static fn (string $token): string => Pointer::unescape(rawurldecode($token)), explode('/', substr($pointer, 2)));
    }

    /** @param  Part  $part */
    private static function isOperation(array $part): bool
    {
        return in_array($part['at'][0], ['paths', 'webhooks'], true);
    }

    /**
     * @param  array<string, mixed>  $doc
     * @return array{array<string, mixed>, list<Diagnostic>}
     */
    private function published(array $doc): array
    {
        $published = [];
        foreach ($this->parts as $part) {
            // A component two files state alike is the first one's.
            if (isset($published[$part['label']])) {
                continue;
            }
            $published[$part['label']] = true;
            if (self::isOperation($part)) {
                $part['value'] = $this->operation($part);
            } elseif ($part['at'][1] === 'schemas' && ! is_bool($part['value'])) {
                $value = self::members($part['value']);
                $part['value'] = ['x-docuccino' => [
                    // By its name alone, so a schema that changes is one that changed and not another.
                    'id' => $this->identity->namedSchemaId('additions', [$part['label']]),
                    'provenance' => [self::record($part, $value)],
                ]] + $value;
            }
            self::place($doc, $part['at'], $part['value']);
        }

        foreach ($this->refused as ['part' => $part, 'why' => $why, 'help' => $help, 'winner' => $winner]) {
            $this->diagnostics[] = new Diagnostic(
                severity: Severity::Error,
                code: 'additions.already-documented',
                message: sprintf('%s in %s was not published: %s%s.', $part['label'], $part['file'], $why, $winner === null || isset($published[$winner]) ? '' : '; that part is left out as well, see its own report'),
                source: new Source($part['file'], $part['line']),
                routeSignature: self::isOperation($part) ? $part['label'] : null,
                help: $help,
            );
        }

        if ($this->tags !== []) {
            ksort($this->tags, SORT_STRING);
            ['tags' => $doc['tags'], 'issues' => $issues] = $this->document->withTags(array_column($this->tags, 'entry'));
            foreach ($issues as $issue) {
                $this->notRead($this->tags[$issue['tag']]['file'] ?? '', [sprintf('the parent "%s" of the tag "%s"', $issue['parent'], $issue['tag'])]);
            }
        }

        return [self::members($doc), $this->diagnostics];
    }

    /**
     * @param  Part  $part
     * @return array<string, mixed>
     */
    private function operation(array $part): array
    {
        $value = self::members($part['value']);
        $name = $part['at'][1];
        $method = $part['at'][count($part['at']) - 1];
        $webhook = $part['at'][0] === 'webhooks';
        $value['x-docuccino'] = ['provenance' => [self::record($part, $value)]];

        $value['operationId'] = $part['ids'][0] ?? null;

        return (new OperationIdentities($this->identity))->stamp(Operation::fromArray($value), $webhook
            ? $this->identity->webhookId($this->documentId, $method, $name)
            : $this->identity->operationId($this->documentId, $method, $name, self::host(Hydrate::listOfMaps($value['servers'] ?? null) ?? [])))->toArray();
    }

    /**
     * @param  Part  $part
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    private static function record(array $part, array $value): array
    {
        return (new ProvenanceRecord(ProvenanceRecord::BY_HAND, Layer::Integration->label(), array_keys($value), new Source($part['file'], $part['line'])))->toArray();
    }

    /**
     * An operation with what its path and its file say for every operation. The document says other things for its
     * own, so they are written on this one. A file that requires nothing says nothing: only an operation itself can
     * say that anybody may call it.
     *
     * @param  array<string, mixed>  $operation
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    private static function inherited(array $operation, array $item, array $source): array
    {
        $parameters = [];
        foreach ([...Hydrate::listOfMaps($item['parameters'] ?? null) ?? [], ...Hydrate::listOfMaps($operation['parameters'] ?? null) ?? []] as $parameter) {
            $named = Refs::follow($source, $parameter, [])[0];
            $key = isset($named['name'])
                ? Hydrate::stringOr($named['in'] ?? null, '').' '.Hydrate::stringOr($named['name'], '')
                : '$ref '.Hydrate::stringOr($parameter['$ref'] ?? null, '');
            $parameters[$key] = $parameter;
        }

        $operation += array_intersect_key($item, ['summary' => 1, 'description' => 1]);
        foreach ([$item['servers'] ?? [], $source['servers'] ?? []] as $servers) {
            if (($operation['servers'] ?? []) === []) {
                $operation['servers'] = $servers;
            }
        }
        if ($operation['servers'] === []) {
            unset($operation['servers']);
        }
        if (($source['security'] ?? []) !== []) {
            $operation += ['security' => $source['security']];
        }

        return [...$operation, ...($parameters === [] ? [] : ['parameters' => array_values($parameters)])];
    }

    /**
     * The host an operation is bound to: the one its servers name, as a route from code bound to a host is published.
     *
     * @param  list<array<string, mixed>>  $servers
     */
    private static function host(array $servers): ?string
    {
        $hosts = [];
        foreach ($servers as $server) {
            if (preg_match('~^[^/?#]*://([^/?#:]+)~', Hydrate::stringOr($server['url'] ?? null, ''), $matches) !== 1) {
                return null;
            }
            $hosts[$matches[1]] = $matches[1];
        }

        return count($hosts) === 1 ? reset($hosts) : null;
    }

    /** Paths that differ by the names of their parameters are one path. */
    private function slot(string $section, string $name): string
    {
        return $section === 'paths' ? $this->identity->normalizePathTemplate($name) : $name;
    }

    /** What an operation is called. Two that differ by the case of a method are one. */
    private static function label(string $section, string $name, string $pointer): string
    {
        return strtoupper(substr((string) strrchr($pointer, '/'), 1)).($section === 'paths' ? ' ' : ' webhooks.').$name;
    }

    /**
     * A node without any `x-docuccino` under it, with every reference it makes and every operationId it takes. Members
     * are read as {@see DocumentMembers} says, so data an author wrote is left whole.
     *
     * @param  array{refs: list<Ref>, ids: list<string>, stamped: bool}  $found
     * @param  bool  $isLink  a link names an operation where another node is one
     */
    private static function plain(mixed $node, array &$found = ['refs' => [], 'ids' => [], 'stamped' => false], ?string $inNameMap = null, bool $isLink = false): mixed
    {
        if (! is_array($node) && ! $node instanceof stdClass) {
            return $node;
        }

        $out = [];
        foreach ((array) $node as $key => $value) {
            $member = $inNameMap === null ? (string) $key : '';
            if ($member === 'x-docuccino') {
                $found['stamped'] = true;

                continue;
            }

            if ($member === '$ref') {
                $found['refs'][] = ['place', is_string($value) ? $value : (string) json_encode($value)];
            } elseif ($member === 'operationId' && is_string($value)) {
                $isLink ? $found['refs'][] = ['operation', $value] : $found['ids'][] = $value;
            } elseif ($isLink && $member === 'operationRef' && is_string($value) && ! str_contains($value, '://')) {
                $found['refs'][] = ['place', $value];
            } elseif ($member === 'security') {
                foreach (Hydrate::listOfMaps($value) ?? [] as $requirement) {
                    foreach (array_keys($requirement) as $scheme) {
                        $found['refs'][] = ['scheme', (string) $scheme];
                    }
                }
            } elseif ($member === 'discriminator') {
                foreach (array_filter(self::members(self::members($value)['mapping'] ?? null), is_string(...)) as $target) {
                    // A bare name here is the name of a schema.
                    $found['refs'][] = ['place', str_contains($target, '/') ? $target : '#/components/schemas/'.$target];
                }
            }

            // A Link Object holds values to send, and no node.
            $out[$key] = $isLink || DocumentMembers::holdsData((string) $key, $value, $inNameMap)
                ? $value
                : self::plain($value, $found, DocumentMembers::nameMap((string) $key, $inNameMap), $inNameMap === 'links');
        }

        return $node instanceof stdClass ? (object) $out : $out;
    }

    /**
     * In place, since a document copied for each of its paths costs their square.
     *
     * @param  array<array-key, mixed>  $node
     * @param  non-empty-list<string>  $at
     */
    private static function place(array &$node, array $at, mixed $value): void
    {
        $key = array_shift($at);
        if ($at === []) {
            $node[$key] = $value;

            return;
        }

        if (! is_array($node[$key] ?? null)) {
            $node[$key] = self::members($node[$key] ?? null);
        }
        self::place($node[$key], $at, $value);
    }

    private static function filled(mixed $value): mixed
    {
        return $value instanceof stdClass ? (array) $value : $value;
    }

    /** @return array<string, mixed> */
    private static function members(mixed $value): array
    {
        return Hydrate::mapOrNull($value) ?? [];
    }

    private function invalid(string $file, string $why, ?int $line): void
    {
        $this->diagnostics[] = new Diagnostic(
            severity: Severity::Error,
            code: 'additions.invalid',
            message: sprintf('%s is not valid OpenAPI, so nothing in it was published: %s', $file, $why),
            source: new Source($file, $line),
            help: 'Correct the file. It is read as the OpenAPI version its `openapi` states (3.0, 3.1 or 3.2), and as 3.2 where it states none.',
        );
    }

    /**
     * @param  Part  $part
     * @param  Ref  $ref
     */
    private function unresolved(array $part, array $ref): void
    {
        [$kind, $name] = $ref;
        $lost = $this->isLost($part['file'], $ref);
        $this->diagnostics[] = new Diagnostic(
            severity: Severity::Error,
            code: 'additions.unresolved-reference',
            message: sprintf('%s in %s refers to %s, %s, so it was not published.', $part['label'], $part['file'], match ($kind) {
                'operation' => sprintf('the operationId "%s"', $name),
                'scheme' => sprintf('the security scheme "%s"', $name),
                'place' => $name,
            }, $lost ? 'which its file states but which was not published' : 'which nothing in the document defines'),
            source: new Source($part['file'], $part['line']),
            routeSignature: self::isOperation($part) ? $part['label'] : null,
            help: match (true) {
                $lost => 'The report of that one says why. Where another has its name, give it one of its own, or take it out to refer to the other.',
                $kind === 'scheme' => 'Define the scheme under `components.securitySchemes` of a file, or in your settings.',
                $kind === 'operation' => 'Link to an operation by the `operationId` the document gives it.',
                default => "Refer to a component as #/components/…: one of any file listed under this document's `additions`, or one your code publishes, by the name the document gives it.\nA reference to another file is not followed.",
            },
        );
    }

    /**
     * @param  Part  $part
     * @param  array{file: string}|Part|null  $before
     */
    private function contested(array $part, ?array $before): void
    {
        $before === null
            ? $this->refuse($part, 'the document already has it, from your code or its settings, and that stays', 'Take it out of the file, or give it another name. To change what your code publishes, use an overlay.')
            : $this->refuse($part, "{$before['file']} states it too, and comes first", 'State it once, or give one of them another name.', $before);
    }

    /**
     * @param  Part  $part
     * @param  array{label?: string}|null  $winner
     */
    private function refuse(array $part, string $why, string $help, ?array $winner = null): void
    {
        $this->refused[] = ['part' => $part, 'why' => $why, 'help' => $help, 'winner' => $winner['label'] ?? null];
    }

    /** @param  list<string>  $members */
    private function notRead(string $file, array $members): void
    {
        $this->diagnostics[] = new Diagnostic(
            severity: Severity::Warning,
            code: 'additions.not-read',
            message: sprintf('%s: left out of the document: %s.', $file, implode(', ', $members)),
            source: new Source($file),
            help: 'Take it out of the file. A file adds operations, webhooks, components and tags. Docuccino writes x-docuccino itself, and the parent of a tag is a tag of the document.',
        );
    }
}
