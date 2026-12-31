<?php

declare(strict_types=1);

namespace Docuccino\Inference\PhpStan\Support;

use Docuccino\Core\Extensions\Schema\DeclarationFiles;
use PHPStan\PhpDoc\Tag\MixinTag;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Type;

/**
 * The files of the classes a body reads a member of, whatever that member gives: `$post->author->name` is
 * written in the post and in the author, and the body names neither. A resource reads its model through itself,
 * so the model its `@mixin` or `@property … $resource` names counts as read too.
 *
 * @internal
 */
final class ReadClassFiles
{
    private const JSON_RESOURCE = 'Illuminate\\Http\\Resources\\Json\\JsonResource';

    /** @var array<string, list<string>> */
    private array $files = [];

    public function __construct(
        private readonly ReflectionProvider $reflection,
        private readonly ProjectFilter $project,
    ) {}

    /**
     * @param  list<string>  $classes
     * @return list<string>
     */
    public function of(array $classes): array
    {
        return array_merge(...array_map(fn (string $class): array => $this->files[$class] ??= $this->read($class), $classes));
    }

    /** @return list<string> */
    private function read(string $class): array
    {
        $files = DeclarationFiles::of($class);
        $resource = $this->reflection->hasClass($class) ? $this->reflection->getClass($class) : null;
        if ($resource !== null && $resource->is(self::JSON_RESOURCE)) {
            foreach ([$resource, ...$resource->getParents()] as $declaring) {
                array_push($files, ...array_merge(...array_map(DeclarationFiles::of(...), self::models($declaring))));
            }
        }

        return array_values(array_unique(array_filter($files, $this->project->isProjectFile(...))));
    }

    /** @return list<string> */
    private static function models(ClassReflection $resource): array
    {
        $types = array_map(static fn (MixinTag $mixin): Type => $mixin->getType(), $resource->getMixinTags());
        $property = $resource->getPropertyTags()['resource'] ?? null;
        if ($property !== null) {
            $types[] = $property->getReadableType();
        }
        if ($resource->hasNativeProperty('resource')) {
            $types[] = $resource->getNativeProperty('resource')->getReadableType();
        }

        return array_merge(...array_values(array_map(static fn (?Type $type): array => $type?->getObjectClassNames() ?? [], $types)));
    }
}
