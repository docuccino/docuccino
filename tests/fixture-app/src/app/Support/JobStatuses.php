<?php

declare(strict_types=1);

namespace App\Support;

/** Statuses named after what a job is doing, each written as one of {@see SentStatuses}. */
final class JobStatuses
{
    use NamesRefusals;

    public const int QUEUED = SentStatuses::ACCEPTED;
}
