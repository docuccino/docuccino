<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\OpenShipment;
use App\Contracts\ImportsShipments;
use App\Http\Resources\ShipmentResource;
use App\Models\Depot;
use App\Models\Shipment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * The ways an application stores a model and answers with it. Laravel answers 201 where the request stored
 * the model and 200 where it was there already; each method is named for how it gets the one it returns.
 */
class ShipmentWriteController extends Controller
{
    // Stored here.

    public function byQuery(Request $request): ShipmentResource
    {
        return new ShipmentResource(Shipment::query()->create($request->all()));
    }

    public function byVariable(Request $request): ShipmentResource
    {
        $shipment = Shipment::create($request->all());

        return new ShipmentResource($shipment->load('depot'));
    }

    public function bySave(Request $request): ShipmentResource
    {
        $shipment = new Shipment;
        $shipment->fill($request->all())->save();

        return ShipmentResource::make($shipment);
    }

    public function byAssociation(Request $request, Depot $depot): ShipmentResource
    {
        $shipment = new Shipment($request->all());
        $shipment->depot()->associate($depot);
        $shipment->saveOrFail();

        return new ShipmentResource($shipment);
    }

    public function announced(Request $request): ShipmentResource
    {
        $shipment = Shipment::create($request->all());
        event('shipment.created', $shipment);
        Event::dispatch('shipment.created', $shipment);
        $this->note($shipment);

        return new ShipmentResource($shipment);
    }

    public function byTransaction(Request $request): JsonResponse
    {
        $shipment = DB::transaction(function () use ($request) {
            $shipment = Shipment::query()->create($request->all());
            $shipment->update(['status' => 'open']);

            return $shipment;
        });

        return (new ShipmentResource($shipment))->response()->header('Location', '/shipments/'.$shipment->id);
    }

    public function byTap(Request $request): ShipmentResource
    {
        return new ShipmentResource(tap(new Shipment($request->all()), fn (Shipment $made) => $made->save()));
    }

    public function byAction(Request $request, OpenShipment $open): ShipmentResource
    {
        return new ShipmentResource($open($request->all()));
    }

    public function byHelper(Request $request): ShipmentResource
    {
        return new ShipmentResource($this->store($request->all()));
    }

    public function byModel(Request $request): Shipment
    {
        return Shipment::create($request->all());
    }

    public function bySaveOrRefusal(Request $request): ShipmentResource
    {
        $shipment = new Shipment($request->all());
        if (! $shipment->save()) {
            abort(500);
        }

        return new ShipmentResource($shipment);
    }

    // There already.

    public function shown(Shipment $shipment): ShipmentResource
    {
        return new ShipmentResource($shipment->load('depot'));
    }

    public function updated(Request $request, Shipment $shipment): ShipmentResource
    {
        $shipment->fill($request->all())->save();

        return new ShipmentResource($shipment);
    }

    public function foundByAction(int $id, OpenShipment $shipments): ShipmentResource
    {
        return new ShipmentResource($shipments->find($id));
    }

    public function closedByAction(Shipment $shipment, OpenShipment $shipments): ShipmentResource
    {
        return new ShipmentResource($shipments->close($shipment));
    }

    public function readAgain(Request $request): ShipmentResource
    {
        return new ShipmentResource(Shipment::create($request->all())->fresh());
    }

    public function readAgainInPlace(Request $request): ShipmentResource
    {
        $shipment = Shipment::create($request->all());
        $shipment = $shipment->fresh();

        return new ShipmentResource($shipment);
    }

    public function saidToBeThere(Request $request): ShipmentResource
    {
        $shipment = Shipment::create($request->all());
        $shipment->wasRecentlyCreated = false;

        return new ShipmentResource($shipment);
    }

    public function foundOrRefused(Request $request): ShipmentResource
    {
        return new ShipmentResource(Shipment::query()->where('status', 'open')->firstOr(fn () => abort(409)));
    }

    public function none(): ShipmentResource
    {
        return new ShipmentResource(null);
    }

    public function storedBeside(Request $request, Shipment $shipment): ShipmentResource
    {
        Shipment::create($request->all());

        return new ShipmentResource($shipment);
    }

    // Either: the database, or the request, decides.

    public function firstOrCreated(Request $request): ShipmentResource
    {
        return new ShipmentResource(Shipment::query()->firstOrCreate(['status' => 'open'], $request->all()));
    }

    public function upserted(Request $request): ShipmentResource
    {
        $shipment = Shipment::query()->firstOrNew(['status' => 'open']);
        $shipment->fill($request->all())->save();

        return new ShipmentResource($shipment);
    }

    public function eitherBranch(Request $request): ShipmentResource
    {
        $open = Shipment::query()->where('status', 'open')->first();
        if ($open !== null) {
            return new ShipmentResource($open);
        }

        return new ShipmentResource(Shipment::create($request->all()));
    }

    public function previewed(Request $request): ShipmentResource
    {
        $shipment = new Shipment($request->all());
        if (! $request->boolean('preview')) {
            $shipment->save();
        }

        return new ShipmentResource($shipment);
    }

    public function previewedFirst(Request $request): ShipmentResource
    {
        $shipment = new Shipment($request->all());
        if ($request->boolean('preview')) {
            return new ShipmentResource($shipment);
        }
        $shipment->save();

        return new ShipmentResource($shipment);
    }

    public function foundOrStored(Request $request): ShipmentResource
    {
        $shipment = Shipment::query()->where('status', 'open')->firstOr(fn () => Shipment::create($request->all()));

        return new ShipmentResource($shipment);
    }

    public function foundByKeyOrStored(Request $request): ShipmentResource
    {
        return new ShipmentResource(Shipment::findOr($request->integer('id'), fn () => Shipment::create($request->all())));
    }

    public function filledIn(Request $request): ShipmentResource
    {
        $shipment = Shipment::query()->where('status', 'open')->first();
        if ($shipment === null) {
            $shipment = Shipment::create($request->all());
        }

        return new ShipmentResource($shipment);
    }

    public function reloaded(Request $request): ShipmentResource
    {
        $shipment = Shipment::create($request->all());
        $this->reload($shipment);

        return new ShipmentResource($shipment);
    }

    public function responded(Request $request): ShipmentResource
    {
        $shipment = Shipment::create($request->all());

        return $this->respond($shipment);
    }

    public function respondedOrStored(Request $request): ShipmentResource
    {
        $open = Shipment::query()->where('status', 'open')->first();

        return $open !== null ? $this->respond($open) : new ShipmentResource(Shipment::create($request->all()));
    }

    public function handedOver(Request $request, Shipment $draft): ShipmentResource
    {
        $draft->fill($request->all())->save();

        return new ShipmentResource($draft);
    }

    // Not to be known here.

    public function imported(Request $request, ImportsShipments $imports): ShipmentResource
    {
        return new ShipmentResource($imports->import($request->string('file')->value()));
    }

    private function note(Shipment $shipment): void
    {
        logger()->info('Stored', ['id' => $shipment->id]);
    }

    private function reload(Shipment &$shipment): void
    {
        $shipment = Shipment::query()->findOrFail($shipment->id);
    }

    private function respond(Shipment $shipment): ShipmentResource
    {
        $resource = ShipmentResource::class;

        return new $resource($shipment);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function store(array $fields): Shipment
    {
        return Shipment::create([...$fields, 'status' => 'new']);
    }
}
