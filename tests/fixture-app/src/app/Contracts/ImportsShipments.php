<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Shipment;

/** Bound in the container, so nothing here says which class answers. */
interface ImportsShipments
{
    public function import(string $file): Shipment;
}
