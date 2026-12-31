<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Listing;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/** A query class that holds its builder instead of being one. */
final readonly class ListingList
{
    /** @var QueryBuilder<Listing> */
    private QueryBuilder $query;

    public function __construct(Request $request)
    {
        $this->query = QueryBuilder::for(Listing::class, $request)
            ->allowedFilters(AllowedFilter::exact('status'))
            ->allowedSorts('title');
    }

    /**
     * @return LengthAwarePaginator<int, Listing>
     */
    public function page(Request $request): LengthAwarePaginator
    {
        return $this->query->allowedIncludes('employer')->paginate($request->integer('per_page', 25));
    }
}
