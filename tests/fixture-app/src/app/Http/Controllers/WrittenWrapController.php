<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\AuthorData;
use Illuminate\Http\Request;
use Spatie\LaravelData\DataCollection;

/** Actions that choose the envelope of the Data object they return. */
final class WrittenWrapController extends Controller
{
    public function bare(): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->withoutWrapping();
    }

    public function keyed(): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->wrap('author');
    }

    public function rewrapped(): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->withoutWrapping()->wrap('author');
    }

    public function partial(): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->wrap('author')->except('email');
    }

    /**
     * @return DataCollection<int, AuthorData>
     */
    public function collection(): DataCollection
    {
        return AuthorData::collect([['name' => 'a', 'email' => 'a@example.com']], DataCollection::class)->wrap('authors');
    }

    public function computed(Request $request): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->wrap($request->string('key')->value());
    }
}
