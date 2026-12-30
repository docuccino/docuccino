<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A model that writes its own body: `id` is its uuid, one column is renamed and the rest are left out.
 *
 * @property int $id
 * @property string $uuid
 * @property string $label
 * @property int $grams
 */
class Parcel extends Model
{
    public function toArray(): array
    {
        return [
            'id' => $this->uuid,
            'name' => $this->label,
            'heavy' => $this->grams > 1000,
        ];
    }
}
