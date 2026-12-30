<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Adds to the framework's form, one of its keys over a column.
 *
 * @property int $id
 * @property string $uuid
 * @property string $label
 * @property int $grams
 */
class TaggedParcel extends Model
{
    public function toArray(): array
    {
        return [...parent::toArray(), 'id' => $this->uuid, 'tag' => 'P-'.$this->grams];
    }
}
