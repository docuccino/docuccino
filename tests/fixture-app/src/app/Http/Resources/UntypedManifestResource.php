<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * A resource that does not say what model it is written around.
 */
class UntypedManifestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'stops' => $this->whenLoaded('stops', fn (Collection $stops): array => $stops->pluck('name')->all()),
            'depot' => $this->whenLoaded('depot', fn (): string => 'north'),
            'depot_resource' => new DepotResource($this->whenLoaded('depot')),
            // What is loaded is handed to `value()`, which gives the null it was passed.
            'exists' => $this->whenExistsLoaded('stops', null, false),
        ];
    }
}
