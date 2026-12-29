<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2).'/tools/check.php';

/*
 * The parts of `composer check` that decide something, against throwaway parts and a lock folder of the
 * test's own: the real queue is never touched.
 */

afterEach(function (): void {
    removeTemporaryDirectory($this->folder ?? null);
});

/**
 * A process holding one processor in $folder, once it has said so.
 *
 * @return resource
 */
function checkToolHolder(string $folder, string $then = 'sleep(60);')
{
    $code = 'require $argv[1]; $held = check_collect($argv[2], 1, 1); echo implode(array_keys($held)), "\n"; '.$then;
    $process = proc_open(
        [PHP_BINARY, '-r', $code, dirname(__DIR__, 2).'/tools/check.php', $folder],
        [1 => ['pipe', 'w']],
        $pipes,
    );
    expect($process)->toBeResource()->and(fgets($pipes[1]))->toBe("processor-1\n");

    return $process;
}

/**
 * One throwaway part per entry: a name and the PHP it runs.
 *
 * @param  array<string, string>  $parts
 * @return array{code: int, out: string}
 */
function checkToolRun(array $parts, string $folder): array
{
    $out = fopen('php://memory', 'r+');
    expect($out)->not->toBeFalse();

    $code = check_run(array_map(static fn (string $php): array => [
        'weight' => 1,
        'tests' => true,
        'commands' => [[PHP_BINARY, '-r', $php]],
    ], $parts), [], $folder, $folder.'/queue', 2, $out);
    rewind($out);

    return ['code' => $code, 'out' => (string) stream_get_contents($out)];
}

it('waits for a processor somebody holds and takes it over once they have died', function (): void {
    $this->folder = temporaryDirectory('check');
    $holder = checkToolHolder($this->folder);

    $waiting = check_collect($this->folder, 1, 1);
    expect(array_keys($waiting))->toBe(['turn']);

    proc_terminate($holder, 9);
    proc_close($holder);

    expect(array_keys(check_collect($this->folder, 1, 1, $waiting)))->toBe(['processor-1']);
});

it('starts a part once it holds what it weighs, and lets nothing past one that is waiting', function (): void {
    $this->folder = temporaryDirectory('check');
    $light = check_collect($this->folder, 2, 4);
    expect(array_keys($light))->toBe(['processor-1', 'processor-2']);

    $everything = check_collect($this->folder, CHECK_EVERY_PROCESSOR, 4);
    expect(array_keys($everything))->toBe(['turn', 'processor-3', 'processor-4'])
        ->and(check_collect($this->folder, 1, 4))->toBe([]);

    array_map(static fn ($lock): bool => flock($lock, LOCK_UN), $light);
    $everything = check_collect($this->folder, CHECK_EVERY_PROCESSOR, 4, $everything);
    expect($everything)->toHaveCount(4)->not->toHaveKey('turn')
        // The turn is free again, the processors are not.
        ->and(array_keys(check_collect($this->folder, 1, 4)))->toBe(['turn']);
});

it('never runs more at once than there are processors, over two runs sharing a queue', function (): void {
    $this->folder = temporaryDirectory('check');
    // Each part notes its weight when it starts and gives it back when it stops.
    $note = 'file_put_contents($argv[1], $argv[2]."\n", FILE_APPEND); usleep(150000); file_put_contents($argv[1], "-".$argv[2]."\n", FILE_APPEND);';
    $code = 'require $argv[1]; $parts = [];
        foreach ([2, 9, 1, 3, 2] as $number => $weight) {
            $parts["p".$number] = ["weight" => $weight, "tests" => false, "commands" => [[PHP_BINARY, "-r", $argv[3], $argv[2]."/notes", (string) min(4, $weight)]]];
        }
        exit(check_run($parts, [], $argv[2]."/".$argv[4], $argv[2]."/queue", 4));';

    $runs = array_map(fn (string $run) => proc_open(
        [PHP_BINARY, '-r', $code, dirname(__DIR__, 2).'/tools/check.php', $this->folder, $note, $run],
        [1 => ['file', '/dev/null', 'w']],
        $pipes,
    ), ['one', 'two']);
    expect(array_map(proc_close(...), $runs))->toBe([0, 0]);

    $busy = [0];
    foreach (file($this->folder.'/notes', FILE_IGNORE_NEW_LINES) ?: [] as $change) {
        $busy[] = end($busy) + (int) $change;
    }
    expect($busy)->toHaveCount(21)->and(max($busy))->toBe(4);
});

it('keeps a processor taken while a dead run has left a process working', function (): void {
    $this->folder = temporaryDirectory('check');
    $go = $this->folder.'/go';
    $child = '$c = proc_open([PHP_BINARY, "-r", "while (! file_exists(\\$argv[1])) usleep(10000);", '.var_export($go, true).'], [], $p); posix_kill(getmypid(), 9);';
    proc_close(checkToolHolder($this->folder, $child));

    $held = check_collect($this->folder, 1, 1);
    expect(array_keys($held))->toBe(['turn']);

    touch($go);
    $deadline = microtime(true) + 10;
    while (isset($held['turn']) && microtime(true) < $deadline) {
        usleep(10_000);
        $held = check_collect($this->folder, 1, 1, $held);
    }
    expect(array_keys($held))->toBe(['processor-1']);
})->skip(! function_exists('posix_kill'), 'needs ext-posix');

it('shares one queue between runs whatever their TMPDIR, and weighs what starts a process per processor as all of them', function (): void {
    $elsewhere = proc_open(
        [PHP_BINARY, '-r', 'require $argv[1]; echo check_queue();', dirname(__DIR__, 2).'/tools/check.php'],
        [1 => ['pipe', 'w']],
        $pipes,
        '/',
        ['TMPDIR' => '/tmp/elsewhere'],
    );
    expect($elsewhere)->toBeResource()->and(stream_get_contents($pipes[1]))->toBe(check_queue());

    $weights = array_column(check_parts(dirname(__DIR__, 2)), 'weight');
    expect(array_combine(array_keys(check_parts(dirname(__DIR__, 2))), $weights))->toEqual([
        'static' => CHECK_EVERY_PROCESSOR,
        'types' => CHECK_EVERY_PROCESSOR,
        'coverage' => CHECK_EVERY_PROCESSOR,
        'fixture' => 4,
        'laravel-feature' => 2,
        'laravel-unit' => 2,
        'core' => 2,
        'other' => 2,
    ]);
});

it('fails when any part failed, and says which', function (): void {
    $this->folder = temporaryDirectory('check');
    $good = 'echo "Tests: 3 passed (4 assertions)";';

    $passing = checkToolRun(['one' => $good, 'two' => $good, 'three' => $good], $this->folder);
    expect($passing['code'])->toBe(0)
        ->and(substr_count($passing['out'], 'PASS  '))->toBe(3);

    $failing = checkToolRun(['one' => $good, 'two' => 'echo "Tests: 1 failed, 2 passed"; exit(1);'], $this->folder);
    expect($failing['code'])->toBe(1)
        ->and($failing['out'])->toContain('PASS  one')
        ->and($failing['out'])->toMatch('/FAIL  two .*see build\/checks\/two\.log/');
});

it('skips a part this machine cannot run, which is a failure when it was asked for by name', function (array $named, int $code): void {
    $this->folder = temporaryDirectory('check');
    $ran = $this->folder.'/ran';
    $part = ['weight' => 1, 'tests' => true, 'commands' => [[PHP_BINARY, '-r', 'touch($argv[1]);', $ran]], 'missing' => 'no such thing here'];
    $out = fopen('php://memory', 'r+');

    expect(check_run(['one' => $part], $named, $this->folder, $this->folder.'/queue', 1, $out))->toBe($code);
    rewind($out);
    expect(stream_get_contents($out))->toMatch('/^SKIP  one .*no such thing here$/m')
        ->and(file_exists($ran))->toBeFalse();
})->with(['not named' => [[], 0], 'named' => [['one'], 1]]);

it('knows what this machine is missing', function (): void {
    $this->folder = temporaryDirectory('check');

    expect(check_parts($this->folder)['fixture']['missing'])->toContain('no fixture app')
        ->and(check_parts($this->folder)['coverage']['missing'] === null)->toBe(extension_loaded('pcov'));

    mkdir($this->folder.'/tests/fixture-app/app', recursive: true);
    expect(check_parts($this->folder)['fixture']['missing'])->toBeNull();
});

it('gives every part a temporary directory of its own and removes it', function (): void {
    $this->folder = temporaryDirectory('check');
    $php = 'echo getenv("TMPDIR"), "\n", is_dir(getenv("TMPDIR")) ? "Tests: 1 passed" : "";';

    $run = checkToolRun(['one' => $php, 'two' => $php], $this->folder);
    $directories = array_map(
        fn (string $part): string => strtok((string) file_get_contents($this->folder.'/build/checks/'.$part.'.log'), "\n"),
        ['one', 'two'],
    );

    expect($run['code'])->toBe(0)->and(array_unique($directories))->toHaveCount(2);
});

it('removes what a test locked, and nothing a link leads to', function (): void {
    $this->folder = temporaryDirectory('check');
    mkdir($this->folder.'/run/locked/inside', recursive: true);
    chmod($this->folder.'/run/locked', 0);
    mkdir($this->folder.'/kept');
    touch($this->folder.'/kept/file');
    symlink($this->folder.'/kept', $this->folder.'/run/link');

    check_remove($this->folder.'/run');

    expect(file_exists($this->folder.'/run'))->toBeFalse()
        ->and(file_exists($this->folder.'/kept/file'))->toBeTrue();
});

it('reads what a part came to', function (bool $tests, int $exit, string $log, string $verdict): void {
    expect(check_verdict($tests, $exit, $log)[0])->toBe($verdict);
})->with([
    'tests passed' => [true, 0, "  Tests:    2 skipped, 12 passed (30 assertions)\n", 'PASS'],
    'in colour' => [true, 0, "  \e[90mTests:\e[39m    \e[32;1m12 passed\e[39;22m (30 assertions)\n", 'PASS'],
    'tests failed' => [true, 1, "  Tests:    1 failed, 12 passed (30 assertions)\n", 'FAIL'],
    'nothing ran' => [true, 0, "  INFO  No tests found.\n", 'FAIL'],
    'everything skipped' => [true, 0, "  Tests:    233 skipped (0 assertions)\n", 'FAIL'],
    'coverage off its record' => [true, 1, "  Tests:    12 passed (30 assertions)\nSTALE core\n", 'FAIL'],
    'killed' => [true, -1, "  Tests:    12 passed (30 assertions)\n", 'FAIL'],
    'an analysis passed' => [false, 0, '', 'PASS'],
    'an analysis failed' => [false, 1, '', 'FAIL'],
]);

it('puts every test file in exactly one part', function (): void {
    $root = dirname(__DIR__, 2);
    $suites = [];
    foreach (simplexml_load_file($root.'/phpunit.xml')->testsuites->testsuite as $suite) {
        $suites[(string) $suite['name']] = (string) $suite->directory;
    }

    $places = [];
    foreach (check_parts($root) as $name => $part) {
        // `test:unit` leaves the fixture group out, which is spread across all of them, and coverage runs
        // them all again.
        if (! $part['tests'] || in_array($name, ['fixture', 'coverage'], true)) {
            continue;
        }
        $selection = (string) end($part['commands'][0]);
        array_push($places, ...str_starts_with($selection, '--testsuite=')
            ? array_map(static fn (string $suite): string => $suites[$suite], explode(',', substr($selection, 12)))
            : [$selection]);
    }

    $files = 0;
    foreach ($suites as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with((string) $file, 'Test.php')) {
                $files++;
                $path = substr((string) $file, strlen($root) + 1);
                expect(array_filter($places, static fn (string $place): bool => str_starts_with($path, $place.'/')))->toHaveCount(1, $path);
            }
        }
    }
    expect($files)->toBeGreaterThan(500);
});

it('refuses to run where it would rewrite the goldens instead of checking them', function (): void {
    $process = proc_open(
        [PHP_BINARY, dirname(__DIR__, 2).'/tools/check.php', 'nope'],
        [2 => ['pipe', 'w']],
        $pipes,
        null,
        ['DOCUCCINO_UPDATE_GOLDEN' => '1'] + getenv(),
    );

    expect($process)->toBeResource()
        ->and(stream_get_contents($pipes[2]))->toContain('DOCUCCINO_UPDATE_GOLDEN is set')
        ->and(proc_close($process))->toBe(2);
});

it('keeps its locks in a folder nobody else can reach', function (): void {
    $this->folder = temporaryDirectory('check');
    $own = check_private($this->folder.'/queue');
    expect(fileperms($own) & 0777)->toBe(0700)->and(check_private($own))->toBe($own);

    // Somebody else's: open to others, a link they planted, or simply not this user's.
    chmod($own, 0777);
    symlink($this->folder, $this->folder.'/link');
    foreach ([$own, $this->folder.'/link', '/'] as $folder) {
        expect(fn () => check_private($folder))->toThrow(RuntimeException::class);
    }
});

it('refuses a part there is none of', function (): void {
    $err = fopen('php://memory', 'r+');

    expect(check_main(['core', 'nope'], dirname(__DIR__, 2), $err))->toBe(2);
});
