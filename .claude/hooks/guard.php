<?php

declare(strict_types=1);

/**
 * Refuses the few commands that are always a mistake in this repository, and says what to do instead.
 *
 * Claude Code runs it before each command, with the call as JSON on stdin. It reads the text of a
 * command, not what a script goes on to do, so it catches slips and CI stays the gate. It only ever reads.
 */
function guard_command(string $command, string $directory): ?string
{
    foreach (guard_parts($command) as $part) {
        // What may stand in front of a program: a bracket, variables, a time limit, and php with its settings.
        $part = (string) preg_replace('~^[\s({]*(\w+=\S*\s+)*(timeout\s+\S+\s+)?~', '', $part);
        $program = (string) preg_replace('~^php(\s+-d\s*\S+)*\s+~', '', $part);

        if (preg_match('~^\S*vendor/bin/pest(\s|$)~', $program) === 1
            && preg_match('~\s(--parallel|-p|--type-coverage|--help|--version|--list-\S+)(\s|=|$)~', $program) !== 1) {
            return 'Run pest with --parallel, for one file or one filter too: it is several times faster and is how CI runs it (CLAUDE.md, "Dev commands"). It hides what a test prints, so have the test write that to a file.';
        }

        if (preg_match('~^cd\s+(\S+)~', $part, $cd) === 1) {
            $directory = guard_path($cd[1], $directory);
        }

        if (preg_match('~^git(?:\s+-C\s+("[^"]*"|\'[^\']*\'|\S+))?\s+(checkout|restore)\s+(.+)$~', $part, $git) === 1
            && guard_discards($git[2], preg_split('~\s+~', trim($git[3])) ?: [], guard_path($git[1], $directory))) {
            return 'This throws away uncommitted work, which may be somebody else\'s, and git cannot bring it back. Copy the files aside first and undo your own change with an edit (CLAUDE.md, "One working tree, one branch, one writer").';
        }
    }

    return null;
}

/**
 * The commands of a line, one by one. Text a command is given, quoted or as a heredoc, is not a command.
 *
 * @return list<string>
 */
function guard_parts(string $command): array
{
    $command = (string) preg_replace(['~\\\\\n~', '~<<-?\s*(["\']?)(\w+)\1([^\n]*)\n(?:.*?\n)?\s*\2(?=\n|$)~s', '~\d?>&\d?~'], [' ', '$3', ' '], $command);
    $command = (string) preg_replace_callback('~"[^"]*"|\'[^\']*\'~', static fn (array $quoted): string => strtr($quoted[0], ";|&\n", '    '), $command);

    return preg_split('~[;|&\n]+~', $command) ?: [];
}

function guard_path(string $path, string $directory): string
{
    $path = trim($path, '"\'');

    return $path === '' || $path[0] === '/' ? ($path === '' ? $directory : $path) : $directory.'/'.$path;
}

/** @param list<string> $arguments */
function guard_discards(string $verb, array $arguments, string $directory): bool
{
    if ($verb === 'restore') {
        return array_intersect($arguments, ['--staged', '-S']) === [] || array_intersect($arguments, ['--worktree', '-W']) !== [];
    }

    // Taking one side of a conflict, or starting a branch, throws nothing away.
    if (array_intersect($arguments, ['--ours', '--theirs', '-b', '-B', '--orphan']) !== []) {
        return false;
    }

    if (array_intersect($arguments, ['-f', '--force']) !== []) {
        return true;
    }

    if (in_array('--', $arguments, true)) {
        return end($arguments) !== '--';
    }

    foreach ($arguments as $argument) {
        if (! str_starts_with($argument, '-') && file_exists(guard_path($argument, $directory))) {
            return true;
        }
    }

    return false;
}

$call = json_decode((string) stream_get_contents(STDIN), true);
$command = is_array($call) && is_array($call['tool_input'] ?? null) ? $call['tool_input']['command'] ?? null : null;
if (! is_string($command)) {
    exit(0);
}

$refusal = guard_command($command, is_string($call['cwd'] ?? null) ? $call['cwd'] : (string) getcwd());
if ($refusal !== null) {
    fwrite(STDERR, $refusal."\n");
    exit(2);
}
