<?php

declare(strict_types=1);

use Docuccino\Core\Draft\OperationDraft;
use Docuccino\Core\Extensions\Contracts\OperationExtension;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

/*
 * What an extension writes to the draft reaches a facts bundle as a literal piece of OpenAPI, which tells the core
 * less than a fact with a meaning does (docs/design/multi-language.md §4). These are the built-in ones that do write,
 * exactly: a new extension states facts, and one that comes to state all it knows leaves the list.
 */

/** @return list<string> */
function extensionsWritingWithoutFacts(): array
{
    return [
        'Docuccino\Core\Extensions\BuiltIn\AttributeExamplesExtension',
        'Docuccino\Laravel\Extensions\IgnoredParametersExtension',
        'Docuccino\Laravel\Integrations\QueryBuilder\QueryBuilderUntypedFilterExtension',
        'Docuccino\Laravel\Integrations\Support\PageSizeDefaultExtension',
    ];
}

/**
 * What an extension may ask of its draft without having written to it. That its input is validated is no part of the
 * operation: an extension leaves word of it for the one that finds the 422.
 */
function draftQuestions(): array
{
    return ['declarevalidatesinput', 'hasmember', 'hasparameter', 'hasresponse', 'parameterkeys', 'responseat', 'responsestatuses', 'producerfor', 'producersfor', 'resolvedfield', 'shapefound', 'validatesinput'];
}

/**
 * What takes part of a draft away along with every fact about it, or settles one as a fact, so it leaves nothing
 * that is written and not stated. StatedFactsTest holds the draft to that.
 */
function draftRetractions(): array
{
    return ['removeresponse', 'supersedestatusrange', 'supersedeunreadstatus'];
}

/**
 * The methods of another class an extension may hand its draft to, since all they do with it is state facts.
 *
 * @return list<string>
 */
function draftHelpers(): array
{
    return [
        'Docuccino\Core\Extensions\Validation\ResponseDraftApplier::apply',
        'Docuccino\Laravel\Extensions\InferredResponsesExtension::document',
        'Docuccino\Laravel\Integrations\Support\PaginatedResponseBody::wrap',
        'Docuccino\Laravel\Support\IgnoredStatuses::sweep',
    ];
}

/** @return list<string> */
function everySource(): array
{
    $sources = [];
    foreach (['core', 'laravel', 'inference-phpstan', 'attributes'] as $package) {
        foreach (phpSourcesIn(dirname(__DIR__, 2).'/php/'.$package.'/src') as $file) {
            $sources[] = (string) file_get_contents($file);
        }
    }

    return $sources;
}

it('lists every built-in extension that writes to the draft without a fact', function (): void {
    $extensions = draftUses(everySource(), OperationExtension::class, OperationDraft::class, [...draftQuestions(), ...draftRetractions()], draftHelpers());
    $writing = array_keys(array_filter($extensions, static fn (array $does): bool => $does['writes']));
    $stating = array_keys(array_filter($extensions, static fn (array $does): bool => $does['states']));

    expect($writing)->toBe(extensionsWritingWithoutFacts())
        // Lower this with each one that goes. It never rises.
        ->and(count($writing))->toBeLessThanOrEqual(4)
        // A scan that stopped seeing either sort would pass the first line for an empty list.
        ->and(count($extensions))->toBeGreaterThan(30)
        ->and($stating)->toContain('Docuccino\Laravel\Extensions\SecurityExtension', 'Docuccino\Laravel\Extensions\PathParametersExtension', 'Docuccino\Laravel\Extensions\AttributeParametersExtension', 'Docuccino\Laravel\Extensions\RequestHeadersExtension', 'Docuccino\Laravel\Integrations\ApiResources\PaginatedResourceParametersExtension', 'Docuccino\Core\Extensions\BuiltIn\AttributeOverridesExtension', 'Docuccino\Laravel\Extensions\SignedRouteParametersExtension', 'Docuccino\Laravel\Integrations\JsonApiPaginate\JsonApiPaginateParametersExtension', 'Docuccino\Laravel\Integrations\QueryBuilder\QueryBuilderParametersExtension', 'Docuccino\Laravel\Extensions\AttributeRequestBodyExtension', 'Docuccino\Laravel\Integrations\FormRequest\CopiedInputParameters', 'Docuccino\Laravel\Integrations\FormRequest\ValidationRequestExtension', 'Docuccino\Laravel\Integrations\LaravelActions\ActionValidationExtension', 'Docuccino\Laravel\Integrations\SpatieData\DataRequestExtension');
});

it('hands a draft only to a helper that states facts', function (string $helper): void {
    [$class, $method] = explode('::', $helper);
    $source = (string) file_get_contents((string) (new ReflectionMethod($class, $method))->getFileName());
    $statements = (new NodeTraverser(new NameResolver))->traverse((new ParserFactory)->createForHostVersion()->parse($source) ?? []);
    $declared = (new NodeFinder)->findFirstInstanceOf($statements, Class_::class);

    expect($declared)->not->toBeNull()
        ->and(draftUsesOf($declared, OperationDraft::class, [...draftQuestions(), ...draftRetractions()], draftHelpers())['writes'])->toBeFalse();
})->with(draftHelpers(...));

it('asks the draft only questions it has, none of which writes', function (): void {
    $methods = array_map(static fn (ReflectionMethod $method): string => strtolower($method->getName()), (new ReflectionClass(OperationDraft::class))->getMethods());

    expect(array_diff(draftQuestions(), $methods))->toBe([]);

    // Each is asked of an empty draft, which has to be as empty afterwards.
    $draft = new OperationDraft;
    $before = serialize($draft->freeze()->toArray());
    foreach (draftQuestions() as $question) {
        $draft->{$question}(...array_fill(0, (new ReflectionMethod($draft, $question))->getNumberOfRequiredParameters(), 'query'));
    }
    expect(serialize($draft->freeze()->toArray()))->toBe($before);
});

it('tells stating a fact from writing', function (string $body, bool $states, bool $writes): void {
    $source = "<?php\nnamespace App;\nuse Docuccino\\Core\\Draft\\OperationDraft;\nuse Docuccino\\Core\\Extensions\\Contracts\\OperationExtension;\nfinal class Planted implements OperationExtension\n{\n    public function handle(OperationDraft \$operation, \$context): void\n    {\n        {$body}\n    }\n\n    private function own(OperationDraft \$draft): void\n    {\n        \$draft->hasResponse('200');\n    }\n\n    private function untyped(\$draft): void\n    {\n        \$draft->setSummary('a', null);\n    }\n}\n";

    expect(draftUses([$source], OperationExtension::class, OperationDraft::class, draftQuestions(), ['App\\Helper::apply']))->toBe(['App\\Planted' => ['states' => $states, 'writes' => $writes]]);
})->with([
    'nothing' => ['', false, false],
    'a fact' => ['$operation->state($context);', true, false],
    'a response' => ['$operation->answer("200", fn ($response) => $response->setDescription("a", $context));', true, false],
    'a fact and a question' => ['if (! $operation->hasParameter("query", "a")) { $operation->state($context); }', true, false],
    'a fact from a helper of its own' => ['$this->own($operation); $operation->state($context);', true, false],
    'a write' => ['$operation->setSummary("a", $context);', false, true],
    'a write beside a fact' => ['$operation->state($context); $operation->setSummary("a", $context);', true, true],
    'a parameter, which asking for makes' => ['$operation->parameter("query", "a");', false, true],
    'a write from a closure' => ['array_map(fn ($a) => $operation->setSummary($a, $context), []);', false, true],
    'a draft handed to another class' => ['Other::write($operation);', false, true],
    'a draft handed to a helper that only states' => ['\\App\\Helper::apply($operation);', true, false],
    'a draft handed to another method of that helper' => ['\\App\\Helper::write($operation);', false, true],
    'a draft handed to a method of that name elsewhere' => ['\\App\\Other::apply($operation);', false, true],
    'a draft handed to a helper it inherits' => ['$this->inherited($operation);', false, true],
    'a draft handed to a helper of its own that does not say it takes one' => ['$this->untyped($operation);', false, true],
    'a draft handed to a helper of its own by name' => ['$this->own(draft: $operation);', false, true],
    'a draft under another name' => ['$other = $operation; $other->setSummary("a", $context);', false, true],
    'a method named by a variable' => ['$operation->{$context}();', false, true],
]);

it('knows the draft handle() is given, typed or not', function (string $body, bool $states, bool $writes): void {
    $source = '<?php namespace App; final class Planted implements \Docuccino\Core\Extensions\Contracts\OperationExtension { public function handle($operation, $context) { '.$body.' } }';

    expect(draftUses([$source], OperationExtension::class, OperationDraft::class, draftQuestions()))->toBe(['App\\Planted' => ['states' => $states, 'writes' => $writes]]);
})->with([
    'a write' => ['$operation->setSummary("a", $context);', false, true],
    'a fact' => ['$operation->state($context);', true, false],
]);

it('judges an extension by the handle it inherits', function (): void {
    $base = '<?php namespace App; abstract class Base implements \Docuccino\Core\Extensions\Contracts\OperationExtension { public function handle(\Docuccino\Core\Draft\OperationDraft $operation, $context): void { $operation->setSummary("a", $context); } }';
    $child = '<?php namespace App; final class Child extends Base {}';

    expect(draftUses([$child, $base], OperationExtension::class, OperationDraft::class, draftQuestions()))->toBe(['App\\Child' => ['states' => false, 'writes' => true]]);
});
