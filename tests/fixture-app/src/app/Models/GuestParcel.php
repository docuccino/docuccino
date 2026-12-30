<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Sends the framework's form on one path and its own on the other.
 *
 * @property int $id
 * @property string $uuid
 * @property string $label
 * @property int $grams
 */
class GuestParcel extends Model
{
    public function toArray(): array
    {
        if ($this->grams === 0) {
            return ['id' => $this->uuid];
        }

        return parent::toArray();
    }
}
