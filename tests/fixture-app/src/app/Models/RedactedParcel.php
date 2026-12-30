<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Sends a body of its own on each path, one of them a selection nothing here lists.
 *
 * @property int $id
 * @property string $uuid
 * @property string $label
 * @property int $grams
 */
class RedactedParcel extends Model
{
    /** @var list<string> */
    protected $fillable = ['label'];

    public function toArray(): array
    {
        if ($this->grams === 0) {
            return ['id' => $this->uuid];
        }

        return $this->only($this->getFillable());
    }
}
