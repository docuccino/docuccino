<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\ListedColumns;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Spatie\QueryBuilder\QueryBuilder;

/** A sort written as a constant of another class. */
final class ConstantSortController extends Controller
{
    /**
     * @return LengthAwarePaginator<int, Product>
     */
    public function index(): LengthAwarePaginator
    {
        return QueryBuilder::for(Product::class)->allowedSorts([ListedColumns::NEWEST])->paginate();
    }
}
