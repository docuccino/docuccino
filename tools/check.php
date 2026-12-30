<?php

declare(strict_types=1);

// Side-effect free, and where this repo's scripts keep `conventional_is_entry_script()`.
require_once __DIR__.'/conventional-commit.php';

/*
 * `composer check`: what it does and how to read it is in docs/testing.md, "Checking a change".
 *
 * A processor is held by a file lock, which the kernel drops when the last process holding it exits. A
 * killed run therefore gives back what it had by itself, and only once the tests it left running have
 * stopped too.
 */

/** The weight of a part that starts a process per processor: nothing runs beside it. */
const CHECK_EVERY_PROCESSOR = PHP_INT_MAX;

/**
 * Each part, in the order they queue: `weight` is the processors it keeps busy, `missing` why this machine
 * cannot run it.
 *
 * @return array<string, array{weight: int, tests: bool, commands: list<list<string>>, missing?: string|null}>
 */
function check_parts(string $root): array
{
    $tests = static fn (string $script, string ...$only): array => [
        'weight' => 2,
        'tests' => true,
        'commands' => [['composer', $script, '--', '--processes=2', ...$only]],
    ];

    $static = [
        ['composer', 'analyse'],
        ['composer', 'lint'],
        ['composer', 'sync-schema:check'],
        ['composer', 'sync-attributes:check'],
        ['composer', 'validate', '--no-check-publish'],
    ];
    foreach (glob($root.'/php/*/composer.json') ?: [] as $package) {
        $static[] = ['composer', 'validate', '--strict', $package];
    }

    return [
        'static' => ['weight' => CHECK_EVERY_PROCESSOR, 'tests' => false, 'commands' => $static],
        'types' => ['weight' => CHECK_EVERY_PROCESSOR, 'tests' => false, 'commands' => [['composer', 'test:types']]],
        // Each of its two workers waits on an engine process it starts, and has work of its own beside it.
        'fixture' => [
            'weight' => 4,
            'missing' => is_dir($root.'/tests/fixture-app/app') ? null : 'no fixture app, see tests/fixture-app/setup.md',
        ] + $tests('test:inference-fixture'),
        'laravel-feature' => $tests('test:unit', 'php/laravel/tests/Feature'),
        'laravel-unit' => $tests('test:unit', 'php/laravel/tests/Unit'),
        'core' => $tests('test:unit', '--testsuite=core'),
        'other' => $tests('test:unit', '--testsuite=inference,attributes,tools'),
        'coverage' => [
            'weight' => CHECK_EVERY_PROCESSOR,
            'tests' => true,
            'commands' => [['composer', 'test:coverage']],
            'missing' => extension_loaded('pcov') ? null : 'no pcov, see docs/testing.md',
        ],
    ];
}

/**
 * Where the locks are: one folder for every checkout this user has on the machine. Not the temp directory
 * PHP reports, because a run with a TMPDIR of its own would then have a queue of its own.
 */
function check_queue(): string
{
    return '/tmp/docuccino-checks-'.check_user();
}

function check_user(): int
{
    return function_exists('posix_geteuid') ? posix_geteuid() : (int) getmyuid();
}

/** Makes a folder only this user can write to, and refuses one somebody else made or can reach. */
function check_private(string $folder): string
{
    is_dir($folder) || @mkdir($folder, 0700, true);
    clearstatcache();
    if (is_link($folder) || ! is_dir($folder) || fileowner($folder) !== check_user() || (fileperms($folder) & 0077) !== 0) {
        throw new RuntimeException($folder.' is not a folder only you can use; remove it');
    }

    return $folder;
}

function check_processors(): int
{
    return max(1, (int) shell_exec('getconf _NPROCESSORS_ONLN 2>/dev/null'));
}

/**
 * Adds free processors to those already held, until $weight are. Whoever is collecting holds the `turn`
 * as well, so a heavy part's processors add up instead of going to the light ones behind it, and no two
 * parts wait for what the other has. A part has all it needs once it holds something and not the turn.
 *
 * @param  array<string, resource>  $held
 * @return array<string, resource>
 */
function check_collect(string $folder, int $weight, int $processors, array $held = []): array
{
    $weight = min($weight, $processors);
    for ($number = 0; $number <= $processors && count($held) <= $weight; $number++) {
        $name = $number === 0 ? 'turn' : 'processor-'.$number;
        if (isset($held[$name])) {
            continue;
        }
        $lock = fopen($folder.'/'.$name, 'c');
        if ($lock === false) {
            throw new RuntimeException('cannot write to '.$folder);
        }
        if (flock($lock, LOCK_EX | LOCK_NB)) {
            $held[$name] = $lock;
        } elseif ($name === 'turn') {
            return [];
        }
    }

    if (count($held) > $weight) {
        flock($held['turn'], LOCK_UN);
        unset($held['turn']);
    }

    return $held;
}

/**
 * Waits in the queue for this many processors, for a tool that is not a part of the checks.
 *
 * @return array<string, resource> to hold on to while using them
 */
function check_wait(int $weight, string $folder, int $processors): array
{
    $held = check_collect(check_private($folder), $weight, $processors);
    if ($held === [] || isset($held['turn'])) {
        fwrite(STDERR, "waiting for another run on this machine\n");
    }
    while ($held === [] || isset($held['turn'])) {
        usleep(100_000);
        $held = check_collect($folder, $weight, $processors, $held);
    }

    return $held;
}

/**
 * A folder under this checkout's build/ for a run's files, waiting while another run is writing to it.
 *
 * @return array{0: string, 1: resource} the folder, and the lock to hold on to while using it
 */
function check_folder(string $root, string $name): array
{
    $folder = $root.'/build/'.$name;
    is_dir($folder) || mkdir($folder, 0755, true);
    $lock = fopen($folder.'/lock', 'c');
    if ($lock === false) {
        throw new RuntimeException('cannot write to '.$folder);
    }
    if (! flock($lock, LOCK_EX | LOCK_NB)) {
        fwrite(STDERR, "waiting for another run in this checkout\n");
        flock($lock, LOCK_EX);
    }

    return [$folder, $lock];
}

/**
 * What a finished part comes to. Tests that never ran prove nothing, so a clean exit without one is a
 * failure.
 *
 * @return array{0: 'PASS'|'FAIL', 1: string}
 */
function check_verdict(bool $tests, int $exit, string $log): array
{
    if (! $tests) {
        return $exit === 0 ? ['PASS', ''] : ['FAIL', 'exit '.$exit];
    }

    preg_match_all('/^\s*Tests:\s+(.+)$/m', (string) preg_replace('/\e\[[\d;]*m/', '', $log), $found);
    $counts = trim($found[1] === [] ? 'no tests ran' : (string) end($found[1]));

    return match (true) {
        $exit !== 0 => ['FAIL', $counts.', exit '.$exit],
        preg_match('/\b[1-9]\d* passed/', $counts) !== 1 => ['FAIL', $counts.', so nothing passed'],
        default => ['PASS', $counts],
    };
}

/** Removes a directory this run made, never following a link out of it. */
function check_remove(string $path): void
{
    if (is_dir($path) && ! is_link($path)) {
        // Some tests leave a directory nobody may read behind.
        @chmod($path, 0700);
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
            check_remove($path.'/'.$entry);
        }
        @rmdir($path);
    } else {
        @unlink($path);
    }
}

/**
 * Runs the parts and answers the exit code: 0, or 1 when any failed or one asked for by name could not run.
 *
 * @param  array<string, array{weight: int, tests: bool, commands: list<list<string>>, missing?: string|null}>  $parts
 * @param  list<string>  $named
 * @param  resource  $out
 */
function check_run(array $parts, array $named, string $root, string $folder, int $processors, $out = STDOUT): int
{
    check_private($folder);
    [$logs, $using] = check_folder($root, 'checks');
    $temporary = sys_get_temp_dir().'/docuccino-check-'.uniqid(getmypid().'-');
    mkdir($temporary, 0700);

    $missing = array_filter(array_map(static fn (array $part): ?string => $part['missing'] ?? null, $parts));
    $done = array_map(static fn (string $why): array => ['SKIP', $why, 0], $missing);
    $waiting = array_diff_key($parts, $missing);
    $running = $held = [];
    $told = false;

    while ($waiting !== [] || $running !== []) {
        foreach ($waiting as $name => $part) {
            $held = check_collect($folder, $part['weight'], $processors, $held);
            if ($held === [] || isset($held['turn'])) {
                break;
            }

            mkdir($temporary.'/'.$name);
            file_put_contents($logs.'/'.$name.'.log', '');
            $running[$name] = ['held' => $held, 'left' => $part['commands'], 'process' => null, 'exit' => 0, 'start' => microtime(true)];
            unset($waiting[$name]);
            $held = [];
            fwrite($out, 'started '.$name."\n");
        }

        if ($running === [] && ! $told) {
            $told = true;
            fwrite($out, "waiting for another run on this machine\n");
        }

        foreach ($running as $name => $run) {
            if ($run['process'] !== null) {
                $status = proc_get_status($run['process']);
                if ($status['running']) {
                    continue;
                }
                // A signal leaves -1 here, which is a failure like any other.
                $run['exit'] = $run['exit'] !== 0 ? $run['exit'] : $status['exitcode'];
                $run['process'] = null;
            }

            $command = array_shift($run['left']);
            if ($command !== null) {
                $log = ['file', $logs.'/'.$name.'.log', 'a'];
                $environment = ['TMPDIR' => $temporary.'/'.$name] + getenv();
                if ($name === 'fixture') {
                    // The app is there, so a test that skips for want of it is a failure.
                    $environment['DOCUCCINO_REQUIRE_FIXTURE'] = '1';
                }
                $process = proc_open($command, [['file', '/dev/null', 'r'], $log, $log], $pipes, $root, $environment);
                $run['process'] = $process === false ? null : $process;
                $run['exit'] = $process === false ? 127 : $run['exit'];
                $running[$name] = $run;

                continue;
            }

            foreach ($run['held'] as $lock) {
                flock($lock, LOCK_UN);
            }
            unset($running[$name]);
            [$verdict, $detail] = check_verdict(
                $parts[$name]['tests'],
                $run['exit'],
                (string) file_get_contents($logs.'/'.$name.'.log'),
            );
            $done[$name] = [$verdict, $detail, (int) round(microtime(true) - $run['start'])];
            fwrite($out, 'finished '.$name."\n");
        }

        usleep(100_000);
    }

    check_remove($temporary);

    fwrite($out, "\n");
    foreach (array_keys($parts) as $name) {
        [$verdict, $detail, $seconds] = $done[$name];
        $detail .= $verdict === 'FAIL' ? ', see build/checks/'.$name.'.log' : '';
        fwrite($out, rtrim(sprintf('%s  %-15s %4ds  %s', $verdict, $name, $seconds, $detail))."\n");
    }

    return in_array('FAIL', array_column($done, 0), true) || array_intersect($named, array_keys($missing)) !== [] ? 1 : 0;
}

/**
 * @param  list<string>  $named
 * @param  resource  $err
 */
function check_main(array $named, string $root, $err = STDERR): int
{
    if ((string) getenv('DOCUCCINO_UPDATE_GOLDEN') !== '') {
        fwrite($err, "check: DOCUCCINO_UPDATE_GOLDEN is set, so the goldens would be rewritten instead of checked; unset it\n");

        return 2;
    }

    $parts = check_parts($root);
    $unknown = array_diff($named, array_keys($parts));
    if ($unknown !== []) {
        fwrite($err, sprintf("check: no part called %s; there are %s\n", implode(', ', $unknown), implode(', ', array_keys($parts))));

        return 2;
    }

    // Coverage takes as long as all the others together, so it runs only when it is named.
    $chosen = $named === [] ? array_diff_key($parts, ['coverage' => true]) : array_intersect_key($parts, array_flip($named));

    return check_run($chosen, $named, $root, check_queue(), check_processors());
}

if (conventional_is_entry_script(__FILE__)) {
    exit(check_main(array_slice($argv, 1), dirname(__DIR__)));
}
