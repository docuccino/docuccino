<?php

declare(strict_types=1);

namespace Docuccino\Core\Extensions\Schema;

use Docuccino\Core\Diagnostics\Diagnostic;

/**
 * What the code that writes schemas may ask about a type the application named. Each question is answered when
 * it is asked: a declaration that cannot be read fails, or is reported, only where its answer is wanted, so
 * never gather them ahead of that.
 *
 * @internal
 */
interface NamedTypes
{
    public function isEnum(string $name): bool;

    /** Whether the enum's cases are backed by integers; false for anything that is not an enum. */
    public function isIntBacked(string $name): bool;

    /**
     * The value each case is sent as, in declaration order; empty for anything that is not an enum.
     *
     * @return list<string|int>
     */
    public function enumValues(string $name): array;

    /**
     * The case names, parallel to {@see enumValues()}.
     *
     * @return list<string>
     */
    public function enumNames(string $name): array;

    /**
     * The prose of the cases that have some, keyed by value, beside a report for each that cannot be read.
     *
     * @return array{0: array<string, string>, 1: list<Diagnostic>}
     */
    public function enumDescriptions(string $name): array;

    /**
     * The one file the enum itself is written in, which holds its cases; null for anything that is not an enum or
     * has no file. A trait it uses is not here: {@see declarationFiles()} has those.
     */
    public function enumFile(string $name): ?string;

    /**
     * Every file the type's declaration spans: its own first, then its parents' and those of every trait any of
     * them uses. Empty for a type that cannot be read.
     *
     * @return list<string>
     */
    public function declarationFiles(string $name): array;

    /**
     * The sentence the type states about itself, beside a report for each declaration a schema cannot hold.
     *
     * @return array{0: ?string, 1: list<Diagnostic>}
     */
    public function description(string $name): array;

    /** The name its component is published under. Throws where the declared one cannot be read. */
    public function componentName(string $name): string;

    /**
     * The identity its component is compared by: `id`, or `id#facet` where `$facet` names a shape that is not
     * the type's plain one, such as `request` or `simplePage`. The core splits it at the `#` again. Throws where
     * the declared one cannot be read.
     */
    public function publishedId(string $name, string $facet = ''): string;

    /**
     * A report for a declared component name or identity that cannot be read, for a caller minting no component.
     *
     * @return list<Diagnostic>
     */
    public function unreadableIdentity(string $name): array;
}
