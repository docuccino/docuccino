<?php

declare(strict_types=1);

namespace Docuccino\Laravel\Support;

use Docuccino\Core\Extensions\Contracts\EnvironmentDigestContributor;

/**
 * Keys the fragment cache on the application's global middleware, whose refusals every operation publishes
 * ({@see OwnMiddleware}) and which no route and no file a route records names.
 */
final class GlobalMiddlewareDigestContributor implements EnvironmentDigestContributor
{
    public function __construct(private readonly MiddlewareRegistrations $registrations) {}

    public function digest(): string
    {
        return implode("\0", ['global-middleware', ...$this->registrations->global()]);
    }
}
