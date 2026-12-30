<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ListingStatus;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * One return that chooses between responses, or between other values.
 */
class ReturnedArmsController extends Controller
{
    public function match(ListingStatus $status): JsonResponse|Response
    {
        return match ($status) {
            ListingStatus::Open => response()->json(['status' => $status->value, 'places' => 3]),
            ListingStatus::Closed => response()->json(['reason' => 'filled'], 410),
            ListingStatus::Draft => response('not yet')->header('Content-Type', 'text/plain'),
        };
    }

    public function ternary(Request $request): JsonResponse|Response
    {
        return $request->boolean('quiet') ? response()->noContent() : response()->json(['ok' => true]);
    }

    public function nested(Request $request): JsonResponse|Response
    {
        return $request->boolean('quiet')
            ? response()->noContent()
            : match ($request->input('kind')) {
                'late' => response()->json(['late' => true], 202),
                default => abort(404),
            };
    }

    public function resource(Request $request): JsonResponse|UserResource
    {
        return $request->boolean('hidden') ? response()->json(['hidden' => true], 451) : new UserResource(User::query()->firstOrFail());
    }

    /**
     * @return array<string, mixed>
     */
    public function values(Request $request): array
    {
        return $request->boolean('short') ? ['id' => 1] : ['id' => 1, 'name' => 'Ada'];
    }
}
