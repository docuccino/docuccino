<?php

declare(strict_types=1);

namespace App\Models;

trait WritesReference
{
    public function toArray(): array
    {
        return ['reference' => $this->uuid];
    }
}
