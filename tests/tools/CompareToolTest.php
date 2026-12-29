<?php

declare(strict_types=1);
use Docuccino\Core\Emit\UirEmitter;
use Pest\Kernel;

require_once dirname(__DIR__, 2).'/tools/compare.php';

/*
 * What `composer compare` decides: which checkouts it may compare, whether a difference in speed means
 * anything, and which builds are not the same. The builds themselves are what running it is for.
 */

afterEach(function (): void {
    removeTemporaryDirectory($this->folder ?? null);
});

/** Something that passes for a checkout with its dependencies installed. */
function compareToolCheckout(string $folder): string
{
    mkdir($folder.'/vendor', recursive: true);
    mkdir($folder.'/php/laravel', recursive: true);
    touch($folder.'/vendor/autoload.php');

    return (string) realpath($folder);
}

it('takes two installed checkouts and nothing else', function (): void {
    $this->folder = temporaryDirectory('compare');
    $err = fopen('php://memory', 'r+');
    $one = compareToolCheckout($this->folder.'/one');
    $two = compareToolCheckout($this->folder.'/two');
    symlink($one, $this->folder.'/link');

    expect(compare_checkouts([$one], $two, $err))->toBe(['base' => $one, 'new' => $two])
        ->and(compare_checkouts([$two, $one], $two, $err))->toBe(['base' => $two, 'new' => $one])
        ->and(compare_checkouts([], $two, $err))->toBeNull()
        ->and(compare_checkouts([$this->folder], $two, $err))->toBeNull()
        ->and(compare_checkouts([$one, $two, $two], $two, $err))->toBeNull()
        // One checkout is always the same as itself, whichever way it is spelled.
        ->and(compare_checkouts([$one], $one, $err))->toBeNull()
        ->and(compare_checkouts([$this->folder.'/link'], $one, $err))->toBeNull();
});

it('refuses a build that ran another checkout\'s code', function (): void {
    $this->folder = temporaryDirectory('compare');
    $classes = [UirEmitter::class, Kernel::class];

    compare_require_own_code(dirname(__DIR__, 2), $classes);
    expect(fn () => compare_require_own_code($this->folder, $classes))->toThrow(RuntimeException::class, 'was loaded from')
        ->and(fn () => compare_require_own_code(dirname(__DIR__, 2), [Kernel::class]))->toThrow(RuntimeException::class, 'no class');
});

it('refuses a document with nothing in it to compare', function (string $document, int $failed, bool $refused): void {
    $diagnostics = json_encode(array_fill(0, $failed, ['code' => 'route.build-failed']));
    $check = fn () => compare_require_content($document, $diagnostics);

    $refused ? expect($check)->toThrow(RuntimeException::class, 'nothing to compare') : expect($check)->not->toThrow(RuntimeException::class);
})->with([
    'paths' => ['{"paths": {"/a": {}, "/b": {}, "/c": {}}}', 1, false],
    'no paths' => ['{"paths": {}}', 0, true],
    'no paths member' => ['{}', 0, true],
    'mostly failed' => ['{"paths": {"/a": {}, "/b": {}}}', 1, true],
]);

it('takes no answer from a build that failed', function (string $php): void {
    $this->folder = temporaryDirectory('compare');
    // What an earlier round left behind must not stand in for this one's answer.
    file_put_contents($this->folder.'/base.json', '{}');
    file_put_contents($this->folder.'/build.php', '<?php '.$php);

    expect(fn () => compare_children($this->folder.'/build.php', ['base' => 'it'], $this->folder))->toThrow(RuntimeException::class, 'FAILED');
})->with([
    'a non-zero exit' => ['file_put_contents($argv[3]."/base.json", "{}"); exit(1);'],
    'no answer' => ['exit(0);'],
    'half an answer' => ['file_put_contents($argv[3]."/base.json", "{");'],
]);

it('says when the rounds are too far apart to tell', function (array $base, array $new, string $verdict): void {
    expect(compare_verdict($base, $new))->toContain($verdict);
})->with([
    'slower' => [[1.00, 1.01, 1.02, 1.01], [1.20, 1.21, 1.22, 1.21], '19.8% slower'],
    'faster' => [[1.20, 1.21, 1.22, 1.21], [1.00, 1.01, 1.02, 1.01], '16.5% faster'],
    'the same difference in a noisy base' => [[0.70, 0.90, 1.12, 1.50], [1.20, 1.21, 1.22, 1.21], 'too noisy to tell'],
    'the same difference in a noisy new side' => [[1.00, 1.01, 1.02, 1.01], [0.80, 1.00, 1.42, 1.60], 'too noisy to tell'],
    'one stray round does not hide it' => [[1.00, 1.01, 1.02, 1.01, 9.00], [1.20, 1.21, 1.22, 1.21, 1.20], 'slower'],
    'no difference at all' => [[1.0, 1.0], [1.0, 1.0], 'too noisy to tell'],
]);

it('answers for the output, and says nothing of speed once it differs', function (string $spoiled, bool $same): void {
    $this->folder = temporaryDirectory('compare');
    $rounds = 0;
    $round = function (string $checkout, string $folder, string $side) use ($spoiled, &$rounds): array {
        $rounds++;
        foreach (['cold', 'warm', 'cold-again'] as $state) {
            foreach (['json', 'log'] as $extension) {
                // A build that wrote nothing is spelled as the file missing.
                if ("no $side/$state.$extension" !== $spoiled) {
                    file_put_contents("$folder/$side/$state.$extension", "$side/$state.$extension" === $spoiled ? 'other' : 'same');
                }
            }
        }

        return ['cold' => ['time' => 1.0]];
    };
    $out = fopen('php://memory', 'r+');

    expect(compare_section(['base' => 'one', 'new' => 'two'], 3, $this->folder, $round, $out))->toBe($same)
        ->and($rounds)->toBe($same ? 6 : 2);
    rewind($out);
    $said = stream_get_contents($out);
    expect(str_contains($said, 'cold time'))->toBe($same)
        ->and(str_contains($said, 'SAME'))->toBe($same)
        ->and(str_contains($said, 'DIFFERENT'))->toBe(! $same);
})->with([
    'nothing' => ['', true],
    'the document' => ['new/cold.json', false],
    'the diagnostics' => ['new/cold.log', false],
    'a warm build' => ['new/warm.json', false],
    'a warm build of the base' => ['base/warm.log', false],
    'the second cold build' => ['new/cold-again.json', false],
    'a document nobody wrote' => ['no new/warm.json', false],
]);
