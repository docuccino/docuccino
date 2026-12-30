<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Encodes as an array of its own, which a paginator never asks for.
 *
 * @property int $id
 * @property string $uuid
 * @property string $label
 * @property int $grams
 */
class EncodedParcel extends Model
{
    public function jsonSerialize(): array
    {
        return ['reference' => $this->uuid];
    }
}
