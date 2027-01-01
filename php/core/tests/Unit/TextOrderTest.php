<?php

declare(strict_types=1);

use Docuccino\Core\Canonical\Canonicalizer;
use Docuccino\Core\Support\Arr;
use Docuccino\Core\Support\Json;

// PHP's own comparison puts 9 before 10, 10 before 1a and 1a before 9, and ties 10 with 1e1, so what it sorts depends on
// the order it was given in.
dataset('the same four names, in several orders', [
    [['9', '10', '1a', '1e1']],
    [['1a', '1e1', '10', '9']],
    [['1e1', '10', '9', '1a']],
    [['10', '1a', '9', '1e1']],
]);

it('publishes parameters named by numbers in one order', function (array $names): void {
    $operation = ['parameters' => array_map(static fn (string $name): array => ['name' => $name, 'in' => 'query', 'schema' => ['type' => 'string']], $names)];
    $document = (new Canonicalizer)->canonicalize(['openapi' => '3.2.0', 'paths' => ['/a' => ['get' => $operation]]]);

    expect(array_column($document['paths']['/a']['get']['parameters'], 'name'))->toBe(['10', '1a', '1e1', '9']);
})->with('the same four names, in several orders');

it('has one fingerprint for the same members', function (array $names): void {
    expect(Json::stable(array_fill_keys($names, true)))->toBe('{"10":true,"1a":true,"1e1":true,"9":true}');
})->with('the same four names, in several orders');

it('compares rows column by column', function (array $a, array $b, int $order): void {
    expect(Arr::compare($a, $b) <=> 0)->toBe($order)
        ->and(Arr::compare($b, $a) <=> 0)->toBe(-$order);
})->with([
    'text by its bytes' => [['10'], ['9'], -1],
    'numbers as numbers' => [[9], [10], -1],
    'the first that differs' => [[1, 'b', 1], [1, 'a', 2], 1],
    'two alike' => [[1, 'a'], [1, 'a'], 0],
]);

it('states how every sort compares', function (): void {
    $sorts = 0;
    $unstated = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/src', FilesystemIterator::SKIP_DOTS)) as $file) {
        preg_match_all('/(?<![\w>:$]|function )(?:a|k|r|ar|kr)?sort\((?:[^()]|\([^()]*\))*\)/', (string) file_get_contents((string) $file), $calls);
        $sorts += count($calls[0]);
        $unstated = [...$unstated, ...array_filter($calls[0], static fn (string $call): bool => ! str_contains($call, 'SORT_'))];
    }

    expect($sorts)->toBeGreaterThan(100)
        ->and($unstated)->toBe([]);
});
