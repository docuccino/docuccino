<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Queries\ListingQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/** Lists whose filters are configured in a class of the application. */
final class ListingQueryClassController extends Controller
{
    /**
     * @return LengthAwarePaginator<int, Listing>
     */
    public function reader(Request $request): LengthAwarePaginator
    {
        return ListingQuery::forReader($request->user() !== null)->paginate(25);
    }
}
