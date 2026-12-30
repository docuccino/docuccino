<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Shipment;
use Illuminate\Support\Facades\DB;

/**
 * Stores a shipment and what goes with it in one transaction, the way an action class is written.
 */
final class OpenShipment
{
    /**
     * @param  array<string, mixed>  $fields
     */
    public function __invoke(array $fields): Shipment
    {
        return DB::transaction(function () use ($fields) {
            $shipment = new Shipment($fields);
            abort_if($shipment->depot_id === '', 409);

            $shipment->save();
            $shipment->forceFill(['status' => 'open'])->save();

            return $shipment;
        });
    }

    public function find(int $id): Shipment
    {
        return Shipment::query()->findOrFail($id);
    }

    public function close(Shipment $shipment): Shipment
    {
        $shipment->update(['status' => 'closed']);

        return $shipment;
    }
}
