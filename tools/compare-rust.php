<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/vendor/autoload.php';
require_once __DIR__.'/conventional-commit.php';
require_once __DIR__.'/compare-rust/documents.php';
require_once __DIR__.'/compare-rust/random.php';
require_once __DIR__.'/compare-rust/refused-documents.php';

use Docuccino\Core\Canonical\CanonicalJsonSerializer;
use Docuccino\Core\Document\UirDocument;
use Docuccino\Core\Emit\EmitOptions;
use Docuccino\Core\Emit\Formats;
use Docuccino\Core\Emit\ProvenanceLevel;
use Docuccino\Core\Support\JsonValue;

/*
 * `composer compare:rust [-- --random=N --seed=S --workers=W]`: writes many documents in every format with the PHP
 * core and with rust/core, and fails on any byte or diagnostic that is not the same. `-- <file>…` compares those
 * documents only. What it compares and how to read it is in rust/README.md.
 *
 * The documents are shared out between workers, `--part=<n>` being one of them.
 */

/**
 * The fewest documents of each kind, and outputs of each job, that count as a comparison. Few documents have a workflow,
 * and without one there is nothing in an Arazzo output.
 */
const FEWEST = ['fixture' => 150, 'bundle' => 5, 'odd' => 240, 'random' => 100, 'output' => 300, 'arazzo output' => 15];

/**
 * Where the PHP core stops and rust/core does not, so there is nothing to compare: why, the message of its error, and the
 * documents that show it. Random ones may too. Once PHP no longer stops, the comparison fails until the line is gone.
 */
const PHP_STOPS = [
    'PHP stops on a member named by a number in a schema of several types' => [
        '/SchemaKeywords::typesOf\(\): Argument #1 \(\$keyword\) must be of type string, int given/', ['odd/null-types', 'odd/type-list-numeric-key'],
    ],
    'PHP stops on a tag named by a number' => [
        '/Folders::parentOf\(\): Argument #2 \(\$name\) must be of type string, int given/', ['odd/postman-tag-number'],
    ],
    'PHP stops on a security scheme named by a number' => [
        '/Url::variable\(\): Argument #1 \(\$key\) must be of type string, int given/', ['odd/postman-scheme-number'],
    ],
    'PHP stops on a member named by a number in a `not` or a `contains`' => [
        '/SchemaExampleFactory::keyword\(\): Argument #1 \(\$keyword\) must be of type string, int given/', ['odd/postman-not-number'],
    ],
];

/**
 * Every output compared, by name: the format, rust/core's arguments and PHP's options.
 *
 * @return array<string, array{string, list<string>, EmitOptions}>
 */
function rust_jobs(): array
{
    $jobs = [];
    foreach (Formats::ids() as $format) {
        if ($format === 'full') {
            foreach (ProvenanceLevel::cases() as $level) {
                $jobs["full.$level->value"] = [$format, ['--provenance', $level->value], new EmitOptions(provenance: $level)];
            }

            continue;
        }
        $jobs[$format] = [$format, [], new EmitOptions];
        if ($format === 'postman') {
            $samples = ['date' => '2030-12-31', 'uuid' => '', 'color' => '#fff'];
            $jobs['postman.samples'] = [$format, ['--yaml', '--format-samples', json_encode($samples, JSON_THROW_ON_ERROR)], new EmitOptions(yaml: true, formatSamples: $samples)];

            continue;
        }
        if ($format === 'arazzo') {
            $jobs['arazzo.yaml'] = [$format, ['--yaml', '--source-url', 'api.yaml'], new EmitOptions(yaml: true, sourceUrl: 'api.yaml')];

            continue;
        }
        $jobs["$format.yaml"] = [$format, ['--yaml'], new EmitOptions(yaml: true)];
        $jobs["$format.ids"] = [$format, ['--keep-ids', '--mock-faker-key', 'x-faker'], new EmitOptions(keepIds: true, mockFakerKey: 'x-faker')];
    }

    return $jobs;
}

/**
 * How it went, the output or the reason there is none, and the diagnostics.
 *
 * @return array{string, string, string}
 */
function php_answer(string $json, string $format, EmitOptions $options): array
{
    $graph = json_decode($json, false, 512);
    if (! $graph instanceof stdClass) {
        return ['unread', json_last_error() === JSON_ERROR_NONE ? 'The document is not a JSON object.' : json_last_error_msg(), ''];
    }

    try {
        $result = Formats::emit($format, UirDocument::fromArray(array_map(JsonValue::normalize(...), get_object_vars($graph))), $options);

        return ['written', $result->output, (new CanonicalJsonSerializer)->serialize($result->report->toArray())];
    } catch (Error $stopped) {
        return ['stopped', $stopped->getMessage(), ''];
    } catch (Throwable $refused) {
        return ['refused', $refused->getMessage(), ''];
    }
}

/**
 * @param  array{resource, resource}  $rust
 * @param  list<string>  $arguments
 * @return array{string, string, string}
 */
function rust_answer(array $rust, string $json, string $format, array $arguments): array
{
    fwrite($rust[0], implode("\t", ['--format', $format, ...$arguments])."\n".strlen($json)."\n".$json);
    $head = explode(' ', trim((string) fgets($rust[1])));
    if (count($head) !== 3) {
        return ['stopped', 'rust/core ended without an answer', ''];
    }
    $read = static fn (int $length): string => $length === 0 ? '' : (string) stream_get_contents($rust[1], $length);

    return [$head[0], $read((int) $head[1]), $read((int) $head[2])];
}

/** The reason in {@see PHP_STOPS}, or null for an error nobody knows about or a document that should not cause it. */
function why_php_stops(string $document, string $error): ?string
{
    foreach (PHP_STOPS as $why => [$message, $documents]) {
        if (preg_match($message, $error) === 1 && (str_starts_with($document, 'random/') || in_array($document, $documents, true))) {
            return $why;
        }
    }

    return null;
}

/** Both sides of the first byte that differs. */
function first_difference(string $php, string $rust): string
{
    $at = strspn($php ^ $rust, "\0");
    $around = static fn (string $text): string => (string) json_encode(substr($text, max(0, $at - 60), 160), JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);

    return "at byte $at\n    PHP:  ".$around($php)."\n    Rust: ".$around($rust);
}

/**
 * Compares one worker's share of the documents and prints what it found as JSON.
 *
 * @param  iterable<string, string>  $documents
 */
function compare_part(iterable $documents, string $batch, string $keep): void
{
    ini_set('memory_limit', '1G');
    // What PHP warns about on the way is not compared, and its last words are kept below.
    ini_set('display_errors', '0');
    ini_set('log_errors', '0');
    $found = ['documents' => [], 'outputs' => [], 'refused as listed' => 0, 'left out' => [], 'differences' => []];
    $refused = refused_documents();
    $current = '';
    // PHP cannot catch its own memory running out, so the worker's last words name the document.
    register_shutdown_function(static function () use (&$found, &$current): void {
        if ($current !== '') {
            ini_set('memory_limit', '-1');
            $found['differences'][] = $current.': PHP ended: '.(error_get_last()['message'] ?? 'no reason given');
        }
        echo json_encode($found, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    });

    $process = proc_open([$batch], [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes);
    foreach ($documents as $name => $json) {
        $kind = str_contains($name, '/') ? strtok($name, '/') : $name;
        $found['documents'][$kind] = ($found['documents'][$kind] ?? 0) + 1;
        [, $reason, $never_written] = $refused[$name] ?? ['', '', []];
        $endless = $kind === 'random' && a_media_type_holds_itself($json);
        foreach (rust_jobs() as $job => [$format, $arguments, $options]) {
            $current = "$name as $job";
            if ($endless && in_array($format, ['openapi-3.1', 'openapi-3.0'], true)) {
                $found['left out'][ENDLESS] = ($found['left out'][ENDLESS] ?? 0) + 1;

                continue;
            }
            $rust = rust_answer($pipes, $json, $format, $arguments);
            // PHP would use up its memory, or hours, so the list says what the answer is.
            $listed = in_array($job, $never_written, true);
            if ($listed && $rust === ['refused', $reason, '']) {
                $found['refused as listed']++;

                continue;
            }
            $php = $listed ? ['refused', $reason, ''] : php_answer($json, $format, $options);
            $known = $php[0] === 'stopped' ? why_php_stops($name, $php[1]) : null;
            if ($known !== null) {
                $found['left out'][$known] = ($found['left out'][$known] ?? 0) + 1;
            } elseif ($php === $rust && $php[0] !== 'stopped') {
                $how = $php[0] === 'written' && $php[1] === '' ? 'empty' : $php[0];
                $found['outputs'][$job][$how] = ($found['outputs'][$job][$how] ?? 0) + 1;
            } else {
                $part = $php[0] !== $rust[0] || $php[0] === 'stopped' ? 0 : ($php[1] !== $rust[1] ? 1 : 2);
                $file = $keep.'/'.preg_replace('/[^\w.-]+/', '-', $name).(str_ends_with($name, '.json') ? '' : '.json');
                is_dir($keep) || @mkdir($keep, 0777, true);
                file_put_contents($file, $json);
                $found['differences'][] = "$current: ".['how it went', 'the output', 'the diagnostics'][$part].' '
                    .first_difference($part === 0 ? "$php[0]: $php[1]" : $php[$part], $part === 0 ? "$rust[0]: $rust[1]" : $rust[$part])."\n    $file";
                if ($rust[0] === 'stopped') {
                    proc_close($process);
                    $process = proc_open([$batch], [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes);
                }
            }
        }
        $current = '';
    }
}

/** @return Generator<string, string> */
function documents_to_compare(string $root, int $random, int $seed, int $part, int $workers): Generator
{
    $documents = [...fixture_documents($root), ...bundle_documents($root), ...odd_documents(), ...array_map(static fn (array $refused): string => $refused[0], refused_documents())];
    $at = 0;
    foreach ($documents as $name => $json) {
        if ($at++ % $workers === $part) {
            // The packages' fixtures are one kind.
            yield preg_replace('~^(core|laravel|inference-phpstan)/~', 'fixture/$1/', $name) => $json;
        }
    }

    // Cutting down a document nested hundreds deep leaves it as deep, and hardly anything is written of it.
    $from = array_filter($documents, static fn (string $json, string $name): bool => ! str_starts_with($name, 'odd/depth') && ! str_starts_with($name, 'refused/') && json_decode($json) instanceof stdClass, ARRAY_FILTER_USE_BOTH);
    for ($number = $part; $number < $random; $number += $workers) {
        yield "random/$seed-$number" => random_document(array_values($from), $seed, $number);
    }
}

/** Adds up what the workers counted. */
function add_counts(array $a, array $b): array
{
    foreach ($b as $key => $value) {
        $a[$key] = is_array($value) ? add_counts($a[$key] ?? [], $value) : ($a[$key] ?? 0) + $value;
    }

    return $a;
}

/** @return list<string> what there was too little of */
function too_few(array $found, int $random): array
{
    $short = [];
    foreach (['fixture' => FEWEST['fixture'], 'bundle' => FEWEST['bundle'], 'odd' => FEWEST['odd'], 'random' => max(FEWEST['random'], $random)] as $kind => $fewest) {
        $count = $found['documents'][$kind] ?? 0;
        if ($count < $fewest) {
            $short[] = "$count $kind documents, and there should be $fewest";
        }
    }
    foreach (array_keys(rust_jobs()) as $job) {
        $count = $found['outputs'][$job]['written'] ?? 0;
        $fewest = FEWEST[str_starts_with($job, 'arazzo') ? 'arazzo output' : 'output'];
        if ($count < $fewest) {
            $short[] = "$count outputs of $job, and there should be $fewest";
        }
    }

    foreach (array_keys(PHP_STOPS) as $why) {
        if (($found['left out'][$why] ?? 0) === 0) {
            $short[] = "nothing was left out because $why, so take that out of PHP_STOPS";
        }
    }
    $refusals = array_sum(array_map(static fn (array $refused): int => count($refused[2]), refused_documents()));
    $count = $found['refused as listed'] ?? 0;
    if ($count !== $refusals) {
        $short[] = "$count outputs refused as listed, and there should be exactly $refusals";
    }

    return $short;
}

if (conventional_is_entry_script(__FILE__)) {
    $root = dirname(__DIR__);
    $options = ['random' => 1000, 'seed' => 1, 'workers' => 4, 'part' => null];
    $files = [];
    foreach (array_slice($argv, 1) as $argument) {
        if (preg_match('/^--(random|seed|workers|part)=(\d+)$/', $argument, $match) === 1) {
            $options[$match[1]] = (int) $match[2];
        } elseif (is_file($argument)) {
            $files[] = $argument;
        } else {
            fwrite(STDERR, "$argument is neither a file nor one of --random=, --seed= and --workers=.\n");
            exit(2);
        }
    }
    ['random' => $random, 'seed' => $seed, 'workers' => $workers, 'part' => $part] = $options;
    $workers = $files === [] ? max(1, $workers) : 1;
    $batch = (getenv('CARGO_TARGET_DIR') ?: "$root/rust/core/target").'/release/examples/batch'.(PHP_OS_FAMILY === 'Windows' ? '.exe' : '');

    if ($part !== null) {
        $documents = $files === []
            ? documents_to_compare($root, $random, $seed, $part, $workers)
            : array_combine($files, array_map(file_get_contents(...), $files));
        compare_part($documents, $batch, "$root/build/compare-rust");
        exit(0);
    }

    passthru('cargo build --quiet --release --locked --example batch --manifest-path '.escapeshellarg("$root/rust/core/Cargo.toml"), $status);
    if ($status !== 0) {
        fwrite(STDERR, "rust/core does not build, or cargo is not on the PATH.\n");
        exit(2);
    }

    $running = [];
    for ($part = 0; $part < $workers; $part++) {
        $command = [PHP_BINARY, '-d', 'pcov.enabled=0', __FILE__, "--part=$part", "--random=$random", "--seed=$seed", "--workers=$workers", ...$files];
        $running[] = [proc_open($command, [1 => ['pipe', 'w']], $pipes), $pipes[1]];
    }
    $found = ['documents' => [], 'outputs' => [], 'refused as listed' => 0, 'left out' => []];
    $differences = [];
    foreach ($running as [$process, $output]) {
        $answer = json_decode((string) stream_get_contents($output), true);
        proc_close($process);
        $differences = [...$differences, ...($answer['differences'] ?? ['a worker ended without an answer'])];
        unset($answer['differences']);
        $found = add_counts($found, $answer ?? []);
    }

    foreach (array_slice($differences, 0, 20) as $difference) {
        echo "DIFFERENT $difference\n";
    }
    $compared = array_sum(array_map(array_sum(...), $found['outputs']));
    printf("%d documents (%s), %d outputs the same, %d different.\n", array_sum($found['documents']), http_build_query($found['documents'], '', ', '), $compared, count($differences));
    foreach ($found['outputs'] as $job => $counts) {
        printf("  %-18s %s\n", $job, http_build_query($counts, '', ', '));
    }
    echo 'Refused '.$found['refused as listed'].", each one listed in compare-rust/refused-documents.php.\n";
    foreach ($found['left out'] as $why => $count) {
        echo "Left out $count: $why.\n";
    }
    $short = $files === [] ? too_few($found, $random) : [];
    foreach ($short as $message) {
        echo "TOO FEW: $message.\n";
    }
    exit($differences === [] && $short === [] ? 0 : 1);
}
