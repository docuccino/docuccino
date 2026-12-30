<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\AuthorData;
use App\Data\CreatedThingData;
use App\Data\RenewedThingData;
use App\Data\TracedThingData;
use App\Support\SentStatuses;
use Illuminate\Http\Request;
use Spatie\LaravelData\DataCollection;

/** Actions that choose the status of the Data object they return. */
final class WrittenStatusController extends Controller
{
    public function literal(): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->withResponseStatus(202);
    }

    public function constant(): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->withResponseStatus(SentStatuses::ACCEPTED);
    }

    public function last(): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->withResponseStatus(201)->withResponseStatus(202);
    }

    public function beforeOthers(): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->withResponseStatus(202)->wrap('author')->except('email');
    }

    /**
     * @return DataCollection<int, AuthorData>
     */
    public function collection(): DataCollection
    {
        return AuthorData::collect([['name' => 'a', 'email' => 'a@example.com']], DataCollection::class)->withResponseStatus(202);
    }

    public function overridden(): CreatedThingData
    {
        return CreatedThingData::from(['id' => 'a'])->withResponseStatus(202);
    }

    public function ownMethod(): TracedThingData
    {
        return TracedThingData::from(['id' => 'a'])->withResponseStatus(202);
    }

    public function replaced(): RenewedThingData
    {
        return RenewedThingData::from(['id' => 'a'])->withResponseStatus(202)->renewed();
    }

    public function computed(Request $request): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->withResponseStatus($request->integer('status'));
    }

    public function oneOfTwo(Request $request): AuthorData
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->withResponseStatus($request->boolean('later') ? 202 : 200);
    }

    public function onOnePath(Request $request): AuthorData
    {
        $author = AuthorData::from(['name' => 'a', 'email' => 'a@example.com']);

        return $request->boolean('later') ? $author->withResponseStatus(202) : $author;
    }
}
