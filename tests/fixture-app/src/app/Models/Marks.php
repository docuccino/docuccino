<?php

declare(strict_types=1);

namespace App\Models;

use ArrayIterator;
use IteratorAggregate;

/**
 * What a keeper signs with, which only the keeper names.
 *
 * @implements IteratorAggregate<int, string>
 */
class Marks implements IteratorAggregate
{
    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator(['K']);
    }
}
