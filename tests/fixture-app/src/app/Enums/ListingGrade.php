<?php

declare(strict_types=1);

namespace App\Enums;

use Maatwebsite\Excel\Concerns\WithTitle;

/** Names a sheet for a package this application may be installed without: the interface is not there to load. */
enum ListingGrade: string implements WithTitle
{
    case High = 'high';
    case Low = 'low';

    public function title(): string
    {
        return ucfirst($this->value);
    }
}
