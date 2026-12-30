<?php

declare(strict_types=1);

namespace App\Validation;

use Illuminate\Contracts\Support\MessageBag;

/** A bag of the application's own, whose messages are not the framework's lists of strings. */
abstract class CodedMessages implements MessageBag
{
    public function getMessages()
    {
        return ['email' => ['code' => 'taken', 'text' => 'That address is taken.']];
    }
}
