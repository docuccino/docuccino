<?php

declare(strict_types=1);

namespace Docuccino\Laravel\Facts;

use Docuccino\Core\Diagnostics\Diagnostic;
use Docuccino\Core\Extensions\Context\DocumentConfig;
use Docuccino\Core\Extensions\Context\RepresentationPolicy;
use Docuccino\Core\Extensions\Schema\ComponentNames;
use Docuccino\Core\Extensions\Schema\ComponentRegistry;
use Docuccino\Core\Facts\Access;
use Docuccino\Core\Facts\DiagnosticReader;
use Docuccino\Core\Facts\FactReader;
use Docuccino\Core\Facts\LiteralObjects;
use Docuccino\Core\Facts\SecurityFact;
use Docuccino\Core\Facts\TypedFact;
use Docuccino\Core\Facts\TypeReferences;
use Docuccino\Core\Facts\ValueReader;
use Docuccino\Core\Links\OperationLinks;
use Docuccino\Core\Pipeline\OperationFragment;
use Docuccino\Core\Provenance\MessagePaths;
use Docuccino\Core\Support\Hydrate;
use Docuccino\Core\Support\JsonValue;
use Docuccino\Core\Workflows\DeclaredSteps;
use Docuccino\Laravel\DocuccinoServiceProvider;
use stdClass;

/**
 * Writes what a build found as a facts bundle, the JSON of docs/design/multi-language.md §4. Out of the cache or a
 * worker the build finds the same, so it writes the same. Only tests call it, to prove a document survives the trip.
 * `packages` is left empty: nothing reads it.
 *
 * @internal
 */
final class FactsWriter
{
    /**
     * @param  list<OperationFragment>  $fragments  of a build that kept its facts
     * @param  ComponentRegistry  $components  once the document is assembled, since only then is it settled which of them it publishes
     * @param  list<Diagnostic>  $reported  every report made before the document was assembled
     * @param  ValueReader  $problems  told of each type and each report the core would refuse, which is left out: one that holds a path of this machine
     */
    public static function write(array $fragments, ComponentRegistry $components, DocumentConfig $document, MessagePaths $paths, array $reported = [], ValueReader $problems = new ValueReader): string
    {
        // The names the document publishes, not the ones that turned on which route came first.
        $renames = [$components->schemaRenames(), $components->responseRenames(), $components->securitySchemeRenames()];
        $schemes = ComponentNames::rekey($components->securitySchemes(), $renames[2]);
        $responses = array_map(
            static fn (array $response): array => LiteralObjects::sent(ComponentNames::rename($response, $renames[0]), LiteralObjects::RESPONSE),
            ComponentNames::rekey($components->responses(), $renames[1]),
        );
        $published = array_map(static fn (int|string $slot): string => TypeReferences::to((string) $slot), array_keys($components->schemas()));
        $operations = $webhooks = [];
        foreach ($fragments as $fragment) {
            $facts = array_map(static fn (array $fact): array => self::fact($fact, $published, $renames), $fragment->facts ?? []);
            if ($fragment->webhook) {
                $webhooks[] = ['name' => $fragment->path, 'method' => strtoupper($fragment->method), 'facts' => $facts];
            } else {
                $operations[] = [...self::operation($fragment, $document, $renames[2]), 'facts' => $facts];
            }
        }
        $diagnostics = self::diagnostics($reported, $paths, $problems);

        return json_encode([
            'facts' => '0.1',
            'adapter' => [
                'name' => 'docuccino/laravel',
                'version' => DocuccinoServiceProvider::VERSION,
                'language' => 'php',
                'framework' => 'laravel',
            ],
            'packages' => new stdClass,
            ...($schemes === [] ? [] : ['securitySchemes' => $schemes]),
            ...($responses === [] ? [] : ['responses' => $responses]),
            'types' => (object) TypeFacts::of($components, $problems, RepresentationPolicy::fromConfig($document->representation)->enumNaming),
            'operations' => $operations,
            ...($webhooks === [] ? [] : ['webhooks' => $webhooks]),
            ...($diagnostics === [] ? [] : ['diagnostics' => $diagnostics]),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * What was reported, each path in it relative to the project. The source of a report is left out where it is
     * outside the project.
     *
     * @param  list<Diagnostic>  $reported
     * @return list<array<string, mixed>>
     */
    public static function diagnostics(array $reported, MessagePaths $paths, ValueReader $problems = new ValueReader): array
    {
        $sent = array_map(static fn (Diagnostic $diagnostic): array => [
            ...$diagnostic->toArray(),
            'message' => $paths->relative($diagnostic->message),
            ...($diagnostic->help === null ? [] : ['help' => $paths->relative($diagnostic->help)]),
        ], $reported);

        return array_map(static fn (Diagnostic $diagnostic): array => $diagnostic->toArray(), DiagnosticReader::read($sent, $problems));
    }

    /**
     * All of an operation but its facts.
     *
     * @param  array<string, string>  $schemes  the name each scheme is published under
     * @return array<string, mixed>
     */
    private static function operation(OperationFragment $fragment, DocumentConfig $document, array $schemes): array
    {
        $method = strtoupper($fragment->method);
        $access = Access::of($fragment->operation->toArray(), $document->documentSecurity());
        $links = $fragment->notes[OperationLinks::CHANNEL]["{$method} {$fragment->path}"] ?? [];
        $steps = [];
        foreach ($fragment->notes[DeclaredSteps::CHANNEL] ?? [] as $workflow => $declared) {
            foreach (DeclaredSteps::decode($declared) as $step) {
                unset($step['route']);
                $step = array_filter($step, static fn (mixed $part): bool => ! in_array($part, [null, '', []], true));
                // Names, though PHP has a list where they are numbers.
                foreach (array_intersect_key($step, ['parameters' => true, 'outputs' => true]) as $member => $named) {
                    $step[$member] = (object) ($member === 'outputs' ? Hydrate::stringMap($named) : $named);
                }
                $steps[] = ['workflow' => (string) $workflow, ...$step];
            }
        }

        return [
            'method' => $method,
            'path' => $fragment->path,
            ...($fragment->host === null ? [] : ['host' => $fragment->host]),
            'handler' => $fragment->handler,
            'security' => SecurityFact::asObjects(SecurityFact::renamed($access['security'], $schemes)),
            'authorization' => $access['authorization'],
            ...($links === [] ? [] : ['links' => JsonValue::decode($links[0])]),
            ...($steps === [] ? [] : ['workflowSteps' => $steps]),
        ];
    }

    /**
     * The fact by the names of the bundle, with anything in place of a type it does not hold. The document publishes
     * nothing that names it, so what stated it was replaced: a body inferred for a status that was declared to have none.
     *
     * @param  array<string, mixed>  $sent
     * @param  list<string>  $published  what refers to each type of the bundle
     * @param  array{array<string, string>, array<string, string>, array<string, string>}  $renames  as {@see FactReader::renamedIn()} takes them
     * @return array<string, mixed>
     */
    private static function fact(array $sent, array $published, array $renames): array
    {
        $fact = FactReader::read($sent, 'fact', new ValueReader);
        if ($fact instanceof TypedFact) {
            $unpublished = array_filter($fact->schemas(), static fn (array $schema): bool => array_diff(ComponentNames::references($schema), $published) !== []);
            if ($unpublished !== []) {
                $sent = $fact->withSchemas(array_map(static fn (): array => [], $unpublished))->toArray();
            }
        }

        return FactReader::renamedIn($sent, ...$renames);
    }
}
