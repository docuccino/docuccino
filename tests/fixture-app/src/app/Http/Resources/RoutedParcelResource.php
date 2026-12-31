<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\RoutedParcel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RoutedParcel
 */
class RoutedParcelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = ['id' => 1, 'courier' => 'none', 'internal' => true];
        array_pop($data);

        return $data;
    }
}
