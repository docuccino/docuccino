<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A rule object with a limit for an argument and nothing that says what it means. */
final class LedgerReference implements ValidationRule
{
    public function __construct(private readonly int $longest = 12) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || mb_strlen($value) > $this->longest) {
            $fail('The :attribute is not a ledger reference.');
        }
    }
}
