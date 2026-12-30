<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Adds a key to the body its parent class writes.
 *
 * @property int $id
 * @property string $uuid
 * @property string $label
 * @property int $grams
 */
class InsuredParcel extends Parcel
{
    public function toArray(): array
    {
        return [...parent::toArray(), 'insured' => true];
    }
}
