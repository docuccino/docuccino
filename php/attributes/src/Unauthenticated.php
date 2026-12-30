<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Clear the inferred security requirement.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION)]
final readonly class Unauthenticated {}
