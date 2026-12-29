<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

/** Runs the guard as Claude Code does: the call as JSON on stdin, refused by exit code 2 with the reason on stderr. */
$guard = static function (string $command): array {
    $root = dirname(__DIR__, 2);
    $process = new Process([PHP_BINARY, $root.'/.claude/hooks/guard.php'], $root, input: (string) json_encode(['tool_name' => 'Bash', 'tool_input' => ['command' => $command], 'cwd' => $root]));
    $process->run();

    return [$process->getExitCode(), $process->getErrorOutput()];
};

it('refuses a command that is always a mistake here', function (string $command, string $why) use ($guard): void {
    [$exit, $said] = $guard($command);

    expect($exit)->toBe(2)->and($said)->toContain($why);
})->with([
    'pest alone' => ['vendor/bin/pest', '--parallel'],
    'one filter' => ['vendor/bin/pest --filter=Foo', '--parallel'],
    'with settings in front' => ['TMPDIR=/tmp/x php -d memory_limit=2G vendor/bin/pest --testsuite=core', '--parallel'],
    'after another command' => ['cd php && ../vendor/bin/pest --filter=Foo 2>&1 | tail -5', '--parallel'],
    'a file named to checkout' => ['git checkout composer.json', 'uncommitted work'],
    'everything' => ['git checkout .', 'uncommitted work'],
    'after a double dash' => ['git status; git checkout HEAD -- gone.php', 'uncommitted work'],
    'in another folder' => ['git -C tools checkout changelog.php', 'uncommitted work'],
    'after moving to a folder' => ['cd tools && git checkout changelog.php', 'uncommitted work'],
    'a quoted folder' => ['git -C "tools" checkout changelog.php', 'uncommitted work'],
    'by force' => ['git checkout -f main', 'uncommitted work'],
    'under a time limit' => ['timeout 60 vendor/bin/pest', '--parallel'],
    'restore' => ['git restore composer.json', 'uncommitted work'],
    'restore of both' => ['git restore --staged --worktree composer.json', 'uncommitted work'],
]);

it('lets other commands through', function (string $command) use ($guard): void {
    expect($guard($command))->toBe([0, '']);
})->with([
    'pest in parallel' => 'vendor/bin/pest --parallel --filter=Foo',
    'a composer script' => 'composer test:unit',
    'the type coverage' => 'php -d grpc.enable_fork_support=1 vendor/bin/pest --type-coverage --min=100',
    'pest only mentioned' => 'grep -rn "vendor/bin/pest" docs',
    'over two lines' => "vendor/bin/pest \\\n  --parallel --filter=Foo",
    'after a redirection' => 'vendor/bin/pest 2>&1 --parallel',
    'the short option' => 'vendor/bin/pest -p',
    'a message that names it' => "git commit -m 'run it;\nvendor/bin/pest'",
    'a file that names it' => "cat > notes.md <<'E'\nvendor/bin/pest\ngit checkout .\nE\nls",
    'a branch' => 'git checkout main',
    'a branch named like a folder' => 'git checkout docs/some-branch',
    'a new branch' => 'git checkout -b tools',
    'one side of a conflict' => 'git checkout --theirs composer.lock',
    'unstaging' => 'git restore --staged composer.json',
]);

it('stays out of the way of anything it cannot read', function (string $input): void {
    $process = new Process([PHP_BINARY, dirname(__DIR__, 2).'/.claude/hooks/guard.php'], input: $input);

    expect($process->run())->toBe(0);
})->with(['nothing' => '', 'no JSON' => 'x', 'no command' => '{"tool_name":"Bash","tool_input":{}}']);

it('commits only the shared part of .claude', function (): void {
    $tracked = array_filter(explode("\n", (new Process(['git', 'ls-files', '.claude'], dirname(__DIR__, 2)))->mustRun()->getOutput()));

    expect($tracked)->not->toBeEmpty();
    foreach ($tracked as $file) {
        expect($file)->toMatch('~^\.claude/(settings\.json|hooks/guard\.php|agents/[a-z-]+\.md|skills/[a-z-]+/SKILL\.md)$~');
    }
});

it('ignores what is local', function (string $path): void {
    expect((new Process(['git', 'check-ignore', '-q', $path], dirname(__DIR__, 2)))->run())->toBe(0);
})->with(['.claude/settings.local.json', '.claude/worktrees/x/composer.json', '.claude/anything-new', '.claude/hooks/.env']);
