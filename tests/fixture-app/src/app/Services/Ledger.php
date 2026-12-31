<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\LedgerOfflineException;

final class Ledger
{
    public function post(string $reference): void
    {
        if ($reference === '') {
            throw new LedgerOfflineException('The ledger is offline.');
        }
    }
}
