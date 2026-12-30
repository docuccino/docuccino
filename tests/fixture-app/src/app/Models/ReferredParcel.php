<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Takes its body from a trait.
 *
 * @property int $id
 * @property string $uuid
 * @property string $label
 * @property int $grams
 */
class ReferredParcel extends Model
{
    use WritesReference;
}
