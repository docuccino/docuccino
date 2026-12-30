<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Remove a property of a Data class from the request body only.
 *
 * For a field a client should not send, such as one the server fills in. On a field of any other type it has no
 * effect.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class HiddenFromRequest {}
