<?php

declare(strict_types=1);

namespace Docuccino\Inference\PhpStan\Extensions;

use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\NullType;
use PHPStan\Type\StaticType;
use PHPStan\Type\Type;

/**
 * Keeps the wrap written on a spatie Data object or collection: `->wrap('x')` and `->withoutWrapping()`
 * declare `static`, so the envelope the caller chose is gone from the type. It is added as a last type
 * argument, laravel-data's own `Wrap` holding the key or null — `UserData<Wrap<'x'>>` — for the adapter to
 * read; what an envelope looks like is its business, as with {@see DataToResponseReturnTypeExtension}.
 *
 * A call on `$this` is the class's own doing, which the adapter reads from the class, and a key that is no
 * single constant says nothing.
 *
 * @internal
 */
final class DataWrapReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    private const WRAPPABLE_DATA = 'Spatie\\LaravelData\\Contracts\\WrappableData';

    /** The trait that supplies both methods; its file is what marks a body as spatie's. */
    private const WRAPPABLE_CONCERN = 'Spatie\\LaravelData\\Concerns\\WrappableData';

    private const WRAP = 'Spatie\\LaravelData\\Support\\Wrapping\\Wrap';

    public function getClass(): string
    {
        // An FQCN string isn't provably class-string during analysis (spatie/laravel-data isn't a
        // dependency here); it resolves at runtime inside the host app.
        /** @phpstan-ignore return.type */
        return self::WRAPPABLE_DATA;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        $method = $methodReflection->getName();

        return ($method === 'wrap' || $method === 'withoutWrapping') && VendorConcern::provides(
            $methodReflection->getDeclaringClass()->getNativeReflection(),
            self::WRAPPABLE_CONCERN,
            $method,
        );
    }

    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope,
    ): ?Type {
        $subject = $scope->getType($methodCall->var);
        $classes = $subject->getObjectClassNames();
        if (count($classes) !== 1 || $subject instanceof StaticType) {
            return null;
        }

        $key = $methodReflection->getName() === 'wrap' ? self::key($methodCall, $scope) : new NullType;
        if ($key === null) {
            return null;
        }

        // The last call wins, so an earlier one's wrap comes off.
        // @phpstan-ignore phpstanApi.instanceofType (only GenericObjectType carries resolved type args)
        $arguments = $subject instanceof GenericObjectType ? array_filter(
            $subject->getTypes(),
            static fn (Type $argument): bool => $argument->getObjectClassNames() !== [self::WRAP],
        ) : [];

        return new GenericObjectType($classes[0], [...array_values($arguments), new GenericObjectType(self::WRAP, [$key])]);
    }

    private static function key(MethodCall $call, Scope $scope): ?Type
    {
        $argument = $call->getArgs()[0] ?? null;
        $keys = $argument === null || $argument->unpack ? [] : $scope->getType($argument->value)->getConstantStrings();

        return count($keys) === 1 ? $keys[0] : null;
    }
}
