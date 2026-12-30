<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Bodies made of an array nothing says the keys of. `json_encode` sends one as a list where its keys run 0…n-1
 * and as an object where they do not, so a body of whatever the request carried may be either; beside them, the
 * arrays whose type does say.
 */
final class UntypedArrayController extends Controller
{
    public function helper(Request $request): Response
    {
        return response($request->all());
    }

    public function json(Request $request): JsonResponse
    {
        return response()->json($request->all());
    }

    public function constructed(Request $request): JsonResponse
    {
        return new JsonResponse($request->all(), 202);
    }

    /** @return array<mixed> */
    public function returned(Request $request): array
    {
        return $request->all();
    }

    public function nested(Request $request): JsonResponse
    {
        return response()->json(['received' => $request->all()]);
    }

    public function extended(Request $request): JsonResponse
    {
        $data = $request->all();
        $data['received'] = true;

        return response()->json($data);
    }

    public function nullable(Request $request): JsonResponse
    {
        return response()->json(['received' => $request->isJson() ? $request->all() : null]);
    }

    public function values(Request $request): JsonResponse
    {
        return response()->json(array_values($request->all()));
    }

    public function named(): JsonResponse
    {
        return response()->json($this->names());
    }

    public function anyKey(): JsonResponse
    {
        return response()->json($this->anything());
    }

    public function nullableValues(): JsonResponse
    {
        return response()->json($this->anythingOrNull());
    }

    public function numbered(): JsonResponse
    {
        return response()->json($this->slots());
    }

    public function settings(): JsonResponse
    {
        return response()->json($this->keyed());
    }

    /** @return string[] */
    private function names(): array
    {
        return ['Ada', 'Grace'];
    }

    /** @return array<mixed, mixed> */
    private function anything(): array
    {
        return [];
    }

    /** @return array<array-key, mixed|null> */
    private function anythingOrNull(): array
    {
        return [];
    }

    /** @return array<1|2, mixed> */
    private function slots(): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    private function keyed(): array
    {
        return ['theme' => 'dark'];
    }
}
