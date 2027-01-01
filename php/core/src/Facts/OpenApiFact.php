<?php

declare(strict_types=1);

namespace Docuccino\Core\Facts;

use Docuccino\Core\Contract\Pointer;
use Docuccino\Core\Document\Parameter;
use Docuccino\Core\Draft\OperationDraft;
use Docuccino\Core\Draft\ParameterDraft;
use Docuccino\Core\Draft\ResponseDraft;
use Docuccino\Core\Draft\SchemaDraft;
use Docuccino\Core\Extensions\Schema\ComponentNames;
use Docuccino\Core\Patch\Contribution;
use Docuccino\Core\Patch\Remove;
use Docuccino\Core\Support\Arr;
use stdClass;

/**
 * A literal piece of OpenAPI and where in the operation it goes: the `openapi` fact of docs/design/multi-language.md §4,
 * which lists the places. A null takes away what is there, wherever a null could not itself be published.
 *
 * @internal
 */
final readonly class OpenApiFact implements TypedFact
{
    public const string KIND = 'openapi';

    private const string SECURITY = '/security';

    /**
     * Every place a value can go to, by the part of the operation it is in, and what it has to be there. `*` is any name,
     * and a `?` has a null take away what is there. Any other value is taken as it is, and the finished document checked.
     */
    private const array PLACES = [
        'operation' => [
            '/operationId' => '?text', '/summary' => '?text', '/description' => '?text', '/deprecated' => '?flag',
            '/tags' => '?names', '/security' => '?objects', '/*' => 'any',
        ],
        'parameter' => [
            '' => '?nothing', '/description' => '?text', '/required' => '?flag', '/deprecated' => '?flag',
            '/examples/*' => 'array', '/x-docuccino/facts/*' => 'any', '/*' => 'any',
        ],
        'response' => [
            '' => '?nothing', '/$ref' => '?text', '/description' => '?text', '/headers' => '?object',
            '/x-docuccino/facts/component' => 'name', '/x-docuccino/facts/statusUnplaced' => 'flag',
            '/x-docuccino/facts/schemaDescriptions/*' => 'text', '/*' => 'any',
        ],
        'media type' => ['' => '?nothing'],
        'schema' => [
            '' => '?nothing', '/description' => '?text', '/required' => '?names', '/required/*' => 'flag',
            '/x-docuccino/mock' => '?object', '/x-docuccino/facts/*' => 'any', '/*' => 'any',
        ],
        'body' => ['/example' => 'any', '/examples/*' => 'array'],
    ];

    /**
     * @param  string  $target  a JSON Pointer into the operation, with a parameter named `in:name` in place of a number
     * @param  bool  $isWhole  whether a schema is the whole shape, not something to add to a lower layer's
     * @param  bool  $isNote  whether the value goes beneath whatever description wins, contesting none
     * @param  bool  $inDescription  whether the description of the same producer says that note already
     */
    public function __construct(
        public string $target,
        public mixed $value,
        public Contribution $by,
        public bool $isWhole = false,
        public bool $isNote = false,
        public bool $inDescription = false,
    ) {}

    /** What a fact with this target is about, in the words of `affects`. */
    public static function affects(string $target): string
    {
        [$member, $key] = [...self::segments($target), '', ''];

        return match (true) {
            $member === 'parameters' && self::location($key) !== null => (string) self::location($key),
            $member === 'requestBody' => 'body',
            $member === 'responses' && self::statusOf($key) !== null => 'response:'.$key,
            $member === 'responses' => 'response',
            $member === 'security' => 'security',
            default => 'operation',
        };
    }

    /** The status it is about, or null where it is about something else. */
    public function status(): ?string
    {
        $segments = self::segments($this->target);

        return $segments[0] === 'responses' && isset($segments[1]) ? $segments[1] : null;
    }

    /** @return list<string> the security schemes it asks for */
    public function schemes(): array
    {
        return $this->target === self::SECURITY ? (new SecurityFact(self::requirements($this->value), $this->by))->schemes() : [];
    }

    /** @return list<string> the key of each shared response it refers to */
    public function sharedResponses(): array
    {
        return ComponentNames::referenced((array) self::nested(self::segments($this->target), $this->value), 'responses');
    }

    /** @return list<array<string, mixed>> */
    private static function requirements(mixed $value): array
    {
        return array_map(static fn (mixed $requirement): array => Arr::stringKeyed((array) $requirement), is_array($value) ? array_values($value) : []);
    }

    /** Whether it is written at a place or inside it. */
    public function isIn(string $place): bool
    {
        return $this->target === $place || str_starts_with($this->target, $place.'/');
    }

    /** Whether there is such a place, and the value is one that can go there. */
    public function canApply(): bool
    {
        [$in, $place] = $this->place();
        $must = match (true) {
            $this->isNote && $place === '/description' && $in !== 'response' => 'text',
            $this->isNote && $in === 'operation' => null,
            $this->isWhole && $in === 'schema' && $place === '' => '?object',
            default => self::PLACES[$in][$place] ?? null,
        };

        return $must !== null && ($this->value === null && $must[0] === '?' || match (ltrim($must, '?')) {
            'any' => true,
            'text' => is_string($this->value),
            'flag' => is_bool($this->value),
            'array' => is_array($this->value),
            'object' => self::isObject($this->value),
            'nothing' => self::isObject($this->value) && (array) $this->value === [],
            'name' => is_array($this->value) && is_string($this->value['component'] ?? null),
            'names' => is_array($this->value) && array_is_list($this->value) && array_filter($this->value, is_string(...)) === $this->value,
            default => is_array($this->value) && array_is_list($this->value) && array_filter($this->value, self::isObject(...)) === $this->value,
        });
    }

    public function applyTo(OperationDraft $operation): void
    {
        if (! $this->canApply()) {
            return;
        }
        [$in, $place, $name, $properties] = $this->place();
        [$member, $key, , $mediaType] = [...self::segments($this->target), '', '', '', ''];
        [$location, $called] = [...explode(':', $key, 2), ''];
        $isTaken = $place === '' && $this->value === null;

        match (true) {
            $in === 'body' => $operation->declareRequestBodyExamples(self::segments($this->target)[2], $place === '/example' ? [] : [$name => $this->members()], $place === '/example' ? $this->value : null),
            $in === 'operation' => $this->write($operation, $place, $name),
            $in === 'parameter' => $isTaken ? $operation->removeParameter($location, $called) : $this->write($operation->parameter($location, $called), $place, $name),
            $in === 'response' => $isTaken ? $operation->removeResponse($key) : $this->write($operation->response($key), $place, $name),
            $in === 'media type' => $isTaken ? $operation->response($key)->retireContent($mediaType, $this->by) : $operation->response($key)->content($mediaType),
            default => $this->toSchema($member === 'parameters' ? $operation->parameter($location, $called)->schema() : $operation->response($key)->content($mediaType), $properties, $place, $name),
        };
    }

    public function schemas(): array
    {
        return $this->value === null ? [] : ['' => Arr::stringKeyed(self::nested(self::segments($this->target), $this->value))];
    }

    public function withSchemas(array $schemas): static
    {
        $value = isset($schemas['']) ? Arr::valueAt($schemas[''], self::segments($this->target)) : $this->value;

        return new self($this->target, $value, $this->by, $this->isWhole && $value !== null, $this->isNote, $this->inDescription);
    }

    public function toArray(): array
    {
        return [
            ...FactReader::envelope(self::KIND, self::affects($this->target), $this->by),
            'target' => $this->target,
            'value' => self::spelled($this->target, $this->value, sent: true),
            ...($this->isWhole ? ['isWhole' => true] : []),
            ...($this->isNote ? ['isNote' => true] : []),
            ...($this->inDescription ? ['inDescription' => true] : []),
        ];
    }

    /**
     * A fact as data with the components it refers to renamed, whatever kind of fact it is.
     *
     * @param  array<string, mixed>  $fact
     * @param  array<string, string>  $schemas  as {@see ComponentNames::rename()} takes them
     * @param  array<string, string>  $responses
     * @param  array<string, string>  $securitySchemes
     * @return array<string, mixed>
     */
    public static function renamedIn(array $fact, array $schemas, array $responses, array $securitySchemes): array
    {
        if ($schemas + $responses + $securitySchemes === [] || ($fact['fact'] ?? null) !== self::KIND || ! is_string($fact['target'] ?? null)) {
            return $fact;
        }
        if ($fact['target'] === self::SECURITY && is_array($fact['value'] ?? null)) {
            return [...$fact, 'value' => SecurityFact::asObjects(SecurityFact::renamed(self::requirements($fact['value']), $securitySchemes))];
        }
        $segments = self::segments($fact['target']);
        $renamed = ComponentNames::rename(self::nested($segments, $fact['value'] ?? null), $schemas);

        return [...$fact, 'value' => Arr::valueAt(ComponentNames::rename($renamed, $responses, 'responses'), $segments)];
    }

    /** The value with each object in it spelled as a bundle sends it, or as a draft holds it ({@see LiteralObjects}). */
    public static function spelled(string $target, mixed $value, bool $sent): mixed
    {
        if ($target === self::SECURITY && is_array($value)) {
            $areObjects = array_filter($value, self::isObject(...)) === $value;

            return match (true) {
                ! $areObjects => $value,
                $sent => SecurityFact::asObjects(self::requirements($value)),
                default => self::requirements($value),
            };
        }

        $segments = self::segments($target);
        [$in, $within] = match ($segments[0]) {
            'parameters' => [LiteralObjects::HOLDER, array_slice($segments, 2)],
            'responses' => [LiteralObjects::RESPONSE, array_slice($segments, 2)],
            'requestBody' => [LiteralObjects::RESPONSE, array_slice($segments, 1)],
            default => [null, []],
        };
        if ($in === null || ! self::isObject($value) && ! is_array($value)) {
            return $value;
        }

        $spell = $sent ? LiteralObjects::sent(...) : LiteralObjects::held(...);
        if ($within === []) {
            $node = $spell((array) $value, $in);

            return $sent && self::isObject($value) ? (object) $node : $node;
        }

        // It is spelled by where it is, so it goes there first.
        return Pointer::readGraph((object) $spell(self::nested($within, $value), $in), $within);
    }

    /**
     * @param  list<string>  $segments
     * @return ($segments is non-empty-list ? array<array-key, mixed> : mixed)
     */
    private static function nested(array $segments, mixed $value): mixed
    {
        foreach (array_reverse($segments) as $segment) {
            $value = [$segment => $value];
        }

        return $value;
    }

    /**
     * Where the target leads: the part of the operation it is in and its place there, as {@see PLACES} has them, the last
     * name in it, and the properties between a schema and the one that is meant.
     *
     * @return array{string, string, string, list<string>}
     */
    private function place(): array
    {
        $steps = self::segments($this->target);
        [$member, $key] = [...$steps, null];
        [$in, $within] = match (true) {
            $member !== '' && $key === null => ['operation', $steps],
            $member === 'parameters' && self::location((string) $key) !== null => ['parameter', array_slice($steps, 2)],
            $member === 'responses' && self::statusOf((string) $key) !== null => ['response', array_slice($steps, 2)],
            $member === 'requestBody' && $key === 'content' && isset($steps[2]) => ['body', array_slice($steps, 3)],
            default => ['', []],
        };
        if ($in === 'response' && ($within[0] ?? null) === 'content' && isset($within[1])) {
            [$in, $within] = ['media type', array_slice($within, 2)];
        }
        if (in_array($in, ['parameter', 'media type'], true) && ($within[0] ?? null) === 'schema') {
            [$in, $within] = ['schema', array_slice($within, 1)];
        }
        $properties = [];
        while ($in === 'schema' && ($within[0] ?? null) === 'properties' && isset($within[1])) {
            $properties[] = $within[1];
            $within = array_slice($within, 2);
        }

        $place = Pointer::of($within);
        $name = (string) array_pop($within);

        return [$in, isset(self::PLACES[$in][$place]) ? $place : Pointer::of($within).'/*', $name, $properties];
    }

    /** @param  list<string>  $properties */
    private function toSchema(SchemaDraft $schema, array $properties, string $place, string $name): void
    {
        $isTaken = $place === '' && $this->value === null;
        $last = $isTaken ? array_pop($properties) : null;
        foreach ($properties as $property) {
            $schema = $schema->property($property);
        }

        if ($last !== null) {
            $schema->removeProperty($last);
        } elseif ($isTaken) {
            foreach ($schema->guard()->fields() as $field) {
                $schema->set($field, Remove::value(), $this->by);
            }
        } elseif ($place === '' && $this->isWhole) {
            $schema->declareShape($this->members(), $this->by);
        } else {
            $this->write($schema, $place, $name);
        }
    }

    private function write(OperationDraft|ParameterDraft|ResponseDraft|SchemaDraft $draft, string $place, string $name): void
    {
        $value = $this->value;
        $isNote = $this->isNote && $place === '/description' && is_string($value);

        match (true) {
            $place === '' => null,
            $isNote && $draft instanceof OperationDraft => $draft->declareDescriptionNote($value, $this->by),
            $isNote && ! $draft instanceof ResponseDraft => $draft->declareDescriptionNote($value, $this->by, $this->inDescription),
            $place === '/examples/*' && $draft instanceof ParameterDraft => $draft->declareExamples([$name => $this->members()]),
            $place === '/required/*' && $draft instanceof SchemaDraft => $draft->stateMemberRequired($name, $value === true, $this->by),
            $place === '/x-docuccino/mock' && $draft instanceof SchemaDraft => $draft->assignMock($value === null ? null : $this->members()),
            $place === '/x-docuccino/facts/*' && ! $draft instanceof ResponseDraft && ! $draft instanceof OperationDraft => $draft->setDocuccinoFact($name, $value),
            $place === '/x-docuccino/facts/component' && $draft instanceof ResponseDraft => $this->claimName($draft, $this->members()),
            $place === '/x-docuccino/facts/statusUnplaced' && $draft instanceof ResponseDraft => $draft->recordStatusPlacement($value === true),
            $place === '/x-docuccino/facts/schemaDescriptions/*' && $draft instanceof ResponseDraft && is_string($value) => $draft->describeReferencedSchema($name, $value),
            default => $draft->set($name, $value ?? Remove::value(), $this->by),
        };
    }

    /**
     * What the error is called, in the members a `response` fact says it in ({@see ErrorName::toArray()}).
     *
     * @param  array<string, mixed>  $claim
     */
    private function claimName(ResponseDraft $response, array $claim): void
    {
        $description = $claim['componentDescription'] ?? null;
        $response->claimComponentName(
            is_string($claim['component']) ? $claim['component'] : '',
            $this->by,
            isStatusDefault: ($claim['componentChosen'] ?? null) === false,
            namesResponse: ($claim['componentCovers'] ?? null) === 'response',
            description: is_string($description) ? $description : null,
        );
    }

    /** @return array<string, mixed> */
    private function members(): array
    {
        return Arr::stringKeyed((array) $this->value);
    }

    private static function isObject(mixed $value): bool
    {
        return $value instanceof stdClass || (is_array($value) && ($value === [] || ! array_is_list($value)));
    }

    private static function statusOf(string $key): ?string
    {
        return ResponseFactReader::status(ctype_digit($key) ? (int) $key : $key);
    }

    /** @return 'path'|'query'|'header'|'cookie'|null */
    private static function location(string $key): ?string
    {
        $in = explode(':', $key, 2)[0];

        return in_array($in, Parameter::LOCATIONS, true) && str_contains($key, ':') ? $in : null;
    }

    /** @return non-empty-list<string> */
    private static function segments(string $target): array
    {
        $segments = array_map(Pointer::unescape(...), explode('/', $target));

        return array_slice($segments, 1) ?: [''];
    }
}
