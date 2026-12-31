<?php

declare(strict_types=1);

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A comma-separated column as the list of stops on a route, each trimmed in place.
 *
 * @implements CastsAttributes<list<array{name: string, position: int}>, string>
 */
class RouteStops implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        $stops = explode(',', (string) $value);
        foreach ($stops as $position => &$stop) {
            $stop = ['name' => trim($stop), 'position' => $position];
        }
        unset($stop);

        return $stops;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return implode(',', array_column($value, 'name'));
    }
}
