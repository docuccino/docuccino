<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Depot;
use App\Models\Manifest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Every conditional helper a resource has, as Laravel's documentation writes them.
 *
 * @mixin Manifest
 */
class ManifestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            // A resource around a relation.
            'depot' => new DepotResource($this->whenLoaded('depot')),
            'depot_made' => DepotResource::make($this->whenLoaded('depot')),
            'depots' => DepotResource::collection($this->whenLoaded('couriers')),
            'depot_or_none' => new DepotResource($this->whenLoaded('depot', default: null)),
            'depot_read' => new DepotResource($this->depot),
            // A relation as it is, and what a callback makes of it.
            'loaded' => $this->whenLoaded('depot'),
            'loaded_any' => $this->whenLoaded('subject'),
            'loaded_list' => $this->whenLoaded('parcels'),
            'depot_name' => $this->whenLoaded('depot', fn (Depot $depot): string => $depot->name),
            'parcel_weight' => $this->whenLoaded('parcels', fn (): int => $this->parcels->sum('grams')),
            'depot_label' => $this->whenLoaded('depot', fn (Depot $depot): string => $depot->name, 'none'),
            // Aggregates.
            'parcels_count' => $this->whenCounted('parcels'),
            'parcels_text' => $this->whenCounted('parcels', fn (int $count): string => $count.' parcels'),
            'parcels_or_zero' => $this->whenCounted('parcels', null, 0),
            'grams' => $this->whenAggregated('parcels', 'grams', 'sum'),
            'heavy' => $this->whenAggregated('parcels', 'id', 'count'),
            'has_parcels' => $this->whenExistsLoaded('parcels'),
            // Attributes.
            'code' => $this->whenHas('code'),
            'code_upper' => $this->whenHas('code', fn (string $code): string => strtoupper($code)),
            'note' => $this->whenNotNull($this->note),
            'empty_note' => $this->whenNull($this->note),
            'appended' => $this->whenAppended('note'),
            'noted' => $this->transform($this->note, fn (string $note): string => trim($note)),
            // Conditions.
            'full' => $this->when($request->boolean('full'), 'yes'),
            'full_or' => $this->when($request->boolean('full'), 'yes', 'no'),
            'unread' => $this->when($request->boolean('full'), $request->input('anything')),
            'brief' => $this->unless($request->boolean('full'), fn (): string => 'yes'),
            // The pivot of a many-to-many.
            'expires_at' => $this->whenPivotLoaded('courier_manifest', fn (): string => 'soon'),
            'role' => $this->whenPivotLoadedAs('assignment', 'courier_manifest', fn (): string => 'driver'),
            'nested' => ['depot' => new DepotResource($this->whenLoaded('depot'))],
            $this->merge(fn (): array => ['always' => 1]),
            $this->mergeWhen($request->boolean('full'), fn (): array => ['sometimes' => 1]),
            $this->mergeWhen($request->boolean('full'), ['shared' => 1, 'either' => 1], ['shared' => 'none']),
        ];
    }
}
