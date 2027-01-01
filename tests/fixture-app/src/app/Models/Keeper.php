<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who a crate is with, and one relation further on.
 *
 * @property string $name
 */
class Keeper extends Model
{
    /** @return BelongsTo<Guild, $this> */
    public function guild(): BelongsTo
    {
        return $this->belongsTo(Guild::class);
    }

    public function marks(): Marks
    {
        return new Marks;
    }
}
