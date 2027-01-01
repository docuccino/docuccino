<?php

declare(strict_types=1);

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\Castable;

/**
 * A value that names its own caster.
 */
final class Length implements Castable
{
    /** @param  array<string, mixed>  $arguments */
    public static function castUsing(array $arguments): LengthCast
    {
        return new LengthCast;
    }
}
