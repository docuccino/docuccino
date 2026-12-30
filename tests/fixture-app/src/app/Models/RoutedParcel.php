<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\RouteStops;
use Illuminate\Database\Eloquent\Model;

/** Attributes worked out in a variable that is written by reference, or tested, before it is returned. */
class RoutedParcel extends Model
{
    protected $casts = ['stops' => RouteStops::class];

    public function getWeightAttribute(mixed $value)
    {
        $weight = $value;
        settype($weight, 'integer');

        return $weight;
    }

    public function getPostcodeAttribute(string $value)
    {
        $parts = null;
        preg_match('/^(\w+) (\w+)$/', $value, $parts);

        return $parts;
    }

    public function getCourierAttribute(?string $value)
    {
        $courier = $value;
        if ($courier === null) {
            return 'none';
        }

        return $courier;
    }

    public function getHubsAttribute(string $value)
    {
        $hubs = [];
        array_push($hubs, $value, 'central');
        sort($hubs);

        return $hubs;
    }
}
