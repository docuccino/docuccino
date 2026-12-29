<?php

declare(strict_types=1);

namespace Docuccino\Core\Extensions\Schema;

use Docuccino\Core\Support\Fqcn;
use ReflectionEnum;

/**
 * {@see NamedTypes} for PHP classes, read by reflection. Every answer belongs to the reader it calls.
 *
 * @internal
 */
final class ReflectedTypes implements NamedTypes
{
    public function isEnum(string $name): bool
    {
        return enum_exists($name);
    }

    public function isIntBacked(string $name): bool
    {
        return enum_exists($name) && (string) (new ReflectionEnum($name))->getBackingType() === 'int';
    }

    public function enumValues(string $name): array
    {
        return EnumReflection::values($name);
    }

    public function enumNames(string $name): array
    {
        return EnumReflection::names($name);
    }

    public function enumDescriptions(string $name): array
    {
        return EnumReflection::descriptions($name);
    }

    public function enumFile(string $name): ?string
    {
        return EnumReflection::file($name);
    }

    public function declarationFiles(string $name): array
    {
        return DeclarationFiles::of($name);
    }

    public function description(string $name): array
    {
        [$schema, $diagnostics] = ClassAnnotations::describe([], $name);
        $description = $schema['description'] ?? null;

        return [is_string($description) ? $description : null, $diagnostics];
    }

    public function componentName(string $name): string
    {
        return SchemaIdentity::name($name) ?? Fqcn::short($name);
    }

    public function publishedId(string $name, string $facet = ''): string
    {
        return SchemaIdentity::publishedId($name, $facet);
    }

    public function unreadableIdentity(string $name): array
    {
        return SchemaIdentity::unreadable($name);
    }
}
