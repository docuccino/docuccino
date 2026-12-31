<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Manifest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;

/**
 * A resource with a helper of its own, and the framework's called on the parent.
 *
 * @property Manifest $resource
 */
class SealedManifestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            // Its own whenLoaded(), and a resource around what that gives.
            'raw' => $this->whenLoaded('depot'),
            'depot' => new DepotResource($this->whenLoaded('depot')),
            'exists' => $this->whenExistsLoaded('parcels'),
            // The framework's, whatever the resource has of its own.
            'plain' => parent::whenLoaded('depot'),
            'counted' => self::whenCounted('parcels'),
            'chosen' => self::when($request->boolean('full'), 'yes'),
            // Any callable is called here, and only here.
            'upper' => $this->transform($this->resource->code, 'strtoupper'),
            'formatted' => $this->transform($this->resource->code, [$this, 'lengthOf']),
            'called_default' => $this->transform($this->resource->note, 'strlen', 'time'),
            'named' => $this->when($request->boolean('full'), 'strtoupper', 'none'),
            'never' => $this->whenCounted('parcels', 'strlen'),
        ];
    }

    public function lengthOf(string $code): int
    {
        return strlen($code);
    }

    protected function whenLoaded($relationship, $value = null, $default = new MissingValue)
    {
        return $this->resource->id > 0 ? parent::whenLoaded($relationship, ...array_slice(func_get_args(), 1)) : $default;
    }

    public function whenExistsLoaded($relationship, $value = null, $default = false): bool
    {
        return parent::whenExistsLoaded($relationship, $value, false) === true;
    }
}
