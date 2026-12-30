<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\AuthorData;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Contracts\Pagination\CursorPaginator as CursorPaginatorContract;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as LengthAwarePaginatorContract;
use Illuminate\Contracts\Pagination\Paginator as PaginatorContract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * List endpoints that return Laravel's paginator itself rather than a resource collection of it, in the
 * forms an application writes one: typed and untyped, by the class and by its contract, inside a JSON
 * response, beside other members, and mapped through a closure.
 */
class BarePageController extends Controller
{
    public function lengthAware()
    {
        return User::query()->paginate(15);
    }

    public function typed(): LengthAwarePaginator
    {
        return User::query()->paginate(15);
    }

    /** @return LengthAwarePaginator<int, User> */
    public function documented(): LengthAwarePaginator
    {
        return User::query()->paginate(15);
    }

    /** @return LengthAwarePaginator<User> */
    public function documentedByItem(): LengthAwarePaginator
    {
        return User::query()->paginate(15);
    }

    public function contract(): LengthAwarePaginatorContract
    {
        return User::query()->paginate(15);
    }

    public function simple()
    {
        return User::query()->simplePaginate(15);
    }

    public function simpleContract(): PaginatorContract
    {
        return User::query()->simplePaginate(15);
    }

    /** The contract is wider than the page: this one is counted. */
    public function countedContract(): PaginatorContract
    {
        return User::query()->paginate(15);
    }

    public function cursor()
    {
        return User::query()->cursorPaginate(15);
    }

    public function cursorContract(): CursorPaginatorContract
    {
        return User::query()->cursorPaginate(15);
    }

    public function encoded(): JsonResponse
    {
        return response()->json(User::query()->paginate(15));
    }

    public function nested(): JsonResponse
    {
        return response()->json(['users' => User::query()->paginate(15), 'archived' => false]);
    }

    public function appended(): LengthAwarePaginator
    {
        return User::query()->paginate(15)->withQueryString();
    }

    public function mapped()
    {
        return User::query()->paginate(15)->through(fn (User $user): array => ['id' => $user->id, 'label' => $user->name]);
    }

    public function ofData()
    {
        return User::query()->paginate(15)->through(fn (User $user): AuthorData => new AuthorData($user->name, $user->email));
    }

    public function ofResources()
    {
        return User::query()->paginate(15)->through(fn (User $user): UserResource => new UserResource($user));
    }

    public function queried(Request $request)
    {
        return QueryBuilder::for(User::class)->allowedSorts('name')->paginate($request->integer('per_page', 25));
    }

    public function collected()
    {
        return AuthorData::collect(User::query()->paginate(15));
    }
}
