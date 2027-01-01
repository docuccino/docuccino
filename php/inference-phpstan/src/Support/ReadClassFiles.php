<?php

declare(strict_types=1);

namespace Docuccino\Inference\PhpStan\Support;

use Docuccino\Core\Extensions\Schema\DeclarationFiles;
use Docuccino\Inference\PhpStan\Analysis\FileAnalyzer;
use Docuccino\Inference\PhpStan\Runtime\RuntimeAdapter;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\PhpDoc\Tag\MixinTag;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\Type;

/**
 * The files of the classes a body reads a member of, whatever that member gives: `$post->author->name` is
 * written in the post and in the author, and the body names neither. A resource reads its model through itself,
 * so the model its `@mixin` or `@property … $resource` names counts as read too, and a model is read with what
 * its columns are typed from.
 *
 * @internal
 */
final class ReadClassFiles
{
    private const JSON_RESOURCE = 'Illuminate\\Http\\Resources\\Json\\JsonResource';

    private const MODEL = 'Illuminate\\Database\\Eloquent\\Model';

    /** @var array<string, array<string, true>> by class */
    private array $files = [];

    /** @var array<string, array<string, true>> by class and member */
    private array $given = [];

    public function __construct(
        private readonly RuntimeAdapter $adapter,
        private readonly ProjectFilter $project,
        private readonly ConstantFiles $constants,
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
        if (! $this->adapter->reflectionProvider()->hasClass($class)) {
            return [];
        }

        $on = $this->adapter->reflectionProvider()->getClass($class);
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
        $provider = $this->adapter->reflectionProvider();
        $classes = [$class];
        $resource = $provider->hasClass($class) ? $provider->getClass($class) : null;
        if ($resource !== null && $resource->is(self::JSON_RESOURCE)) {
            $models = array_merge(...array_map(self::models(...), [$resource, ...$resource->getParents()]));
            array_push($classes, ...$models, ...array_merge(...array_map($this->related(...), $models)));
        }

        $files = [];
        foreach ($classes as $read) {
            $written = DeclarationFiles::of($read);
            if ($provider->hasClass($read) && $provider->getClass($read)->is(self::MODEL)) {
                // Its table can be named by a constant of another class.
                $written = [...$this->constants->with($written), ...$this->adapter->columnFiles($provider->getClass($read))];
            }
            array_push($files, ...$written);
        }

        return array_values(array_unique(array_filter($files, fn (string $file): bool => str_ends_with($file, '/') || $this->project->isProjectFile($file))));
    }

    /** @return list<string> the classes its relations give: `whenLoaded('author')` reads one by a string */
    private function related(string $model): array
    {
        $related = [];
        foreach ($this->adapter->reflectionProvider()->hasClass($model) ? $this->adapter->reflectionProvider()->getClass($model)->getNativeReflection()->getMethods() : [] as $method) {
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
