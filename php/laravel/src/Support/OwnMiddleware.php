<?php

declare(strict_types=1);

namespace Docuccino\Laravel\Support;

use Docuccino\Core\Extensions\Context\RouteContext;
use Docuccino\Core\Extensions\Schema\DeclarationFiles;
use Docuccino\Core\Inference\ActionAnalysis;
use Docuccino\Core\Inference\ActionRef;
use Docuccino\Core\Inference\DType\ClassT;
use Docuccino\Core\Inference\DType\LiteralT;
use Docuccino\Core\Inference\ReturnSite;
use Docuccino\Core\Inference\TypeEngine;
use ReflectionMethod;
use Throwable;

/**
 * The application's own middleware a request to a route goes through, the global stack's and then the
 * route's, each `handle()` read by the engine as an action is. What one refuses with is possible on every
 * route behind it: the condition it refuses under is not weighed. A package's middleware is its
 * integration's to describe.
 */
final readonly class OwnMiddleware
{
    public function __construct(
        private MiddlewareClasses $classes,
        private MiddlewareRegistrations $registrations,
    ) {}

    /** @return array<string, ActionAnalysis> by class, in the order a request meets them */
    public function read(RouteContext $context): array
    {
        $read = [];
        foreach ($this->handles($context->route->middleware, $context) as $class => $handle) {
            $read[$class] = $context->engine->analyzeAction($handle);
            $context->recordDependencyFiles([...DeclarationFiles::of($class), ...$read[$class]->dependencyFiles]);
        }

        return $read;
    }

    /**
     * Has the engine read them before a build forks: its workers inherit the answers, where each would
     * otherwise read every middleware again.
     *
     * @param  list<string>  $middleware
     */
    public function prepare(TypeEngine $engine, array $middleware): void
    {
        try {
            foreach ($this->handles($middleware) as $handle) {
                $engine->analyzeAction($handle);
            }
        } catch (Throwable) {
            // A class PHP cannot load is reported by the route it is on.
        }
    }

    /**
     * @param  list<string>  $route
     * @return array<string, ActionRef> by class
     */
    private function handles(array $route, ?RouteContext $context = null): array
    {
        $handles = [];
        foreach ([...$this->registrations->global(), ...$route] as $middleware) {
            $class = MiddlewareName::name(MiddlewareName::normalize($this->classes->resolve($context, $middleware)));
            $handle = isset($handles[$class]) || ! method_exists($class, 'handle') ? null : new ReflectionMethod($class, 'handle');
            $file = $handle?->getFileName();
            if ($handle === null || ! is_string($file) || str_contains(str_replace('\\', '/', $file), '/vendor/')) {
                continue;
            }

            $declaring = $handle->getDeclaringClass();
            $handles[$class] = new ActionRef((string) $declaring->getFileName(), $declaring->getName(), 'handle', (int) $handle->getStartLine());
        }

        return $handles;
    }

    /**
     * The answers they give instead of passing the request on: those whose status the code states and which
     * is no success. Any other return may be the action's own response, handed back.
     *
     * @return list<ReturnSite>
     */
    public function refusals(RouteContext $context): array
    {
        return array_values(array_filter(
            array_merge(...array_values(array_map(static fn (ActionAnalysis $read): array => $read->returns, $this->read($context)))),
            static function (ReturnSite $return): bool {
                $status = $return->type instanceof ClassT && FrameworkClasses::isResponse($return->type->fqcn) ? $return->type->typeArgs[1] ?? null : null;

                return $status instanceof LiteralT && is_int($status->value) && $status->value >= 300;
            },
        ));
    }
}
