<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\Validation\FlatValidationException;
use App\Exceptions\Validation\SubmissionInvalidException;
use App\Validation\CodedValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/** A failed validation's messages put in a body, by each of the ways an application reads them. */
final class ValidationErrorsController
{
    public function exceptionErrors(ValidationException $e): JsonResponse
    {
        return response()->json(['errors' => $e->errors()], 422);
    }

    public function inheritedErrors(SubmissionInvalidException $e): JsonResponse
    {
        return response()->json(['errors' => $e->errors()], 422);
    }

    public function bagMessages(ValidationException $e): JsonResponse
    {
        return response()->json(['errors' => $e->validator->errors()->messages()], 422);
    }

    public function bagArray(ValidationException $e): JsonResponse
    {
        return response()->json(['errors' => $e->validator->errors()->toArray()], 422);
    }

    public function bagJson(ValidationException $e): JsonResponse
    {
        return response()->json(['errors' => $e->validator->errors()->jsonSerialize()], 422);
    }

    /** `$e->validator` is the contract, whose `getMessageBag()` answers with the message bag's contract. */
    public function contractArray(ValidationException $e): JsonResponse
    {
        return response()->json(['errors' => $e->validator->getMessageBag()->toArray()], 422);
    }

    public function contractMessages(ValidationException $e): JsonResponse
    {
        return response()->json(['errors' => $e->validator->getMessageBag()->getMessages()], 422);
    }

    public function contractAll(ValidationException $e): JsonResponse
    {
        return response()->json(['errors' => $e->validator->getMessageBag()->all()], 422);
    }

    public function contractField(ValidationException $e): JsonResponse
    {
        return response()->json(['errors' => $e->validator->getMessageBag()->get('email')], 422);
    }

    public function contractWhole(ValidationException $e): JsonResponse
    {
        return response()->json(['errors' => $e->validator->getMessageBag()], 422);
    }

    /** The application's own bag, which sends no list of strings. */
    public function ownBag(CodedValidator $validator): JsonResponse
    {
        return response()->json(['errors' => $validator->getMessageBag()->getMessages()], 422);
    }

    public function overriddenErrors(FlatValidationException $e): JsonResponse
    {
        return response()->json(['errors' => $e->errors()], 422);
    }
}
