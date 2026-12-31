<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A model whose relation does not say what it gives. Only ever reflected — never queried.
 *
 * @property int $id
 */
class Crate extends Model
{
    public function keeper()
    {
        return $this->belongsTo(Keeper::class);
    }
}
