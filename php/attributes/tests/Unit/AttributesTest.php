<?php

declare(strict_types=1);

use Docuccino\Attributes\Abilities;
use Docuccino\Attributes\BodyParameter;
use Docuccino\Attributes\CaseDescription;
use Docuccino\Attributes\CookieParameter;
use Docuccino\Attributes\DeprecatedOperation;
use Docuccino\Attributes\Description;
use Docuccino\Attributes\Enum;
use Docuccino\Attributes\ErrorComponent;
use Docuccino\Attributes\Example;
use Docuccino\Attributes\ExcludeFromDocs;
use Docuccino\Attributes\Group;
use Docuccino\Attributes\HeaderParameter;
use Docuccino\Attributes\Hidden;
use Docuccino\Attributes\HiddenFromRequest;
use Docuccino\Attributes\IgnoreParam;
use Docuccino\Attributes\IgnoreResponse;
use Docuccino\Attributes\InDocs;
use Docuccino\Attributes\Internal;
use Docuccino\Attributes\Mock;
use Docuccino\Attributes\OperationId;
use Docuccino\Attributes\OptionallyAuthenticated;
use Docuccino\Attributes\PathParameter;
use Docuccino\Attributes\QueryParameter;
use Docuccino\Attributes\Response;
use Docuccino\Attributes\ResponseHeader;
use Docuccino\Attributes\ResponseLink;
use Docuccino\Attributes\RuleSchema;
use Docuccino\Attributes\SchemaId;
use Docuccino\Attributes\SchemaName;
use Docuccino\Attributes\Security;
use Docuccino\Attributes\Summary;
use Docuccino\Attributes\Unauthenticated;
use Docuccino\Attributes\Versioning\AddedEnumValue;
use Docuccino\Attributes\Versioning\AddedOperation;
use Docuccino\Attributes\Versioning\ApiVersionChange;
use Docuccino\Attributes\Versioning\AppliesTo;
use Docuccino\Attributes\Versioning\MadeRequestFieldOptional;
use Docuccino\Attributes\Versioning\MadeResponseFieldOptional;
use Docuccino\Attributes\Versioning\MadeResponseFieldRequired;
use Docuccino\Attributes\Versioning\RemovedEnumValue;
use Docuccino\Attributes\Versioning\RemovedResponseField;
use Docuccino\Attributes\Versioning\RenamedParameter;
use Docuccino\Attributes\Versioning\RenamedRequestField;
use Docuccino\Attributes\Versioning\RenamedResponseField;
use Docuccino\Attributes\Webhook;
use Docuccino\Attributes\WorkflowStep;

/**
 * A fixture carrying repeated + stacked attributes, reflected below to prove repeatability is
 * legal (a non-repeatable attribute declared twice would throw at getAttributes()).
 */
final class AttributesFixture
{
    #[Response(200, description: 'ok')]
    #[Response(404, description: 'missing')]
    #[QueryParameter('page')]
    #[QueryParameter('per_page')]
    public function index(): void {}

    #[Hidden('secret', 'token')]
    #[InDocs('public', 'internal')]
    public function meta(): void {}
}

/**
 * The full attribute set with its expected `#[Attribute]` flag bitmask.
 *
 * @return array<string, array{class-string, int}>
 */
function attributeCatalogue(): array
{
    $classFn = Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION;

    return [
        'Response' => [Response::class, $classFn | Attribute::IS_REPEATABLE],
        'Hidden' => [Hidden::class, Attribute::TARGET_CLASS | Attribute::TARGET_PROPERTY],
        'HiddenFromRequest' => [HiddenFromRequest::class, Attribute::TARGET_PROPERTY],
        'QueryParameter' => [QueryParameter::class, $classFn | Attribute::IS_REPEATABLE],
        'PathParameter' => [PathParameter::class, $classFn | Attribute::IS_REPEATABLE],
        'HeaderParameter' => [HeaderParameter::class, $classFn | Attribute::IS_REPEATABLE],
        'CookieParameter' => [CookieParameter::class, $classFn | Attribute::IS_REPEATABLE],
        'BodyParameter' => [BodyParameter::class, $classFn | Attribute::IS_REPEATABLE],
        'Group' => [Group::class, $classFn | Attribute::IS_REPEATABLE],
        'ExcludeFromDocs' => [ExcludeFromDocs::class, $classFn],
        'Unauthenticated' => [Unauthenticated::class, $classFn],
        'OptionallyAuthenticated' => [OptionallyAuthenticated::class, $classFn],
        'Security' => [Security::class, $classFn | Attribute::IS_REPEATABLE],
        'Abilities' => [Abilities::class, $classFn],
        'OperationId' => [OperationId::class, Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION],
        'InDocs' => [InDocs::class, $classFn],
        'Example' => [Example::class, Attribute::TARGET_METHOD | Attribute::TARGET_PROPERTY | Attribute::TARGET_FUNCTION | Attribute::IS_REPEATABLE],
        'CaseDescription' => [CaseDescription::class, Attribute::TARGET_CLASS_CONSTANT],
        'SchemaId' => [SchemaId::class, Attribute::TARGET_CLASS],
        'SchemaName' => [SchemaName::class, Attribute::TARGET_CLASS],
        'DeprecatedOperation' => [DeprecatedOperation::class, $classFn],
        'Internal' => [Internal::class, $classFn | Attribute::TARGET_PROPERTY],
        'IgnoreParam' => [IgnoreParam::class, $classFn | Attribute::IS_REPEATABLE],
        'IgnoreResponse' => [IgnoreResponse::class, $classFn | Attribute::IS_REPEATABLE],
        'ResponseHeader' => [ResponseHeader::class, $classFn | Attribute::IS_REPEATABLE],
        // A link leads from ONE operation's response; on a controller it would claim the same next call
        // for every action in it.
        'ResponseLink' => [ResponseLink::class, Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::IS_REPEATABLE],
        'Summary' => [Summary::class, $classFn],
        'Description' => [Description::class, $classFn | Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE],
        'RuleSchema' => [RuleSchema::class, Attribute::TARGET_CLASS],
        'ErrorComponent' => [ErrorComponent::class, Attribute::TARGET_CLASS | Attribute::TARGET_METHOD],
        'Webhook' => [Webhook::class, Attribute::TARGET_CLASS],
        'WorkflowStep' => [WorkflowStep::class, $classFn | Attribute::IS_REPEATABLE],
        'Enum' => [Enum::class, Attribute::TARGET_PROPERTY],
        'Mock' => [Mock::class, Attribute::TARGET_CLASS | Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE],
        'Versioning\\AddedEnumValue' => [AddedEnumValue::class, Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE],
        'Versioning\\AddedOperation' => [AddedOperation::class, Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE],
        'Versioning\\ApiVersionChange' => [ApiVersionChange::class, Attribute::TARGET_CLASS],
        'Versioning\\AppliesTo' => [AppliesTo::class, Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE],
        'Versioning\\MadeRequestFieldOptional' => [MadeRequestFieldOptional::class, Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE],
        'Versioning\\MadeResponseFieldOptional' => [MadeResponseFieldOptional::class, Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE],
        'Versioning\\MadeResponseFieldRequired' => [MadeResponseFieldRequired::class, Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE],
        'Versioning\\RemovedEnumValue' => [RemovedEnumValue::class, Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE],
        'Versioning\\RemovedResponseField' => [RemovedResponseField::class, Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE],
        'Versioning\\RenamedParameter' => [RenamedParameter::class, Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE],
        'Versioning\\RenamedRequestField' => [RenamedRequestField::class, Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE],
        'Versioning\\RenamedResponseField' => [RenamedResponseField::class, Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE],
    ];
}

/**
 * @param  class-string  $class
 */
function attributeFlags(string $class): int
{
    $reflection = new ReflectionClass($class);
    $attributes = $reflection->getAttributes(Attribute::class);

    expect($attributes)->toHaveCount(1);

    /** @var Attribute $instance */
    $instance = $attributes[0]->newInstance();

    return $instance->flags;
}

it('declares the exact attribute targets and repeatability', function (string $class, int $expectedFlags): void {
    expect(class_exists($class))->toBeTrue();
    expect(attributeFlags($class))->toBe($expectedFlags);
})->with(attributeCatalogue());

it('marks the repeatable attributes as repeatable and the rest as not', function (string $class, int $expectedFlags): void {
    $isRepeatable = ($expectedFlags & Attribute::IS_REPEATABLE) === Attribute::IS_REPEATABLE;
    $flags = attributeFlags($class);

    expect(($flags & Attribute::IS_REPEATABLE) === Attribute::IS_REPEATABLE)->toBe($isRepeatable);
})->with(attributeCatalogue());

it('instantiates every attribute with its documented defaults', function (string $class): void {
    $instance = new $class(...defaultArgs($class));

    expect($instance)->toBeInstanceOf($class);
})->with(array_map(static fn (array $row): array => [$row[0]], attributeCatalogue()));

/**
 * Minimal required constructor arguments per attribute (defaults cover the rest).
 *
 * @param  class-string  $class
 * @return list<mixed>
 */
function defaultArgs(string $class): array
{
    return match ($class) {
        PathParameter::class, HeaderParameter::class,
        CookieParameter::class, BodyParameter::class, Group::class,
        IgnoreParam::class, ResponseHeader::class => ['name'],
        OperationId::class, SchemaId::class => ['id'],
        SchemaName::class, Security::class, ErrorComponent::class, Webhook::class => ['name'],
        CaseDescription::class => ['a description'],
        Enum::class => [['draft', 'sent']],
        IgnoreResponse::class => [200],
        Summary::class => ['Create an invoice'],
        ApiVersionChange::class => ['2026-09-01', 'Invoices publish `title` where they used to publish `name`.'],
        AppliesTo::class, AddedOperation::class => ['GET /api/invoices'],
        ResponseLink::class => ['invoices.show'],
        WorkflowStep::class => ['checkout', 1],
        RenamedResponseField::class, RenamedRequestField::class => ['App\\Http\\Resources\\InvoiceResource', 'name', 'title'],
        RenamedParameter::class => ['query', 'q', 'search'],
        RemovedResponseField::class => ['App\\Http\\Resources\\InvoiceResource', 'subtotal'],
        AddedEnumValue::class, RemovedEnumValue::class => ['App\\Enums\\InvoiceStatus', 'disputed'],
        MadeResponseFieldRequired::class, MadeResponseFieldOptional::class,
        MadeRequestFieldOptional::class => ['App\\Http\\Resources\\InvoiceResource', 'title'],
        default => [],
    };
}

it('lets a query declaration leave its name to the position that supplies one', function (): void {
    // A Spatie Query Builder custom filter class is named by its `AllowedFilter` registration, so a
    // declaration there has nothing to name — and a required name made the form an author writes there
    // one PHP refuses to construct. Absent stays distinguishable from written: null, never ''.
    expect((new QueryParameter(type: 'int'))->name)->toBeNull()
        ->and((new QueryParameter('page'))->name)->toBe('page');
});

it('collects Hidden variadic args into a string list', function (): void {
    $hidden = new Hidden('one', 'two');

    expect($hidden->properties)->toBe(['one', 'two']);

    expect((new Hidden)->properties)->toBe([]);
});

it('collects InDocs variadic args into a string list', function (): void {
    $inDocs = new InDocs('public', 'partners');

    expect($inDocs->documents)->toBe(['public', 'partners']);
});

it('legally stacks repeatable attributes on one symbol', function (): void {
    $method = new ReflectionMethod(AttributesFixture::class, 'index');

    $responses = $method->getAttributes(Response::class);
    $queries = $method->getAttributes(QueryParameter::class);

    expect($responses)->toHaveCount(2)
        ->and($queries)->toHaveCount(2);

    expect($responses[0]->newInstance()->status)->toBe(200)
        ->and($responses[1]->newInstance()->status)->toBe(404);
});

// The catalogue above calls itself the full attribute set, which is only true while someone keeps it
// that way. `#[Webhook]` shipped without an entry and the dataset still passed, because a dataset
// only ever proves the rows it lists. This reads the directory instead, so a new attribute fails
// here until it is catalogued. It walks the tree rather than the top level, because a flat glob
// goes silent the moment an attribute is declared in a sub-namespace.
it('catalogues every attribute the package ships', function (): void {
    $shipped = [];
    $root = dirname(__DIR__, 2).'/src';
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (! $file instanceof SplFileInfo || ! $file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $relative = substr($file->getPathname(), strlen($root) + 1, -strlen('.php'));
        $shipped[] = 'Docuccino\\Attributes\\'.str_replace(DIRECTORY_SEPARATOR, '\\', $relative);
    }
    sort($shipped);

    $catalogued = array_map(
        static fn (array $row): string => $row[0],
        array_values(attributeCatalogue()),
    );
    sort($catalogued);

    // A walk that stopped seeing the package must fail rather than pass on an empty set.
    expect(count($shipped))->toBeGreaterThanOrEqual(30)
        ->and($catalogued)->toBe($shipped);
});

it('keeps every #[Mock] parameter optional and null by default', function (): void {
    // Each one is optional on its own: a hint may be a faker expression, a seed group, or both, and the
    // class-level form adds the property it names.
    $mock = new Mock;

    expect([$mock->faker, $mock->seedGroup, $mock->property])->toBe([null, null, null]);

    $named = new Mock(faker: 'safeEmail', seedGroup: 'person', property: 'email');

    expect([$named->faker, $named->seedGroup, $named->property])->toBe(['safeEmail', 'person', 'email']);
});

it('keeps a written optionality distinguishable from an unwritten one', function (string $class, string $name): void {
    // These patch something an integration may already have proved a requirement for, so "the author
    // said optional" and "the author said nothing" must not arrive as the same value: reading the
    // default as optional de-requires a parameter the server insists on — or a response header it
    // always sends — and publishes a contract a generated client can build a rejected request from, or
    // a check that lets a missing header pass. The three states are why the type is nullable.
    expect((new $class(name: $name))->required)->toBeNull()
        ->and((new $class(name: $name, required: false))->required)->toBeFalse()
        ->and((new $class(name: $name, required: true))->required)->toBeTrue();
})->with([
    'QueryParameter' => [QueryParameter::class, 'search'],
    'HeaderParameter' => [HeaderParameter::class, 'X-Tenant'],
    'CookieParameter' => [CookieParameter::class, 'session'],
    'BodyParameter' => [BodyParameter::class, 'nickname'],
    'ResponseHeader' => [ResponseHeader::class, 'Retry-After'],
]);

/**
 * The `required` parameters that are two-valued on purpose, each with why. An entry is a claim that
 * NOTHING else in the build has an opinion about that field's required-ness — which is what makes a
 * third state meaningless rather than merely unspelled.
 *
 * @return array<class-string, string>
 */
function twoValuedRequiredAttributes(): array
{
    return [
        RemovedResponseField::class => 'the field is not in the code, so no recovery can have proved it required and there is nothing for a third state to mean; the version vocabulary also refuses a nullable argument outright, since a null says nothing a build could fold',
    ];
}

// The dataset above proves the rows it lists; this reads the constructors instead, so an attribute that
// grows a `required` tomorrow arrives here rather than shipping two-valued unnoticed. Every `required`
// the package ships is judged, and one that is deliberately two-valued pays for it with a reason above
// rather than by being left out of the scan.
it('keeps every patched `required` three-valued', function (): void {
    $exempt = twoValuedRequiredAttributes();
    $found = [];
    $wrong = [];

    foreach (attributeCatalogue() as [$class]) {
        foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            if ($parameter->getName() !== 'required') {
                continue;
            }

            $found[] = $class;
            $type = (string) $parameter->getType();

            if (isset($exempt[$class])) {
                // Exempt from the third state, not from being read: two-valued means a non-nullable
                // bool with a stated default, and anything else is a shape nobody decided on.
                if ($type !== 'bool' || $parameter->getDefaultValue() !== false) {
                    $wrong[] = $class.': excused as two-valued, and declares '.$type;
                }

                continue;
            }

            if ($type !== '?bool' || $parameter->getDefaultValue() !== null) {
                $wrong[] = $class.': '.$type.', which cannot tell "the author said optional" from "the author said nothing"';
            }
        }
    }

    // An excuse cannot outlive the parameter it excuses, and a scan that stopped seeing its shapes must
    // fail rather than pass forever.
    expect(array_values(array_diff(array_keys($exempt), $found)))->toBe([])
        ->and($wrong)->toBe([])
        ->and(count($found))->toBeGreaterThanOrEqual(6);
});
