<?php

declare(strict_types=1);

namespace App\Models;

/** Puts each translated attribute over the framework's own, as a translation package's trait does. */
trait AddsTranslations
{
    public function attributesToArray(): array
    {
        $attributes = parent::attributesToArray();

        if ($this->relationLoaded('withoutTranslations')) {
            return $attributes;
        }

        foreach ($this->translatedAttributes as $field) {
            $attributes[$field] = $this->getAttributeValue('label').' ('.$field.')';
        }

        return $attributes;
    }
}
