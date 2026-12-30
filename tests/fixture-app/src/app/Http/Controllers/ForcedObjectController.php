<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Responses\PositionsResponse;
use App\Http\Responses\QueuedResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Response as ResponseFactory;
use Symfony\Component\HttpFoundation\JsonResponse as SymfonyJsonResponse;

/**
 * JSON bodies encoded with options handed over beside the data. `JSON_FORCE_OBJECT` sends every array as an
 * object, an empty one and a list included; no other option changes what kind of value a body is.
 */
final class ForcedObjectController extends Controller
{
    public function empty(): JsonResponse
    {
        return response()->json([], 202, [], JSON_FORCE_OBJECT);
    }

    public function listed(): JsonResponse
    {
        return response()->json($this->names(), 202, [], JSON_FORCE_OBJECT);
    }

    public function tuple(): JsonResponse
    {
        return response()->json(['Ada', 7], 202, [], JSON_FORCE_OBJECT);
    }

    public function nested(): JsonResponse
    {
        return response()->json(['ids' => [], 'rows' => [['names' => $this->names()]], 'total' => 1], 202, [], JSON_PRETTY_PRINT | JSON_FORCE_OBJECT);
    }

    public function listsInLists(): JsonResponse
    {
        return response()->json([[$this->names()], []], 202, [], JSON_FORCE_OBJECT);
    }

    public function chunked(): JsonResponse
    {
        return response()->json(array_chunk($this->names(), 2), 202, [], JSON_FORCE_OBJECT);
    }

    public function named(): JsonResponse
    {
        return response()->json(data: $this->names(), options: JSON_FORCE_OBJECT);
    }

    public function facade(): JsonResponse
    {
        return ResponseFactory::json($this->names(), 202, [], JSON_FORCE_OBJECT);
    }

    public function constructed(): JsonResponse
    {
        return new JsonResponse($this->names(), 202, [], JSON_FORCE_OBJECT);
    }

    public function constructedEmpty(): JsonResponse
    {
        return new JsonResponse([], 202, [], JSON_FORCE_OBJECT);
    }

    public function subclass(): PositionsResponse
    {
        return new PositionsResponse($this->names());
    }

    public function inheritedConstructor(): QueuedResponse
    {
        return new QueuedResponse($this->names(), 202, [], JSON_FORCE_OBJECT);
    }

    public function helper(): JsonResponse
    {
        return $this->positions($this->names());
    }

    public function keyed(): JsonResponse
    {
        return response()->json(['queued' => true, 'by' => 'Ada'], 202, [], JSON_FORCE_OBJECT);
    }

    public function scalar(): JsonResponse
    {
        return response()->json('queued', 202, [], JSON_FORCE_OBJECT);
    }

    public function pretty(): JsonResponse
    {
        return response()->json($this->names(), 202, [], JSON_PRETTY_PRINT);
    }

    public function chosen(): JsonResponse
    {
        return response()->json($this->names(), 202, [], $this->positional() ? JSON_FORCE_OBJECT : 0);
    }

    /** Symfony's fourth argument is not options: it says whether the data is JSON text already. */
    public function symfony(): SymfonyJsonResponse
    {
        return new SymfonyJsonResponse($this->names(), 202, [], false);
    }

    /** @param list<string> $rows */
    private function positions(array $rows): JsonResponse
    {
        return response()->json($rows, 202, [], JSON_FORCE_OBJECT);
    }

    private function positional(): bool
    {
        return cache()->has('positional');
    }

    /** @return list<string> */
    private function names(): array
    {
        return ['Ada', 'Grace'];
    }
}
