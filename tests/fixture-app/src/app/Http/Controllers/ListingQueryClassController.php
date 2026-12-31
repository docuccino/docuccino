<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ListingGrade;
use App\Exports\ListingWorkbook;
use App\Models\Listing;
use App\Queries\ListingList;
use App\Queries\ListingQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Events\Event;
use Modules\Billing\InvoiceFilters;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/** Lists whose filters are configured in a class of the application. */
final class ListingQueryClassController extends Controller
{
    public function __construct(private readonly ?ListingWorkbook $workbook = null) {}

    /**
     * @return LengthAwarePaginator<int, Listing>
     */
    public function reader(Request $request): LengthAwarePaginator
    {
        return ListingQuery::forReader($request->user() !== null)->paginate(25);
    }

    /**
     * @return LengthAwarePaginator<int, Listing>
     */
    public function injected(Request $request, ListingList $listings): LengthAwarePaginator
    {
        return $listings->page($request);
    }

    /**
     * @return LengthAwarePaginator<int, Listing>
     */
    public function built(Request $request): LengthAwarePaginator
    {
        return (new ListingList($request))->page($request);
    }

    /**
     * Beside a class of a package that is not installed here.
     *
     * @return LengthAwarePaginator<int, Listing>
     */
    public function exported(Request $request): LengthAwarePaginator
    {
        $query = QueryBuilder::for(Listing::class, $request)->allowedFilters(AllowedFilter::exact('status'));
        if (class_exists(Event::class)) {
            event(new ListingWorkbook($query));
        }

        return $query->allowedSorts('title')->allowedIncludes('employer')->paginate($request->integer('per_page', 25));
    }

    /**
     * With a property of that class read first.
     *
     * @return LengthAwarePaginator<int, Listing>
     */
    public function named(Request $request): LengthAwarePaginator
    {
        $name = $this->workbook?->name;

        return QueryBuilder::for(Listing::class, $request)
            ->allowedFilters(AllowedFilter::exact('status'))
            ->allowedSorts('title')
            ->allowedIncludes('employer')
            ->paginate($request->integer('per_page', 25))
            ->appends('workbook', $name);
    }

    /**
     * With the page size asked of it.
     *
     * @return LengthAwarePaginator<int, Listing>
     */
    public function sized(ListingWorkbook $workbook): LengthAwarePaginator
    {
        $size = $workbook->integer('per_page');

        return QueryBuilder::for(Listing::class)
            ->allowedFilters(AllowedFilter::exact('status'))
            ->allowedSorts('title')
            ->allowedIncludes('employer')
            ->paginate($size);
    }

    /**
     * With a filter of an enum that is not there to load.
     *
     * @return LengthAwarePaginator<int, Listing>
     */
    public function graded(): LengthAwarePaginator
    {
        return QueryBuilder::for(Listing::class)
            ->allowedFilters('title', InvoiceFilters::enum('views', ListingGrade::class), AllowedFilter::exact('id'))
            ->paginate();
    }
}
