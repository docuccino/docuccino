<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Encodes as the framework's form, by way of `toArray()`.
 *
 * @property int $id
 * @property string $uuid
 * @property string $label
 * @property int $grams
 */
class ForwardedParcel extends Model
{
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
