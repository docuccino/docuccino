<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Writes its attributes, which the framework still puts the loaded relation over.
 *
 * @property int $id
 * @property string $uuid
 * @property string $label
 * @property int $grams
 */
class LoadedParcel extends Model
{
    /** @var list<string> */
    protected $with = ['contents'];

    /** @return BelongsTo<Parcel, $this> */
    public function contents(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function attributesToArray(): array
    {
        return ['reference' => $this->uuid, 'contents' => $this->label];
    }
}
