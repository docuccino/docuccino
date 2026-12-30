<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Takes a trait that edits the framework's form in a local.
 *
 * @property int $id
 * @property string $uuid
 * @property string $label
 * @property int $grams
 */
class TranslatedParcel extends Model
{
    use AddsTranslations;

    /** @var list<string> */
    public array $translatedAttributes = ['label', 'summary'];
}
