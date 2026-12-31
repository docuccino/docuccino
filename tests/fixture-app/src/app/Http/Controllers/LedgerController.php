<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Rules\LedgerReference;
use App\Services\Ledger;
use Illuminate\Http\Request;

/** What only a pack can explain: a rule object checking in PHP, and an exception that says no status. */
final class LedgerController
{
    /** @return array{posted: bool} */
    public function store(Request $request, Ledger $ledger): array
    {
        $request->validate([
            'reference' => ['required', new LedgerReference(8)],
            'counterpart' => ['required', new LedgerReference],
        ]);

        $ledger->post($request->string('reference')->value());

        return ['posted' => true];
    }
}
