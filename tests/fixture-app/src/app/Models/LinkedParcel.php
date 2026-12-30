<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Adds a key when it is encoded, which a paginator and a relation leave out.
 *
 * @property int $id
 * @property string $uuid
 * @property string $label
 * @property int $grams
 */
class LinkedParcel extends Model
{
    public function jsonSerialize(): array
    {
        return [...parent::jsonSerialize(), 'link' => '/parcels/'.$this->uuid];
    }
}
