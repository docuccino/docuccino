<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Crate;
use App\Models\Keeper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a crate's keeper is called, and the guild behind the keeper, neither of which the crate names.
 *
 * @mixin Crate
 */
class CrateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'keeper' => $this->whenLoaded('keeper', fn (Keeper $keeper) => $keeper->name),
            'guild' => $this->whenLoaded('keeper', fn (Keeper $keeper) => $keeper->guild->title),
        ];
    }
}
