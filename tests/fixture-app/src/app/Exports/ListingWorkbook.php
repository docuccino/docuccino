<?php

declare(strict_types=1);

namespace App\Exports;

use Maatwebsite\Excel\Events\Event;

/** Written for a package this application may be installed without: its parent is not there to load. */
final class ListingWorkbook extends Event
{
    public function getConcernable(): object
    {
        return $this;
    }

    public function getDelegate(): object
    {
        return $this;
    }
}
