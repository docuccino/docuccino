<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Adds to the framework's form with `array_merge()`.
 *
 * @property int $id
 * @property string $uuid
 * @property string $label
 * @property int $grams
 */
class MergedParcel extends Model
{
    public function toArray(): array
    {
        return array_merge(parent::toArray(), ['id' => $this->uuid]);
    }
}
