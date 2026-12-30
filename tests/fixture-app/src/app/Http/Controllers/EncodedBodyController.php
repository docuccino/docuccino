<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\AuthorData;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\LaravelData\DataCollection;

/** Actions that hand an object with an envelope of its own to a JSON response, which only encodes it. */
class EncodedBodyController extends Controller
{
    public function data(): JsonResponse
    {
        return response()->json(AuthorData::from(['name' => 'a', 'email' => 'a@example.com']));
    }

    public function dataWithStatus(): JsonResponse
    {
        return response()->json(AuthorData::from(['name' => 'a', 'email' => 'a@example.com']), 201);
    }

    public function constructed(): JsonResponse
    {
        return new JsonResponse(AuthorData::from(['name' => 'a', 'email' => 'a@example.com']), 202);
    }

    public function dataCollection(): JsonResponse
    {
        return response()->json(AuthorData::collect([['name' => 'a', 'email' => 'a@example.com']], DataCollection::class));
    }

    public function resource(string $id): JsonResponse
    {
        return response()->json(new UserResource(User::query()->findOrFail($id)));
    }

    public function replaced(string $id): JsonResponse
    {
        return (new UserResource(User::query()->findOrFail($id)))->response()->setData(AuthorData::from(['name' => 'a', 'email' => 'a@example.com']));
    }

    /** A Data object sent as it sends itself, by calling what the framework would. */
    public function selfSent(Request $request): JsonResponse
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->toResponse($request);
    }

    public function selfSentWithStatus(Request $request): JsonResponse
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->toResponse($request)->setStatusCode(202);
    }

    public function selfSentThroughVariable(Request $request): JsonResponse
    {
        $response = AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->toResponse($request);
        $response->setStatusCode(202);

        return $response;
    }

    public function selfSentThroughHelper(Request $request): JsonResponse
    {
        return $this->send(AuthorData::from(['name' => 'a', 'email' => 'a@example.com']), $request);
    }

    public function selfSentWithHeader(Request $request): JsonResponse
    {
        return AuthorData::from(['name' => 'a', 'email' => 'a@example.com'])->toResponse($request)->header('X-A', 'b');
    }

    public function selfSentCollection(Request $request): JsonResponse
    {
        return AuthorData::collect([['name' => 'a', 'email' => 'a@example.com']], DataCollection::class)->toResponse($request);
    }

    public function selfSentResource(Request $request, string $id): JsonResponse
    {
        return (new UserResource(User::query()->findOrFail($id)))->toResponse($request);
    }

    public function selfSentResourceWithStatus(Request $request, string $id): JsonResponse
    {
        return (new UserResource(User::query()->findOrFail($id)))->toResponse($request)->setStatusCode(202);
    }

    public function encodedThroughVariable(): JsonResponse
    {
        $response = response()->json(AuthorData::from(['name' => 'a', 'email' => 'a@example.com']));

        return $response->setStatusCode(202);
    }

    public function encodedThroughHelper(): JsonResponse
    {
        return $this->encode(AuthorData::from(['name' => 'a', 'email' => 'a@example.com']));
    }

    private function send(AuthorData $data, Request $request): JsonResponse
    {
        return $data->toResponse($request);
    }

    private function encode(AuthorData $data): JsonResponse
    {
        return response()->json($data);
    }

    public function unreadStatus(Request $request, string $id): JsonResponse
    {
        return (new UserResource(User::query()->findOrFail($id)))->response()->setStatusCode($request->integer('status'));
    }
}
