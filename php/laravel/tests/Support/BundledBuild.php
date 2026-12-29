<?php

declare(strict_types=1);

namespace Docuccino\Laravel\Tests\Support;

use Docuccino\Core\Emit\UirEmitter;
use Docuccino\Core\Extensions\BuiltIn\AttributeOverridesExtension;
use Docuccino\Core\Facts\FactsBundle;
use Docuccino\Core\Inference\TypeEngine;
use Docuccino\Core\Pipeline\GenerationResult;
use Docuccino\Laravel\Config\DocumentConfigFactory;
use Docuccino\Laravel\Extensions\AttributeSecurityExtension;
use Docuccino\Laravel\Extensions\SecurityExtension;
use Docuccino\Laravel\Extensions\SignedRouteParametersExtension;
use Docuccino\Laravel\Facades\Docuccino;
use Docuccino\Laravel\Integrations\JsonApiPaginate\JsonApiPaginateParametersExtension;
use Docuccino\Laravel\Integrations\Passport\PassportSecurityExtension;
use Docuccino\Laravel\Integrations\Permission\PermissionExtension;
use Docuccino\Laravel\Integrations\Sanctum\SanctumAbilitiesExtension;
use Docuccino\Laravel\Integrations\Sanctum\SanctumSecurityExtension;
use Docuccino\Laravel\Pipeline\DocumentGenerator;

/**
 * One document built twice: from the application, and from the facts of that build written as a bundle. A
 * build is compared as its bytes and its diagnostics together, because a fact that survived and lost its
 * report has not survived.
 */
final class BundledBuild
{
    /**
     * Builds a document, and writes the facts of that same build as a bundle.
     *
     * @return array{string, array{string, list<array<string, mixed>>}}
     */
    public static function collect(string $key = 'default'): array
    {
        $collector = new FactsCollector;
        Docuccino::extend($collector);
        Docuccino::extend(new FactsCollectorEnd($collector));
        $result = generateDocument(key: $key);

        return [$collector->bundle(), self::outcome($result)];
    }

    /**
     * The same build, what its facts state coming from the bundle's text and nowhere else.
     *
     * @return array{string, list<array<string, mixed>>}
     */
    public static function from(string $json, string $key = 'default'): array
    {
        $bundle = self::read($json, $key);
        expect($bundle->problems())->toBe([]);
        self::standIn($bundle);

        return self::outcome(generateDocument(key: $key));
    }

    /** The bundle, beside the settings of the document it is for. */
    public static function read(string $json, string $key): FactsBundle
    {
        return FactsBundle::read($json, app(DocumentConfigFactory::class)->make($key, documentSettings($key), 'skeleton')->documentSecurity());
    }

    /** The document a bundle in any state makes, under either setting for a route that fails. */
    public static function publish(FactsBundle $bundle, string $key, string $onRouteError = 'skeleton'): string
    {
        self::standIn($bundle);
        $config = app(DocumentConfigFactory::class)->make($key, documentSettings($key), $onRouteError);

        return (new UirEmitter)->emit(app(DocumentGenerator::class)->generate($config, app(TypeEngine::class))->document);
    }

    /** Puts the stand-ins in the places of the extensions that find these facts. */
    public static function standIn(FactsBundle $bundle): void
    {
        // Once for an application, however many bundles it is given.
        if (! app()->bound(BundledOmissions::class)) {
            app()->singleton(BundledOmissions::class);
            Docuccino::extend(BundledOmissions::class);
        }
        app()->instance(SignedRouteParametersExtension::class, new BundledParametersExtension($bundle));
        app()->instance(JsonApiPaginateParametersExtension::class, new BundledPaginationExtension($bundle));
        app()->instance(SecurityExtension::class, new BundledSecurityExtension($bundle));
        foreach ([AttributeSecurityExtension::class, PassportSecurityExtension::class, PermissionExtension::class, SanctumAbilitiesExtension::class, SanctumSecurityExtension::class] as $extension) {
            app()->instance($extension, new BundledSecurityExtension);
        }
        app()->instance(AttributeOverridesExtension::class, new BundledOverridesExtension($bundle));
    }

    /** @return array{string, list<array<string, mixed>>} */
    private static function outcome(GenerationResult $result): array
    {
        return [(new UirEmitter)->emit($result->document), diagnosticRecords($result->diagnostics)];
    }
}
