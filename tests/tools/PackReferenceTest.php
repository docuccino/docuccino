<?php

declare(strict_types=1);

use Docuccino\Core\Packs\PackFile;
use Docuccino\Core\Packs\PackOrigin;
use Docuccino\Core\Packs\PackReader;

/*
 * The page a package author writes a pack from, held to the format itself: every key of it is on the page,
 * and every pack the two pages show is one Docuccino reads without a complaint.
 */
const PACK_SKILL = 'php/laravel/resources/boost/skills/docuccino-packs/SKILL.md';

function packPage(string $page): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/'.($page === PACK_SKILL ? $page : 'website/src/content/docs/'.$page));
}

it('names every key the format has', function (): void {
    $schema = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/spec/pack/1/schema.json'), true);
    $keys = array_unique([
        ...array_keys($schema['properties']),
        ...array_keys($schema['properties']['when']['properties'] ?? $schema['$defs']['when']['properties'] ?? []),
        ...array_keys($schema['$defs']['constraint']['properties']),
        ...array_keys($schema['$defs']['middleware']['properties']),
        ...array_keys($schema['$defs']['requirement']['properties']),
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
        if (preg_match('/^(pack|when|constraints|errors|middleware):/m', $yaml) !== 1) {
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
})->with([['extending/packs.mdx', 6], ['laravel/guides/packs.mdx', 1], [PACK_SKILL, 2]]);

it('gives the skill what an agent finds it by, and every keyword a rule may have', function (): void {
    $skill = packPage(PACK_SKILL);
    $schema = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/spec/pack/1/schema.json'), true);
    $keywords = array_keys($schema['$defs']['constraint']['properties']);

    // The Agent Skills format: a name equal to the directory's, and a description of at most 1024 characters.
    expect(preg_match('/\A---\nname: (\S+)\ndescription: (.+)\n---\n/', $skill, $head))->toBe(1)
        ->and($head[1])->toBe(basename(dirname(PACK_SKILL)))
        ->and(strlen($head[2]))->toBeLessThanOrEqual(1024)
        ->and(count($keywords))->toBeGreaterThan(10)
        ->and(array_values(array_filter($keywords, static fn (string $keyword): bool => ! str_contains($skill, '`'.$keyword.'`'))))->toBe([]);
});

it('gives the skill a list of exceptions to start from that reads the document as it is written', function (): void {
    preg_match("/php -r '\\n(.*?)'\\n```/s", packPage(PACK_SKILL), $script);
    $directory = temporaryDirectory('pack-skill');
    mkdir($directory.'/storage/app', 0777, true);
    $entry = static fn (string $producer, ?string $class): array => ['producer' => $producer, 'layer' => 'fallback', 'source' => ['file' => 'a.php', 'line' => 1, 'symbol' => $class]];
    file_put_contents($directory.'/storage/app/packs-before.json', json_encode(['paths' => ['/a' => ['post' => ['responses' => [
        '200' => ['x-docuccino' => ['provenance' => [$entry('fallback', null)]]],
        '500' => ['x-docuccino' => ['provenance' => [$entry('fallback', 'App\\Unknown')]]],
        '503' => ['x-docuccino' => ['provenance' => [$entry('integration:framework-errors', 'App\\Known')]]],
    ]]]]]));

    exec('cd '.escapeshellarg($directory).' && '.escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($script[1]), $lines);
    removeTemporaryDirectory($directory);

    expect($lines)->toBe(['App\\Unknown']);
});
