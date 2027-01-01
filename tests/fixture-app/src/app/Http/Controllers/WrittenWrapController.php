<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\AuthorData;
use App\Support\EnvelopeKeys;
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

    public function namedKey(): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->wrap(EnvelopeKeys::AUTHOR);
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

    public function chosen(Request $request): AuthorData
    {
        $author = AuthorData::from(['name' => 'a', 'email' => 'a@example.com']);

        return $request->boolean('short') ? $author->wrap('a') : $author->wrap('author');
    }

    public function sometimes(Request $request): AuthorData
    {
        $author = AuthorData::from(['name' => 'a', 'email' => 'a@example.com']);

        return $request->boolean('bare') ? $author->withoutWrapping() : $author->wrap('author');
    }

    public function assigned(Request $request): AuthorData
    {
        $author = AuthorData::from(['name' => 'a', 'email' => 'a@example.com']);
        if ($request->boolean('bare')) {
            $author = $author->withoutWrapping();
        } else {
            $author = $author->wrap('author');
        }

        return $author;
    }

    public function accepted(): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->wrap('author')->withResponseStatus(202);
    }

    public function withMembers(): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])
            ->additional(['articles' => 3, 'role' => 'author'])
            ->wrap('author')
            ->additional(['role' => 'editor', 'editors' => AuthorData::collect([['name' => 'b', 'email' => 'b@example.com']])]);
    }

    public function withMembersOnOnePath(Request $request): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])
            ->additional(['role' => 'author', 'articles' => 3])
            ->additional($request->boolean('chief') ? ['role' => 'editor', 'desk' => 'news'] : []);
    }

    public function withFewerMembers(Request $request): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])
            ->only(...$request->array('fields'))
            ->wrap('author');
    }

    public function computed(Request $request): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->wrap($request->string('key')->value());
    }
}
