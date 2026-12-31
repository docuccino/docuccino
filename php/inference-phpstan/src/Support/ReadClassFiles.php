<?php

declare(strict_types=1);

namespace Docuccino\Inference\PhpStan\Support;

use Docuccino\Core\Extensions\Schema\DeclarationFiles;
use Docuccino\Inference\PhpStan\Analysis\FileAnalyzer;
use PHPStan\Analyser\OutOfClassScope;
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

    /** @var array<string, array<string, true>> by class */
    private array $files = [];

    /** @var array<string, array<string, true>> by class and member */
    private array $given = [];

    public function __construct(
        private readonly ReflectionProvider $reflection,
        private readonly ProjectFilter $project,
    ) {}

    /**
     * @param  array<string, array<string, true>>  $read  class → its members read, as {@see FileAnalyzer::classesRead()} names them
     * @return list<string>
     */
    public function of(array $read): array
    {
        $files = [];
        foreach ($read as $class => $members) {
            $files += $this->ofClass($class);
            // A framework's class can declare none of the application's.
            if ($this->files[$class] === []) {
                continue;
            }
            foreach ($members as $member => $_) {
                $files += $this->given[$class.'->'.$member] ??= array_merge([], ...array_map($this->ofClass(...), $this->declared($class, $member)));
            }
        }

        return array_keys($files);
    }

    /** @return array<string, true> */
    private function ofClass(string $class): array
    {
        return $this->files[$class] ??= array_fill_keys($this->read($class), true);
    }

    /**
     * The classes a member is declared to give.
     *
     * @return list<string>
     */
    private function declared(string $class, string $member): array
    {
        if (! $this->reflection->hasClass($class)) {
            return [];
        }

        $on = $this->reflection->getClass($class);
        $method = rtrim($member, '()');

        // A method the framework answers for, a scope or a query's, gives the model it is called on.
        return match (true) {
            $method !== $member => $on->hasNativeMethod($method) ? $on->getNativeMethod($method)->getVariants()[0]->getReturnType()->getReferencedClasses() : [],
            $on->hasProperty($member) => $on->getProperty($member, new OutOfClassScope)->getReadableType()->getReferencedClasses(),
            default => [],
        };
    }

    /** @return list<string> */
    private function read(string $class): array
    {
        $files = DeclarationFiles::of($class);
        $resource = $this->reflection->hasClass($class) ? $this->reflection->getClass($class) : null;
        if ($resource !== null && $resource->is(self::JSON_RESOURCE)) {
            foreach ([$resource, ...$resource->getParents()] as $declaring) {
                foreach (self::models($declaring) as $model) {
                    array_push($files, ...array_merge(...array_map(DeclarationFiles::of(...), [$model, ...$this->related($model)])));
                }
            }
        }

        return array_values(array_unique(array_filter($files, $this->project->isProjectFile(...))));
    }

    /** @return list<string> the classes its relations give: `whenLoaded('author')` reads one by a string */
    private function related(string $model): array
    {
        $related = [];
        foreach ($this->reflection->hasClass($model) ? $this->reflection->getClass($model)->getNativeReflection()->getMethods() : [] as $method) {
            if ($this->project->isProjectFile((string) $method->getFileName())) {
                array_push($related, ...$this->declared($model, $method->getName().'()'));
            }
        }

        return $related;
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
