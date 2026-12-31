<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\Length;
use App\Casts\Weight;
use Illuminate\Database\Eloquent\Model;

/**
 * The casts of what is measured, written once for every model that is.
 */
abstract class Measured extends Model
{
    protected $table = Tables::MEASURES;

    protected $casts = [
        'weight' => Weight::class,
        'length' => Length::class,
    ];
}
