<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Adds a key PHP reads as an integer, which `array_merge()` renumbers.
 *
 * @property int $id
 * @property string $uuid
 * @property string $label
 * @property int $grams
 */
class YearlyParcel extends Model
{
    public function toArray(): array
    {
        return array_merge(parent::toArray(), ['2024' => $this->grams]);
    }
}
