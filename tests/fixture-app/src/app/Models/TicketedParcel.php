<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Adds a key to the framework's form on one of its paths.
 *
 * @property int $id
 * @property string $uuid
 * @property string $label
 * @property int $grams
 */
class TicketedParcel extends Model
{
    public function toArray(): array
    {
        if ($this->grams === 0) {
            return parent::toArray();
        }

        return [...parent::toArray(), 'ticket' => $this->label];
    }
}
