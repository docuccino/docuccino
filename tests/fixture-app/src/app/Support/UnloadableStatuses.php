<?php

declare(strict_types=1);

namespace App\Support;

use Uninstalled\Statuses;

/** Extends a package's class the application does not have installed. */
final class UnloadableStatuses extends Statuses
{
    public const int NONE = 204;
}
