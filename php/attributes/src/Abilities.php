<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Declare required token abilities.
 *
 * All of them are needed. For a check in the operation's own code and not in middleware. A bearer token has no
 * scopes in OpenAPI, so they are published as `x-abilities` and a line of the description.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION)]
final readonly class Abilities
{
    /**
     * @var list<string>
     */
    public array $abilities;

    /**
     * @param  string  ...$abilities  The abilities the token must have
     */
    public function __construct(
        string ...$abilities,
    ) {
        $this->abilities = array_values($abilities);
    }
}
