<?php

declare(strict_types=1);

use Docuccino\Core\Packs\PackFile;
use Docuccino\Core\Packs\PackOrigin;
use Docuccino\Core\Packs\PackReader;

/*
 * The page a package author writes a pack from, held to the format itself: every key of it is on the page,
 * and every pack the two pages show is one Docuccino reads without a complaint.
 */
function packPage(string $page): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/website/src/content/docs/'.$page);
}

it('names every key the format has', function (): void {
    $schema = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/spec/pack/1/schema.json'), true);
    $keys = array_unique([
        ...array_keys($schema['properties']),
        ...array_keys($schema['properties']['when']['properties'] ?? $schema['$defs']['when']['properties'] ?? []),
        ...array_keys($schema['$defs']['constraint']['properties']),
        'schema', 'description', 'status', 'component', 'mediaType', '$arg',
    ]);
    $page = packPage('extending/packs.mdx');

    expect(count($keys))->toBeGreaterThan(20)
        ->and(array_values(array_filter($keys, static fn (string $key): bool => preg_match('/(`|^\s*|\{ )'.preg_quote($key, '/').'(`|:)/m', $page) !== 1)))->toBe([]);
});

it('shows only packs that read', function (string $page, int $atLeast): void {
    preg_match_all('/^( *)```yaml[^\n]*\n(.*?)^ *```/ms', packPage($page), $blocks, PREG_SET_ORDER);
    $directory = temporaryDirectory('pack-pages');
    $read = 0;

    foreach ($blocks as [, $indent, $yaml]) {
        $yaml = (string) preg_replace('/^'.$indent.'/m', '', $yaml);
        if (preg_match('/^(pack|when|constraints|errors):/m', $yaml) !== 1) {
            continue;
        }
        // A part of a pack is shown without the head every pack has.
        file_put_contents($directory.'/pack.yaml', str_contains($yaml, 'pack: 1') ? $yaml : "pack: 1\nname: part\n".$yaml);
        [$pack, $problems] = (new PackReader)->read(new PackFile($directory.'/pack.yaml', 'pack.yaml', PackOrigin::Project));

        expect(array_map(static fn ($problem): string => $problem->message, $problems))->toBe([])->and($pack)->not->toBeNull();
        $read++;
    }
    removeTemporaryDirectory($directory);

    expect($read)->toBeGreaterThanOrEqual($atLeast);
})->with([['extending/packs.mdx', 5], ['laravel/guides/packs.mdx', 1]]);
