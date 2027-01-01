<?php

declare(strict_types=1);

namespace Docuccino\Laravel\Tests\Support;

use Docuccino\Core\Draft\OperationDraft;
use Docuccino\Core\Extensions\Context\RouteContext;
use Docuccino\Core\Extensions\Contracts\OperationExtension;
use Docuccino\Core\Extensions\Contracts\OperationPhase;
use Docuccino\Laravel\Facts\FactsWriter;

/**
 * Keeps each operation, with the facts it has once the build is over. It sees only the routes this process builds, so
 * the build has to be a cold one.
 */
final class FactsCollector implements OperationExtension
{
    /** @var list<array{RouteContext, OperationDraft}> */
    private array $operations = [];

    public function phase(): OperationPhase
    {
        return OperationPhase::Security;
    }

    public function handle(OperationDraft $operation, RouteContext $context): void
    {
        $this->operations[] = [$context, $operation];
    }

    /** What the build found, beside what its {@see BundledTypes} kept. */
    public function bundle(BundledTypes $kept = new BundledTypes): string
    {
        return WrittenBundle::checked(FactsWriter::write(array_map(static fn (array $built): array => [...$built, $built[1]->facts() ?? []], $this->operations), $kept->written(), $kept->diagnostics(), $kept->webhooks()));
    }
}
