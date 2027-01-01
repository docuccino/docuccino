<?php

declare(strict_types=1);

use Docuccino\Core\Emit\Formats;

require_once dirname(__DIR__, 2).'/tools/compare-rust.php';

/*
 * What `composer compare:rust` decides without rust/core: the documents, the formats, what is left out by name, and
 * whether it compared enough. The comparison itself needs cargo, and has a CI job.
 */

it('compares every format the PHP core writes', function (): void {
    expect(array_values(array_unique(array_column(rust_jobs(), 0))))->toEqualCanonicalizing(Formats::ids());
});

it('finds at least as many documents as it asks for', function (): void {
    $root = dirname(__DIR__, 2);

    expect(count(fixture_documents($root)))->toBeGreaterThanOrEqual(FEWEST['fixture'])
        ->and(count(bundle_documents($root)))->toBeGreaterThanOrEqual(FEWEST['bundle'])
        ->and(count(odd_documents()))->toBeGreaterThanOrEqual(FEWEST['odd']);
});

it('makes the same random documents from a seed, and others from another', function (): void {
    $from = array_values(bundle_documents(dirname(__DIR__, 2)));
    $made = static fn (int $seed): array => array_map(static fn (int $number): string => random_document($from, $seed, $number), range(0, 20));

    expect($made(3))->toBe($made(3))->and($made(3))->not->toBe($made(4));
});

it('has too few when one kind of document or one output is missing, and only then', function (): void {
    $found = [
        'documents' => [...FEWEST, 'random' => 200],
        'outputs' => array_map(static fn (): array => ['written' => FEWEST['output']], rust_jobs()),
        'refused as listed' => array_sum(array_map(static fn (array $refused): int => count($refused[2]), refused_documents())),
    ];
    expect(too_few($found, 200))->toBe([])
        ->and(too_few($found, 201))->toHaveCount(1)
        ->and(too_few(['documents' => [], 'outputs' => []], 10))->toHaveCount(5 + count(rust_jobs()));

    // No random documents is too few, whatever was asked for, and a refusal more is as wrong as one less.
    $none = $found;
    unset($none['documents']['random']);
    $more = [...$found, 'refused as listed' => $found['refused as listed'] + 1];
    expect(too_few($none, 0))->toHaveCount(1)->and(too_few($more, 200))->toHaveCount(1);

    foreach (array_keys(rust_jobs()) as $job) {
        $short = $found;
        $short['outputs'][$job] = ['empty' => 1000, 'refused' => 1000];
        expect(too_few($short, 200))->toHaveCount(1);
    }
});

it('finds the media types that hold themselves, and no others', function (): void {
    foreach (refused_documents() as $name => [$json]) {
        expect(a_media_type_holds_itself($json))->toBe(str_starts_with($name, 'refused/holds-itself'), $name);
    }
    expect(a_media_type_holds_itself(odd_documents()['odd/shared-by-many']))->toBeFalse();
});
