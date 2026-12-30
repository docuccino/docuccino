<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Rewrites values of the framework's form in place, as a document database's base model does.
 *
 * @property int $id
 * @property string $uuid
 * @property string $label
 * @property int $grams
 */
class DocumentParcel extends Model
{
    public function attributesToArray(): array
    {
        $attributes = parent::attributesToArray();

        foreach ($attributes as $key => $value) {
            if ($value instanceof \Stringable) {
                $attributes[$key] = (string) $value;
            }
        }

        return $attributes;
    }
}
