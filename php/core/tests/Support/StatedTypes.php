<?php

declare(strict_types=1);

namespace Docuccino\Core\Tests\Support;

use Docuccino\Core\Extensions\Schema\NamedTypes;

/**
 * One enum, `Billing.Status`, that no PHP class declares, and a note of every question asked about it. An answer
 * that reaches a schema built over this came through the lookup, because PHP has none to give.
 */
final class StatedTypes implements NamedTypes
{
    public const string ENUM = 'Billing.Status';

    /** @var list<string> */
    public array $asked = [];

    public function isEnum(string $name): bool
    {
        return $this->knows($name, __FUNCTION__);
    }

    public function isIntBacked(string $name): bool
    {
        return $this->knows($name, __FUNCTION__);
    }

    public function enumValues(string $name): array
    {
        return $this->knows($name, __FUNCTION__) ? [0, 1] : [];
    }

    public function enumNames(string $name): array
    {
        return $this->knows($name, __FUNCTION__) ? ['Open', 'Settled'] : [];
    }

    public function enumDescriptions(string $name): array
    {
        return [$this->knows($name, __FUNCTION__) ? ['0' => 'Still owed.', '1' => 'Paid in full.'] : [], []];
    }

    public function enumFile(string $name): ?string
    {
        return $this->knows($name, __FUNCTION__) ? 'billing/cases' : null;
    }

    public function declarationFiles(string $name): array
    {
        return $this->knows($name, __FUNCTION__) ? ['billing/status'] : [];
    }

    public function description(string $name): array
    {
        return [$this->knows($name, __FUNCTION__) ? 'Whether an invoice is paid.' : null, []];
    }

    public function componentName(string $name): string
    {
        return $this->knows($name, __FUNCTION__) ? 'InvoiceStatus' : $name;
    }

    public function publishedId(string $name, string $facet = ''): string
    {
        return ($this->knows($name, __FUNCTION__) ? 'billing-status' : $name).($facet === '' ? '' : '#'.$facet);
    }

    public function unreadableIdentity(string $name): array
    {
        $this->knows($name, __FUNCTION__);

        return [];
    }

    private function knows(string $name, string $question): bool
    {
        $this->asked[] = $question;

        return $name === self::ENUM;
    }
}
