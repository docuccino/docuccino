<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Name the shared component an error publishes under, on the error itself or on the function that renders it.
 *
 * A client then catches a `ResourceMissing` and not an `Error404`. On the error it names what that error stands
 * for. On a function that renders errors it names the body that function answers with, which is the only way to
 * tell apart several bodies rendered from one error.
 *
 * Both are inherited, and the nearest declaration wins: the nearest class up the hierarchy, and the outermost
 * method on the render path.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class ErrorComponent
{
    /**
     * @param  string  $name  The component's name
     */
    public function __construct(
        public string $name,
    ) {}
}
