<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Encodes as a bare string, though a paginator still sends what `toArray()` returns.
 *
 * @property int $id
 * @property string $uuid
 * @property string $label
 * @property int $grams
 */
class NumberedParcel extends Model
{
    public function jsonSerialize(): mixed
    {
        return $this->uuid;
    }
}
