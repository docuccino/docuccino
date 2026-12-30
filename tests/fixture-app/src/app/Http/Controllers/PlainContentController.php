<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Plain responses whose content is set after they are made, or is JSON text the action encoded itself. A plain
 * response is JSON only where its content is morphed or a header says so, and JSON text under a JSON header is
 * what it decodes to, not a string.
 */
final class PlainContentController extends Controller
{
    public function setCached(): Response
    {
        return response('The export has expired.', 410)->setContent(cache()->get('notice'));
    }

    public function setFile(): Response
    {
        return response('', 200, ['Content-Type' => 'image/png'])->setContent(file_get_contents(storage_path('notice.png')));
    }

    public function setText(): Response
    {
        return (new Response)->setContent('The export has expired.');
    }

    public function setTextLabelled(): Response
    {
        return (new Response('', 200, ['Content-Type' => 'text/csv']))->setContent('id,name');
    }

    public function setArray(): Response
    {
        return response('expired', 410)->setContent(['error' => 'expired']);
    }

    public function headersFromRequest(Request $request): Response
    {
        return response('expired', 410)->withHeaders($request->input('headers'));
    }

    public function localCached(): Response
    {
        $response = response('The export has expired.', 410);
        $response->setContent(cache()->get('notice'));

        return $response;
    }

    public function encoded(): Response
    {
        return response(json_encode(['id' => 7, 'tags' => ['new']]), 200, ['Content-Type' => 'application/json']);
    }

    public function encodedPretty(): Response
    {
        return new Response(json_encode(['id' => 7], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 200, ['Content-Type' => 'application/problem+json; charset=utf-8']);
    }

    public function encodedForced(): Response
    {
        return response(json_encode(['Ada'], JSON_FORCE_OBJECT), 200, ['Content-Type' => 'application/json']);
    }

    public function encodedSymfony(): SymfonyResponse
    {
        return new SymfonyResponse(json_encode(['id' => 7]), 200, ['Content-Type' => 'application/json']);
    }

    public function encodedText(): Response
    {
        return response(json_encode(['id' => 7]));
    }

    public function modelJson(User $user): Response
    {
        return response($user->toJson(), 200, ['Content-Type' => 'application/json']);
    }

    public function literalJson(): Response
    {
        return response('{"id":7}', 200, ['Content-Type' => 'application/json']);
    }

    public function labelledAfter(): Response
    {
        return response(json_encode(['id' => 7]))->header('Content-Type', 'application/json');
    }

    public function helperLabelled(): Response
    {
        return $this->labelled('{"id":7}');
    }

    public function jsonString(): JsonResponse
    {
        return new JsonResponse('queued', 202);
    }

    private function labelled(string $json): Response
    {
        $response = response($json);
        $response->headers->set('Content-Type', 'application/json');

        return $response;
    }
}
