<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Listing;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedInclude;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\Enums\FilterOperator;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * A query class that offers some of its entries to staff only.
 *
 * @extends QueryBuilder<Listing>
 */
final class ListingQuery extends QueryBuilder
{
    public static function forReader(bool $staff): self
    {
        return self::for(Listing::class)
            ->allowedFilters(...array_filter([
                AllowedFilter::exact('status')->ignore('any'),
                // The words of the title.
                $staff ? AllowedFilter::partial('title') : null,
                AllowedFilter::operator('views', FilterOperator::DYNAMIC),
            ]))
            ->allowedIncludes(...array_filter([
                AllowedInclude::relationship('employer'),
                $staff ? AllowedInclude::count('notesCount') : null,
            ]))
            ->allowedSorts(...array_merge(['title'], $staff ? ['views', AllowedSort::field('created', 'created_at')] : []))
            ->defaultSort('title');
    }
}
