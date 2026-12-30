<?php

declare(strict_types=1);

namespace App\Validation;

use Illuminate\Contracts\Validation\Validator;

/** A validator that answers with the application's own bag. */
interface CodedValidator extends Validator
{
    /** @return CodedMessages */
    public function getMessageBag();
}
