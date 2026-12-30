<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Allow anonymous **or** authenticated access.
 *
 * For an operation that works without credentials and recognises them when they are sent. What is inferred, or
 * declared with `Security`, stays as the alternative.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION)]
final readonly class OptionallyAuthenticated {}
