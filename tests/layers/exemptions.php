<?php

declare(strict_types=1);

/*
 * What neutral code still reaches for against its layer: each class, and each use. LayerBoundaryArchTest holds this
 * exact, so removing a use removes its entry. A new entry needs a reason a reviewer accepts, written beside it.
 */
return [
    'Docuccino\Core\Contract\RefusedSchema' => [
        'Docuccino\Core\Provenance\ClassNames',
        'Docuccino\Core\Provenance\MessagePaths',
        'Docuccino\Core\Provenance\RootRelativeSourcePathResolver',
    ],
    'Docuccino\Core\Extensions\BuiltIn\ClassTypeToSchema' => [
        '->engine()',
        'Docuccino\Core\Extensions\Schema\MockHints',
        'Docuccino\Core\Extensions\Schema\PropertyAnnotations',
        'Docuccino\Core\Extensions\Schema\SchemaIdentity',
        'Docuccino\Core\Extensions\Schema\SealedHierarchy',
        'Docuccino\Core\Provenance\ClassNames',
    ],
    'Docuccino\Core\Extensions\BuiltIn\EnumSchema' => [
        'Docuccino\Core\Extensions\Schema\EnumReflection',
    ],
    'Docuccino\Core\Extensions\Context\DocumentConfig' => [
        'Docuccino\Core\Extensions\Contracts\RouteFilter',
        'Docuccino\Core\Support\Fqcn',
    ],
    'Docuccino\Core\Extensions\Contracts\ErrorResponseFinalizer' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Core\Extensions\Contracts\ExceptionToResponse' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Core\Extensions\Contracts\OperationExtension' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Core\Extensions\Contracts\SchemaContext' => [
        'Docuccino\Core\Inference\TypeEngine',
    ],
    'Docuccino\Core\Extensions\Schema\ComponentHoist' => [
        'Docuccino\Core\Extensions\Schema\ClassAnnotations',
        'Docuccino\Core\Extensions\Schema\DeclarationFiles',
        'Docuccino\Core\Extensions\Schema\SchemaIdentity',
        'Docuccino\Core\Support\Fqcn',
    ],
    'Docuccino\Core\Extensions\Schema\DocumentedExamples' => [
        'Docuccino\Core\Provenance\ClassNames',
    ],
    'Docuccino\Core\Extensions\Schema\EnumComponent' => [
        'Docuccino\Core\Extensions\Schema\ClassAnnotations',
        'Docuccino\Core\Extensions\Schema\DeclarationFiles',
        'Docuccino\Core\Extensions\Schema\EnumReflection',
        'Docuccino\Core\Extensions\Schema\SchemaIdentity',
        'Docuccino\Core\Support\Fqcn',
        'enum_exists()',
    ],
    'Docuccino\Core\Extensions\Schema\RequestShape' => [
        '->engine()',
        'Docuccino\Core\Extensions\Schema\DeclarationFiles',
        'Docuccino\Core\Extensions\Schema\PropertyPresence',
        'Docuccino\Core\Extensions\Schema\SchemaIdentity',
        'Docuccino\Core\Extensions\Schema\SealedHierarchy',
    ],
    'Docuccino\Core\Extensions\Schema\SchemaConverter' => [
        'Docuccino\Core\Inference\TypeEngine',
    ],
    'Docuccino\Core\Extensions\Validation\DeclaredBodyFields' => [
        'Docuccino\Core\TypeGrammar\TypeStringParser',
    ],
    'Docuccino\Core\Extensions\Validation\DeclaredFields' => [
        'Docuccino\Core\TypeGrammar\TypeStringParser',
    ],
    'Docuccino\Core\Lint\SensitiveFieldLint' => [
        'Docuccino\Core\Draft\ParameterDraft',
    ],
    'Docuccino\Core\Lint\UnpinnedRedirectLint' => [
        'Docuccino\Core\Draft\OperationDraft',
    ],
    'Docuccino\Core\Pipeline\Assembler' => [
        'Docuccino\Core\Pipeline\BuildWorkers',
        'Docuccino\Core\Provenance\ClassNames',
        'Docuccino\Core\Provenance\MessagePaths',
        'Docuccino\Core\Provenance\RootRelativeSourcePathResolver',
        'Docuccino\Core\Support\Fqcn',
    ],
    'Docuccino\Core\Provenance\Explain\OperationExplainer' => [
        'Docuccino\Core\Draft\ResponseDraft',
    ],
    'Docuccino\Core\Provenance\Source' => [
        'Docuccino\Core\Provenance\RootRelativeSourcePathResolver',
    ],
    'Docuccino\Laravel\Config\ConfiguredDocuments' => [
        'Docuccino\Laravel\Config\BuildConfig',
        'app()',
    ],
    'Docuccino\Laravel\Config\ConfiguredKeywords' => [
        'Docuccino\Laravel\Config\BuildConfig',
        'Docuccino\Laravel\Config\ViewerConfig',
        'app()',
    ],
    'Docuccino\Laravel\Config\ConfiguredShapes' => [
        'Docuccino\Core\Pipeline\WorkerCount',
        'Docuccino\Laravel\Config\BuildConfig',
    ],
    'Docuccino\Laravel\Config\DerivedServers' => [
        'Illuminate\Contracts\Config\Repository',
    ],
    'Docuccino\Laravel\Config\LeakageOptions' => [
        'Docuccino\Laravel\Config\ConfiguredFlags',
    ],
    'Docuccino\Laravel\Config\UnknownSettings' => [
        'Docuccino\Laravel\Config\BuildConfig',
        'Docuccino\Laravel\Config\ConfigSplit',
    ],
    'Docuccino\Laravel\Extensions\AttributeParametersExtension' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
        'Docuccino\Core\TypeGrammar\TypeStringParser',
    ],
    'Docuccino\Laravel\Extensions\AttributeRequestBodyExtension' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Laravel\Extensions\AttributeResponsesExtension' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
        'Docuccino\Core\TypeGrammar\ImportContext',
        'Docuccino\Core\TypeGrammar\TypeStringParser',
    ],
    'Docuccino\Laravel\Extensions\AttributeSecurityExtension' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Laravel\Extensions\IgnoredParametersExtension' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Laravel\Extensions\RecordedExamplesExtension' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Laravel\Extensions\UnmatchedIgnoredResponsesExtension' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Laravel\Integrations\FormRequest\CopiedInputParameters' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
        'Docuccino\Laravel\Integrations\FormRequest\CopiedInputs',
        'Docuccino\Laravel\Integrations\FormRequest\NullRejection',
    ],
    'Docuccino\Laravel\Integrations\QueryBuilder\QueryBuilderParameters' => [
        'Docuccino\Laravel\Integrations\QueryBuilder\ListValueDescriber',
        'Docuccino\Laravel\Integrations\Support\PaginatorPageParameter',
    ],
    'Docuccino\Laravel\Integrations\QueryBuilder\QueryBuilderUntypedFilterExtension' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Laravel\Integrations\QueryBuilder\UntypedFilters' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Laravel\Integrations\Support\AppRenderedErrors' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Laravel\Integrations\Support\PageComponent' => [
        'Docuccino\Core\Extensions\Schema\SchemaIdentity',
        'Docuccino\Core\Support\Fqcn',
    ],
    'Docuccino\Laravel\Integrations\Support\PageSizeDefaultExtension' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Laravel\Integrations\Support\PaginationEnvelope' => [
        'Docuccino\Laravel\Integrations\ApiResources\CollectionKeys',
        'Docuccino\Laravel\Integrations\ApiResources\ToArrayObject',
        'Docuccino\Laravel\Integrations\Support\PageLinks',
    ],
    'Docuccino\Laravel\Integrations\Validation\ChoiceValues' => [
        'ReflectionEnum',
        'enum_exists()',
    ],
    'Docuccino\Laravel\Integrations\Validation\RuleSetNormalizer' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
        'Docuccino\Core\Extensions\Validation\RecoveredRequest',
        'Docuccino\Laravel\Integrations\Validation\NotInElements',
    ],
    'Docuccino\Laravel\Integrations\Validation\Transformers\BooleanConstRuleTransformer' => [
        'Docuccino\Laravel\Integrations\Validation\BlankString',
    ],
    'Docuccino\Laravel\Integrations\Validation\Transformers\ChoiceRuleTransformer' => [
        'Docuccino\Core\Extensions\Schema\EnumReflection',
        'enum_exists()',
    ],
    'Docuccino\Laravel\Integrations\Validation\Transformers\DateFormatRuleTransformer' => [
        'Docuccino\Laravel\Integrations\Support\DateWireFormat',
    ],
    'Docuccino\Laravel\Integrations\Validation\Transformers\DateWireRuleTransformer' => [
        'Docuccino\Laravel\Integrations\Support\DateWireFormat',
    ],
    'Docuccino\Laravel\Integrations\Validation\Transformers\PresenceRuleTransformer' => [
        'Docuccino\Laravel\Integrations\Validation\BlankString',
    ],
    'Docuccino\Laravel\Integrations\Validation\Transformers\RegexRuleTransformer' => [
        'Docuccino\Core\Support\PortablePattern',
    ],
    'Docuccino\Laravel\Links\ResponseLinkAssembly' => [
        'Docuccino\Laravel\Links\ResponseLinkFacts',
        'Docuccino\Laravel\Versioning\VersionChangeCollector',
    ],
    'Docuccino\Laravel\Support\IgnoredResponses' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
    'Docuccino\Laravel\Versioning\ApiVersionTransformer' => [
        'Docuccino\Laravel\Versioning\VersionChangeCollector',
    ],
    'Docuccino\Laravel\Versioning\ParameterRenameEdit' => [
        'Docuccino\Laravel\Versioning\VersionChangeCollector',
    ],
    'Docuccino\Laravel\Versioning\RenameEdit' => [
        'Docuccino\Laravel\Versioning\VersionChangeCollector',
    ],
    'Docuccino\Laravel\Versioning\SchemaFacet' => [
        'Docuccino\Core\Extensions\Schema\SchemaIdentity',
    ],
    'Docuccino\Laravel\Webhooks\WebhookOperationBuilder' => [
        'Docuccino\Core\Extensions\Context\TagMapperKeying',
        'Docuccino\Core\TypeGrammar\ImportContext',
        'Docuccino\Core\TypeGrammar\TypeStringParser',
    ],
    'Docuccino\Laravel\Workflows\DeclaredSteps' => [
        'Docuccino\Core\Extensions\Context\RouteContext',
    ],
];
