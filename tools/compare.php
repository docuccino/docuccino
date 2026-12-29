<?php

declare(strict_types=1);

use Docuccino\Core\Emit\UirEmitter;
use Docuccino\Core\Inference\TypeEngine;
use Docuccino\Laravel\Pipeline\DocumentBuilder;
use Docuccino\Laravel\Tests\Support\BuildSettings;
use Docuccino\Laravel\Tests\Support\WorkbenchEngine;
use Docuccino\Laravel\Tests\TestCase;

require_once __DIR__.'/check.php';

/*
 * `composer compare`: what it does and how to read it is in docs/testing.md, "Comparing speed and output
 * with another checkout".
 *
 * Every build runs in a process of its own, `php tools/compare.php --build <checkout> <folder> <side>`,
 * with the classes of the checkout it is given. It uses this file and nothing else of the checkout it is
 * in, so any two versions can be compared whether or not they have it.
 */

const COMPARE_ROUNDS = 8;

const COMPARE_SAMPLES = 5;

/** Boots the checkout's workbench application, the way its own feature tests do. */
function compare_boot(string $checkout): void
{
    require $checkout.'/vendor/autoload.php';

    // What phpunit.xml pins, because the framework reads it before the test case could set it.
    putenv('APP_URL=http://localhost');
    $_ENV['APP_URL'] = $_SERVER['APP_URL'] = 'http://localhost';

    // The test case is what knows how the application is put together, but it is abstract and its setUp()
    // is protected.
    (new class('compare') extends TestCase
    {
        public function boot(): void
        {
            $this->setUp();
        }
    })->boot();
}

/** @return array{0: string, 1: string} the document and its diagnostics */
function compare_build(string $key): array
{
    $result = app(DocumentBuilder::class)->build($key, app(TypeEngine::class));
    $document = (new UirEmitter)->emit($result->document);
    $diagnostics = array_map(static fn ($diagnostic): array => $diagnostic->toArray(), $result->diagnostics);

    return [$document, json_encode($diagnostics, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)];
}

/** Refuses a document with nothing in it to compare: two checkouts that both fail would come out the same. */
function compare_require_content(string $document, string $diagnostics): void
{
    $paths = count(json_decode($document, true, flags: JSON_THROW_ON_ERROR)['paths'] ?? []);
    $failed = count(array_keys(array_column(json_decode($diagnostics, true, flags: JSON_THROW_ON_ERROR), 'code'), 'route.build-failed', true));
    if ($paths === 0 || $failed * 2 >= $paths) {
        throw new RuntimeException(sprintf('nothing to compare: %d paths, and %d routes failed to build', $paths, $failed));
    }
}

/**
 * Refuses a build that ran another checkout's code, which is what a vendor directory copied or linked
 * from it does.
 *
 * @param  list<class-string>  $classes
 */
function compare_require_own_code(string $checkout, array $classes): void
{
    $own = 0;
    foreach ($classes as $class) {
        if (preg_match('/^(Docuccino\\\\(?!Generated\\\\)|Workbench\\\\)/', $class) !== 1 || str_contains($class, '@anonymous')) {
            continue;
        }
        $file = (string) (new ReflectionClass($class))->getFileName();
        if (! str_starts_with((string) realpath($file), realpath($checkout).'/php/')) {
            throw new RuntimeException(sprintf('%s was loaded from %s, not from %s: run composer install there', $class, $file, $checkout));
        }
        $own++;
    }

    if ($own === 0) {
        throw new RuntimeException('no class of '.$checkout.' was loaded');
    }
}

/** Processor seconds this process and the workers it has waited for have used. */
function compare_processor_seconds(): float
{
    $seconds = 0.0;
    foreach ([0, 1] as $whose) {
        $usage = (array) getrusage($whose);
        $seconds += $usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec'];
        $seconds += ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1e6;
    }

    return $seconds;
}

/**
 * One round of one side: leaves its documents in $folder/$side and answers each state's median, so that a
 * round counts once.
 *
 * @return array<string, array<string, float>>
 */
function compare_workbench(string $checkout, string $folder, string $side): array
{
    compare_boot($checkout);
    app()->instance(TypeEngine::class, WorkbenchEngine::make());
    $fragments = $folder.'/'.$side.'/fragments';
    BuildSettings::set('cache.enabled', true);
    BuildSettings::set('cache.path', $fragments);

    // The first build loads every class, which is neither version's work to be timed.
    compare_require_content(...compare_build('default'));

    $samples = [];
    for ($sample = 0; $sample < COMPARE_SAMPLES; $sample++) {
        array_map(unlink(...), glob($fragments.'/*') ?: []);
        foreach (['cold', 'warm'] as $state) {
            gc_collect_cycles();
            [$wall, $processor] = [hrtime(true), compare_processor_seconds()];
            [$document, $diagnostics] = compare_build('default');
            $samples[$state]['time'][] = (hrtime(true) - $wall) / 1e9;
            $samples[$state]['processor'][] = compare_processor_seconds() - $processor;

            $name = $folder.'/'.$side.'/'.($state === 'cold' && $sample > 0 ? 'cold-again' : $state);
            file_put_contents($name.'.json', $document);
            file_put_contents($name.'.log', $diagnostics);

            if ((glob($fragments.'/*') ?: []) === []) {
                throw new RuntimeException('the cold build cached nothing, so there is no warm one to compare (is DOCUCCINO_FRAGMENT_CACHE off?)');
            }
        }
    }

    return array_map(
        static fn (array $clocks): array => array_map(static fn (array $values): float => compare_quantile($values, 0.5), $clocks),
        $samples,
    );
}

/**
 * Has $script build with each of these checkouts, side by side, and answers what each came to.
 *
 * @param  array<string, string>  $checkouts  by side
 * @return array<string, stdClass>
 */
function compare_children(string $script, array $checkouts, string $folder): array
{
    $processes = $answers = [];
    foreach ($checkouts as $side => $checkout) {
        check_remove($folder.'/'.$side.'.json');
        $processes[$side] = proc_open([PHP_BINARY, '-d', 'memory_limit=4G', $script, '--build', $checkout, $folder, $side], [], $pipes);
    }
    $exits = array_map(static fn ($process): int => $process === false ? 127 : proc_close($process), $processes);
    foreach ($exits as $side => $exit) {
        $answer = is_file($folder.'/'.$side.'.json') ? json_decode((string) file_get_contents($folder.'/'.$side.'.json')) : null;
        if ($exit !== 0 || ! $answer instanceof stdClass) {
            throw new RuntimeException(sprintf('FAILED: the build with %s ended with exit %d, so nothing was compared', $checkouts[$side], $exit));
        }
        $answers[$side] = $answer;
    }

    return $answers;
}

/**
 * The other end of compare_children(). Ends the process itself: the application it booted has put its own
 * exception handler in place, which would exit 0 and keep the reason to itself.
 *
 * @param  list<string>  $arguments
 * @param  callable(string, string, string): array<mixed>  $build
 */
function compare_child(array $arguments, callable $build): never
{
    [$checkout, $folder, $side] = $arguments;
    try {
        $answer = $build($checkout, $folder, $side);
        compare_require_own_code($checkout, [...get_declared_classes(), ...get_declared_interfaces(), ...get_declared_traits()]);
        file_put_contents($folder.'/'.$side.'.json', json_encode($answer, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    } catch (Throwable $failure) {
        fwrite(STDERR, $failure->getMessage()."\n");
        exit(1);
    }

    exit(0);
}

/** @param  non-empty-list<float>  $values */
function compare_quantile(array $values, float $share): float
{
    sort($values);
    $at = $share * (count($values) - 1);
    $below = $values[(int) floor($at)];

    return $below + ($values[(int) ceil($at)] - $below) * ($at - floor($at));
}

/**
 * The medians, and whether their difference means anything: it does not when the middle half of either
 * side's own rounds lies further apart than the two medians do.
 *
 * @param  non-empty-list<float>  $base
 * @param  non-empty-list<float>  $new
 */
function compare_verdict(array $base, array $new): string
{
    [$before, $after] = [compare_quantile($base, 0.5), compare_quantile($new, 0.5)];
    $spread = max(
        compare_quantile($base, 0.75) - compare_quantile($base, 0.25),
        compare_quantile($new, 0.75) - compare_quantile($new, 0.25),
    );
    $difference = $after - $before;
    $percent = static fn (float $seconds): float => $before > 0.0 ? 100 * $seconds / $before : 0.0;

    return sprintf('%.3fs -> %.3fs  ', $before, $after).match (true) {
        $spread >= abs($difference) => sprintf('too noisy to tell (%+.1f%%, spread %.1f%%)', $percent($difference), $percent($spread)),
        default => sprintf('%.1f%% %s (spread %.1f%%)', abs($percent($difference)), $difference > 0 ? 'slower' : 'faster', $percent($spread)),
    };
}

/**
 * Which builds are not byte for byte what they should be: each side's warm and second cold build against
 * its first, and the new side against the base. A build that is missing is a difference.
 *
 * @return list<string>
 */
function compare_differences(string $folder): array
{
    $differences = [];
    foreach (['json' => 'document', 'log' => 'diagnostics'] as $extension => $what) {
        foreach (['base/warm' => 'base/cold', 'base/cold-again' => 'base/cold', 'new/warm' => 'new/cold', 'new/cold-again' => 'new/cold', 'new/cold' => 'base/cold'] as $one => $other) {
            [$one, $other] = [$folder.'/'.$one.'.'.$extension, $folder.'/'.$other.'.'.$extension];
            if (! is_file($one) || ! is_file($other) || file_get_contents($one) !== file_get_contents($other)) {
                $differences[] = sprintf('the %s differ: diff %s %s', $what, $other, $one);
            }
        }
    }

    return $differences;
}

/**
 * Builds by turns for so many rounds, prints what came of it and answers whether the output held. A
 * difference ends it, with no word on speed: the two did not do the same work, nor all the rounds.
 *
 * @param  array{base: string, new: string}  $checkouts
 * @param  callable(string, string, string): array<string, array<string, float>>  $round
 * @param  resource  $out
 */
function compare_section(array $checkouts, int $rounds, string $folder, callable $round, $out = STDOUT): bool
{
    $samples = [];
    for ($number = 0; $number < $rounds; $number++) {
        foreach ($number % 2 === 0 ? ['base', 'new'] : ['new', 'base'] as $side) {
            check_remove($folder.'/'.$side);
            mkdir($folder.'/'.$side, 0755, true);
            foreach ($round($checkouts[$side], $folder, $side) as $state => $clocks) {
                foreach ($clocks as $clock => $value) {
                    $samples[$state.' '.$clock][$side][] = $value;
                }
            }
        }

        $differences = compare_differences($folder);
        if ($differences !== []) {
            fwrite($out, implode("\n", $differences)."\nDIFFERENT in round ".($number + 1)."; speed was not compared\n");

            return false;
        }
    }

    foreach ($samples as $what => $sides) {
        fwrite($out, sprintf("%-14s  %s\n", $what, compare_verdict($sides['base'], $sides['new'])));
    }
    fwrite($out, sprintf("SAME: documents and diagnostics are byte-identical over %d rounds\n", $rounds));

    return true;
}

/**
 * The two checkouts the arguments name, or null when they are not two installed checkouts.
 *
 * @param  list<string>  $arguments
 * @param  resource  $err
 * @return array{base: string, new: string}|null
 */
function compare_checkouts(array $arguments, string $root, $err = STDERR): ?array
{
    $checkouts = ['base' => $arguments[0] ?? '', 'new' => $arguments[1] ?? $root];
    foreach ($checkouts as $side => $path) {
        $real = $path === '' ? false : realpath($path);
        if ($real === false || ! is_file($real.'/vendor/autoload.php') || ! is_dir($real.'/php/laravel')) {
            fwrite($err, sprintf(
                "the %s checkout `%s` is not one with its dependencies installed. To make one:\n".
                "  git worktree add ../docuccino-base origin/main && composer install --working-dir=../docuccino-base\n",
                $side,
                $path,
            ));

            return null;
        }
        $checkouts[$side] = $real;
    }

    if ($checkouts['base'] === $checkouts['new'] || count($arguments) > 2) {
        fwrite($err, $checkouts['base'] === $checkouts['new'] ? "both checkouts are the same one\n" : "name one or two checkouts\n");

        return null;
    }

    return $checkouts;
}

if (conventional_is_entry_script(__FILE__)) {
    if (($argv[1] ?? '') === '--build') {
        compare_child(array_slice($argv, 2), compare_workbench(...));
    }

    $checkouts = compare_checkouts(array_slice($argv, 1), dirname(__DIR__));
    if ($checkouts === null) {
        exit(2);
    }
    [$folder, $using] = check_folder(dirname(__DIR__), 'compare');
    // All of them, so that no check running beside it is taken for a difference in speed.
    $processors = check_wait(CHECK_EVERY_PROCESSOR, check_queue(), check_processors());
    $round = static fn (string $checkout, string $folder, string $side): array => json_decode(
        (string) json_encode(compare_children(__FILE__, [$side => $checkout], $folder)[$side]),
        true,
    );
    exit(compare_section($checkouts, COMPARE_ROUNDS, $folder, $round) ? 0 : 1);
}
