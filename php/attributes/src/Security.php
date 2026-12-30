<?php

declare(strict_types=1);

// Generated from attributes/catalogue.yaml by `composer sync-attributes`.

namespace Docuccino\Attributes;

use Attribute;

/**
 * Declare a security requirement (repeatable OR-list).
 *
 * For a requirement the middleware does not show, such as a check in the operation's own code. Each one is an
 * alternative, and any of them is enough. All the scopes of one are needed.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::IS_REPEATABLE)]
final readonly class Security
{
    /**
     * @var list<string>
     */
    public array $scopes;

    /**
     * @param  string  $scheme  The security scheme's name, from `security.schemes` in `docuccino.yaml` or an integration
     * @param  array<array-key, string>  $scopes  The scopes needed, all of them
     */
    public function __construct(
        public string $scheme,
        array $scopes = [],
    ) {
        $this->scopes = array_values($scopes);
    }
}
