<?php

declare(strict_types=1);

use Docuccino\Core\Draft\OperationDraft;
use Docuccino\Core\Extensions\Contracts\OperationExtension;

/*
 * An operation is to be built from facts alone (docs/design/multi-language.md §4), and most built-in
 * extensions still write to the draft themselves. These are the ones that do, exactly: a new extension
 * states facts, and one that comes to state all it knows leaves the list.
 */

/** @return list<string> */
function extensionsWritingWithoutFacts(): array
{
    return [
        'Docuccino\Core\Extensions\BuiltIn\AttributeExamplesExtension',
        'Docuccino\Core\Extensions\BuiltIn\AttributeOverridesExtension',
        'Docuccino\Laravel\Extensions\AttributeParametersExtension',
        'Docuccino\Laravel\Extensions\AttributeRequestBodyExtension',
        'Docuccino\Laravel\Extensions\AttributeResponsesExtension',
        'Docuccino\Laravel\Extensions\AttributeSecurityExtension',
        'Docuccino\Laravel\Extensions\DeclaredErrorComponentsExtension',
        'Docuccino\Laravel\Extensions\ErrorResponsesExtension',
        'Docuccino\Laravel\Extensions\IgnoredParametersExtension',
        'Docuccino\Laravel\Extensions\ImplicitResponsesExtension',
        'Docuccino\Laravel\Extensions\InferredResponsesExtension',
        'Docuccino\Laravel\Extensions\PathParametersExtension',
        'Docuccino\Laravel\Extensions\RecordedExamplesExtension',
        'Docuccino\Laravel\Extensions\RequestHeadersExtension',
        'Docuccino\Laravel\Extensions\RouteServersExtension',
        'Docuccino\Laravel\Extensions\SecurityExtension',
        'Docuccino\Laravel\Integrations\ApiResources\CreatedResourceResponsesExtension',
        'Docuccino\Laravel\Integrations\ApiResources\JsonApiParametersExtension',
        'Docuccino\Laravel\Integrations\ApiResources\PaginatedResourceParametersExtension',
        'Docuccino\Laravel\Integrations\ApiResources\PaginatedResourceResponsesExtension',
        'Docuccino\Laravel\Integrations\FormRequest\CopiedInputParameters',
        'Docuccino\Laravel\Integrations\FormRequest\ValidationRequestExtension',
        'Docuccino\Laravel\Integrations\JsonApiPaginate\JsonApiPaginateResponsesExtension',
        'Docuccino\Laravel\Integrations\LaravelActions\ActionAuthorizeResponsesExtension',
        'Docuccino\Laravel\Integrations\LaravelActions\ActionHtmlResponseExtension',
        'Docuccino\Laravel\Integrations\LaravelActions\ActionValidationExtension',
        'Docuccino\Laravel\Integrations\Passport\PassportSecurityExtension',
        'Docuccino\Laravel\Integrations\Permission\PermissionExtension',
        'Docuccino\Laravel\Integrations\QueryBuilder\QueryBuilderParametersExtension',
        'Docuccino\Laravel\Integrations\QueryBuilder\QueryBuilderUntypedFilterExtension',
        'Docuccino\Laravel\Integrations\RateLimit\RateLimitResponsesExtension',
        'Docuccino\Laravel\Integrations\Sanctum\SanctumAbilitiesExtension',
        'Docuccino\Laravel\Integrations\Sanctum\SanctumSecurityExtension',
        'Docuccino\Laravel\Integrations\SpatieData\DataPartialsExtension',
        'Docuccino\Laravel\Integrations\SpatieData\DataRequestExtension',
        'Docuccino\Laravel\Integrations\Support\PageSizeDefaultExtension',
        'Docuccino\Laravel\Integrations\TimacdonaldJsonApi\TimacdonaldJsonApiParametersExtension',
        'Docuccino\Laravel\Links\ResponseLinkFacts',
    ];
}

/** What an extension may ask of its draft without having written to it. */
function draftQuestions(): array
{
    return ['hasparameter', 'hasresponse', 'parameterkeys', 'responsestatuses', 'producerfor', 'producersfor', 'resolvedfield', 'validatesinput'];
}

it('lists every built-in extension that writes to the draft without a fact', function (): void {
    $root = dirname(__DIR__, 2);
    $sources = [];
    foreach (['core', 'laravel', 'inference-phpstan', 'attributes'] as $package) {
        foreach (phpSourcesIn($root.'/php/'.$package.'/src') as $file) {
            $sources[] = (string) file_get_contents($file);
        }
    }

    $extensions = draftUses($sources, OperationExtension::class, OperationDraft::class, draftQuestions());
    $writing = array_keys(array_filter($extensions, static fn (array $does): bool => $does['writes']));
    $stating = array_keys(array_filter($extensions, static fn (array $does): bool => $does['states']));

    expect($writing)->toBe(extensionsWritingWithoutFacts())
        // Lower this with each one that goes. It never rises.
        ->and(count($writing))->toBeLessThanOrEqual(38)
        // A scan that stopped seeing either sort would pass the first line for an empty list.
        ->and(count($extensions))->toBeGreaterThan(30)
        ->and($stating)->toContain('Docuccino\Laravel\Extensions\SignedRouteParametersExtension', 'Docuccino\Laravel\Integrations\JsonApiPaginate\JsonApiPaginateParametersExtension');
});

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

    expect(draftUses([$source], OperationExtension::class, OperationDraft::class, draftQuestions()))->toBe(['App\\Planted' => ['states' => $states, 'writes' => $writes]]);
})->with([
    'nothing' => ['', false, false],
    'a fact' => ['$operation->state($context);', true, false],
    'a fact and a question' => ['if (! $operation->hasParameter("query", "a")) { $operation->state($context); }', true, false],
    'a fact from a helper of its own' => ['$this->own($operation); $operation->state($context);', true, false],
    'a write' => ['$operation->setSummary("a", $context);', false, true],
    'a write beside a fact' => ['$operation->state($context); $operation->setSummary("a", $context);', true, true],
    'a parameter, which asking for makes' => ['$operation->parameter("query", "a");', false, true],
    'a write from a closure' => ['array_map(fn ($a) => $operation->setSummary($a, $context), []);', false, true],
    'a draft handed to another class' => ['Other::write($operation);', false, true],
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
