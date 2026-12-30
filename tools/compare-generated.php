<?php

declare(strict_types=1);

use Docuccino\Core\Inference\ActionAnalysis;
use Docuccino\Core\Inference\DType\ClassT;
use Docuccino\Core\Inference\DType\ScalarT;
use Docuccino\Core\Inference\ReturnSite;
use Docuccino\Core\Inference\SourceLocation;
use Docuccino\Core\Inference\TypeEngine;
use Docuccino\Laravel\Tests\Fixtures\ApiResources\ArticleJsonApiResource;
use Docuccino\Laravel\Tests\Fixtures\ApiResources\ArticleResource;
use Docuccino\Laravel\Tests\Support\BuildSettings;
use Docuccino\Laravel\Tests\Support\TraceScript;
use Docuccino\Laravel\Tests\Support\WorkbenchEngine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Spatie\QueryBuilder\QueryBuilder;
use Workbench\App\Models\Form;

require_once __DIR__.'/compare.php';

/*
 * `composer compare:generated`: what it does and how to read it is in docs/testing.md, "Comparing
 * generated actions".
 *
 * An action is data until it is written out: the route's shape, what its body reads, and the attributes
 * on its class and its method, each a name and its arguments as source.
 */

const GENERATED_ACTIONS = 500;

const GENERATED_BODIES = [
    'nothing' => 'return null;',
    'filters' => "return \\Spatie\\QueryBuilder\\QueryBuilder::for(\\Workbench\\App\\Models\\Form::class)->allowedFilters(['name', \\Spatie\\QueryBuilder\\AllowedFilter::exact('status')])->allowedSorts(['name'])->get();",
    'paginate' => "return \\Docuccino\\Laravel\\Tests\\Fixtures\\ApiResources\\ArticleResource::collection(\\Workbench\\App\\Models\\Form::query()->paginate(\$request->integer('per_page', 25)));",
    'page' => "return \\Workbench\\App\\Models\\Form::query()->paginate(\$request->integer('per_page', 25));",
    'header' => "\$request->header('X-Tenant');\n\n        return null;",
    'resource' => 'return new \\Docuccino\\Laravel\\Tests\\Fixtures\\ApiResources\\ArticleJsonApiResource(null);',
];

const GENERATED_ROUTES = ['plain', 'number', 'in', 'optional', 'post'];

/** Which arguments an attribute may be given, each with the chance in a hundred that it is. */
const GENERATED_ATTRIBUTES = [
    'QueryParameter' => ['type' => 60, 'description' => 30, 'format' => 15, 'required' => 40, 'default' => 30, 'example' => 25],
    'HeaderParameter' => ['type' => 60, 'description' => 30, 'format' => 15, 'required' => 40, 'example' => 25],
    'CookieParameter' => ['type' => 60, 'description' => 30, 'format' => 15, 'required' => 40, 'example' => 25],
    'PathParameter' => ['type' => 60, 'description' => 30, 'format' => 15, 'example' => 25],
    'BodyParameter' => ['type' => 60, 'description' => 30, 'format' => 15, 'required' => 40, 'example' => 25],
    'IgnoreParam' => ['in' => 60],
    'IgnoreResponse' => [],
    'Response' => ['type' => 60, 'description' => 40, 'mediaType' => 15],
    'ResponseHeader' => ['type' => 60, 'description' => 30, 'status' => 30, 'required' => 30],
];

/**
 * What the first argument of each is picked from. Few names, so that several attributes meet on one, and
 * the query's are those the body already publishes: a declaration nothing contests has little to get wrong.
 */
const GENERATED_NAMES = [
    'HeaderParameter' => ["'X-Tenant'", "'x-tenant'", "'X-Trace'"],
    'CookieParameter' => ["'theme'", "'page'"],
    'PathParameter' => ["'item'", "'item'", "'missing'"],
    'BodyParameter' => ["'name'", "'name'", "'tags'"],
    'IgnoreResponse' => ['200', '404', '422'],
    'Response' => ['200', '201', '204', '404', '422'],
    'ResponseHeader' => ["'X-Trace'", "'x-trace'", "'Location'"],
];

const GENERATED_QUERY_NAMES = [
    'nothing' => ["'search'", "'search[a]'", "'filter'", "'filter[a]'"],
    'filters' => ["'filter'", "'filter'", "'filter[status]'", "'filter[new]'", "'filter[a][b]'", "'sort'"],
    'paginate' => ["'page'", "'per_page'", "'page[size]'", "'page[number]'"],
    'page' => ["'page'", "'per_page'", "'page[size]'", "'page[number]'"],
    'header' => ["'X-Tenant'", "'search'"],
    'resource' => ["'include'", "'fields'", "'fields[articles]'"],
];

/** The object shape is there twice, having members of its own to lose. */
const GENERATED_VALUES = [
    'type' => ["'int'", "'string'", "'bool'", "'int|null'", "'\"a\"|\"b\"'", "'list<string>'", "'array<string, string>'", "'array{x: int, y?: int}'", "'array{x: int, y?: int}'", "'mixed'", "'int<1, 10>'", '\\Workbench\\App\\Enums\\WidgetStatus::class'],
    'description' => ["'One.'", "'Two.'", "''"],
    'format' => ["'uuid'", "'date'"],
    'required' => ['true', 'false'],
    'default' => ['3', "'x'", 'false', '[]', '1.5'],
    'example' => ['5', "'e'", "['a' => 'b']", '[]', "''"],
    'in' => ["'query'", "'header'", "'cookie'", "'path'"],
    'mediaType' => ["'application/json'", "'text/csv'"],
    'status' => ['201', '404'],
];

/**
 * The seed's actions, each followed by itself with its attributes in another order.
 *
 * @return list<array{route: string, body: string, class: list<array{0: string, 1: list<string>}>, method: list<array{0: string, 1: list<string>}>}>
 */
function generated_actions(int $seed, int $count = GENERATED_ACTIONS): array
{
    $random = new Randomizer(new Mt19937($seed));
    $pick = static fn (array $from): mixed => $from[$random->getInt(0, count($from) - 1)];
    // Query parameters most often, having the most to disagree about.
    $kinds = [...array_keys(GENERATED_ATTRIBUTES), ...array_fill(0, 5, 'QueryParameter')];

    $attributes = static function (string $body, int $most) use ($random, $pick, $kinds): array {
        $attributes = [];
        for ($left = $random->getInt(0, $most); $left > 0; $left--) {
            $kind = $pick($kinds);
            $arguments = [$pick(match ($kind) {
                'QueryParameter' => GENERATED_QUERY_NAMES[$body],
                'IgnoreParam' => [...GENERATED_QUERY_NAMES[$body], "'X-Tenant'", "'theme'", "'item'"],
                default => GENERATED_NAMES[$kind],
            })];
            foreach (GENERATED_ATTRIBUTES[$kind] as $argument => $chance) {
                if ($random->getInt(1, 100) <= $chance) {
                    $arguments[] = $argument.': '.$pick(GENERATED_VALUES[$argument]);
                }
            }
            $attributes[] = [$kind, $arguments];
        }

        return $attributes;
    };

    $actions = [];
    for ($number = 0; $number < $count; $number++) {
        $body = $pick(array_keys(GENERATED_BODIES));
        $action = ['route' => $pick(GENERATED_ROUTES), 'body' => $body, 'class' => $attributes($body, 3), 'method' => $attributes($body, 6)];
        $actions[] = $action;
        $actions[] = ['class' => $random->shuffleArray($action['class']), 'method' => $random->shuffleArray($action['method'])] + $action;
    }

    return $actions;
}

/** The controller an action is, as source. */
function generated_source(array $action, int $number): string
{
    $lines = static fn (array $attributes, string $indent): string => implode('', array_map(
        static fn (array $attribute): string => sprintf("%s#[\\Docuccino\\Attributes\\%s(%s)]\n", $indent, $attribute[0], implode(', ', $attribute[1])),
        $attributes,
    ));

    return "<?php\n\ndeclare(strict_types=1);\n\nnamespace Docuccino\\Generated;\n\n"
        .$lines($action['class'], '').'final class A'.$number."Controller\n{\n"
        .$lines($action['method'], '    ')
        ."    public function show(\\Illuminate\\Http\\Request \$request, ?string \$item = null): mixed\n    {\n        "
        .GENERATED_BODIES[$action['body']]."\n    }\n}\n";
}

/** How much there is to read in an action. */
function generated_size(array $action): int
{
    $size = (int) ($action['route'] !== 'plain') + (int) ($action['body'] !== 'nothing');
    foreach ([...$action['class'], ...$action['method']] as [, $arguments]) {
        $size += 1 + count($arguments);
    }

    return $size;
}

/**
 * Every action that says one thing less than this one.
 *
 * @return list<array{route: string, body: string, class: list<array{0: string, 1: list<string>}>, method: list<array{0: string, 1: list<string>}>}>
 */
function generated_smaller(array $action): array
{
    $smaller = [];
    foreach (['class', 'method'] as $level) {
        foreach ($action[$level] as $index => [, $arguments]) {
            $without = $action;
            array_splice($without[$level], $index, 1);
            $smaller[] = $without;
            // The first argument is the name, which an attribute is nothing without.
            for ($argument = 1; $argument < count($arguments); $argument++) {
                $without = $action;
                array_splice($without[$level][$index][1], $argument, 1);
                $smaller[] = $without;
            }
        }
    }
    foreach (['body' => 'nothing', 'route' => 'plain'] as $part => $least) {
        if ($action[$part] !== $least) {
            $smaller[] = [$part => $least] + $action;
        }
    }

    return $smaller;
}

/**
 * Reduces an action for as long as something smaller still differs. `$differing` is handed the
 * candidates together, since one build answers for all of them.
 *
 * @param  callable(list<array<string, mixed>>): list<int>  $differing  the positions of those that differ
 */
function generated_reduce(array $action, callable $differing): array
{
    while (($candidates = generated_smaller($action)) !== [] && ($still = $differing($candidates)) !== []) {
        $action = $candidates[$still[0]];
    }

    return $action;
}

/**
 * Where two decoded values part, as pointer => [base, new].
 *
 * @return array<string, array{0: mixed, 1: mixed}>
 */
function generated_differences(mixed $base, mixed $new, string $at = ''): array
{
    if ($base === $new || json_encode($base, JSON_PRESERVE_ZERO_FRACTION) === json_encode($new, JSON_PRESERVE_ZERO_FRACTION)) {
        return [];
    }
    if (! (is_array($base) && is_array($new)) && ! ($base instanceof stdClass && $new instanceof stdClass)) {
        return [$at => [$base, $new]];
    }

    [$base, $new] = [(array) $base, (array) $new];
    $found = [];
    foreach (array_keys($base + $new) as $key) {
        $found += match (true) {
            ! array_key_exists($key, $base) => [$at.'/'.$key => ['(absent)', $new[$key]]],
            ! array_key_exists($key, $new) => [$at.'/'.$key => [$base[$key], '(absent)']],
            default => generated_differences($base[$key], $new[$key], $at.'/'.$key),
        };
    }

    // The same members in another order.
    return $found ?: [$at.' (order)' => [array_keys($base), array_keys($new)]];
}

/**
 * What each checkout makes of these actions, one build each.
 *
 * @param  array{base: string, new: string}  $checkouts
 * @return array<'base'|'new', array{actions: list<stdClass>, rest: stdClass}>
 */
function generated_build(array $actions, array $checkouts, string $folder): array
{
    check_remove($folder);
    mkdir($folder, 0755, true);
    file_put_contents($folder.'/actions.json', json_encode($actions, JSON_THROW_ON_ERROR));
    foreach ($actions as $number => $action) {
        file_put_contents($folder.'/A'.$number.'Controller.php', generated_source($action, $number));
    }

    $answers = [];
    foreach (compare_children(__FILE__, $checkouts, $folder) as $side => $answer) {
        // An action no document holds would compare equal to itself without having been compared at all.
        if (array_keys((array) $answer->actions) !== array_keys($actions)) {
            throw new RuntimeException('FAILED: the build with '.$checkouts[$side].' does not document every action');
        }
        $answers[$side] = ['actions' => (array) $answer->actions, 'rest' => $answer->rest];
    }

    return $answers;
}

/**
 * The other end of generated_build(), in a process with one checkout's classes. Each action is documented
 * twice, with a query's filters published one by one and as one object.
 *
 * @return array{actions: array<int, mixed>, rest: array<string, mixed>}
 */
function generated_documents(string $checkout, string $folder): array
{
    compare_boot($checkout);

    $analyses = $traces = [];
    foreach (json_decode((string) file_get_contents($folder.'/actions.json'), true, flags: JSON_THROW_ON_ERROR) as $number => $action) {
        $file = $folder.'/A'.$number.'Controller.php';
        $class = 'Docuccino\\Generated\\A'.$number.'Controller';
        require $file;

        // The return types the real engine would infer from the body, and its walk over that body.
        $returns = match ($action['body']) {
            'resource' => new ClassT(ArticleJsonApiResource::class),
            'paginate' => new ClassT(AnonymousResourceCollection::class, [new ClassT(ArticleResource::class)]),
            'page' => new ClassT(LengthAwarePaginator::class, [ScalarT::int(), new ClassT(Form::class)]),
            default => null,
        };
        if ($returns !== null) {
            $analyses[$class.'::show'] = new ActionAnalysis(returns: [new ReturnSite($returns, new SourceLocation(''))]);
        }
        $traces[$class.'::show'] = TraceScript::forMethod(
            $file,
            $class,
            'show',
            ['request' => new ClassT(Request::class)],
            in_array($action['body'], ['paginate', 'page'], true) ? Builder::class : QueryBuilder::class,
        );

        $path = 'api/generated/'.$number.'/'.($action['route'] === 'optional' ? '{item?}' : '{item}');
        $route = app('router')->match([$action['route'] === 'post' ? 'POST' : 'GET'], $path, [$class, 'show']);
        match ($action['route']) {
            'number' => $route->whereNumber('item'),
            'in' => $route->whereIn('item', ['draft', 'published']),
            default => null,
        };
    }

    app()->instance(TypeEngine::class, WorkbenchEngine::make(analysisOverrides: $analyses, traceOverrides: $traces));

    $answers = [];
    foreach (['bracketed', 'deepObject'] as $filters) {
        BuildSettings::documents([$filters => [
            'info' => ['title' => 'Generated', 'version' => '1.0.0'],
            'routes' => ['include' => ['api/generated/*']],
            'representation' => ['filters' => $filters],
        ]]);
        [$document, $diagnostics] = compare_build($filters);

        // Decoded to objects, which keep an empty map apart from an empty list.
        $document = json_decode($document, flags: JSON_THROW_ON_ERROR);
        foreach ($document->paths as $path => $operations) {
            $answers['actions'][explode('/', $path)[3]][$filters]['paths'][$path] = $operations;
        }
        unset($document->paths);
        $answers['rest'][$filters]['document'] = $document;

        foreach (json_decode($diagnostics, flags: JSON_THROW_ON_ERROR) as $diagnostic) {
            $number = generated_number(($diagnostic->routeSignature ?? '').' '.$diagnostic->message);
            if ($number === null) {
                $answers['rest'][$filters]['diagnostics'][] = $diagnostic;
            } else {
                $answers['actions'][$number][$filters]['diagnostics'][] = $diagnostic;
            }
        }
    }

    // In the order they were written, whatever order the document sorts paths in.
    ksort($answers['actions']);

    return $answers;
}

/** Which action a diagnostic is about, by the route or the JSON pointer in it. */
function generated_number(string $text): ?int
{
    return preg_match('#(?:/|~1)api(?:/|~1)generated(?:/|~1)(\d+)(?!\d)#', $text, $of) === 1 ? (int) $of[1] : null;
}

/** Whether a checkout made something of an action, rather than leaving a skeleton where its build failed. */
function generated_documented(stdClass $action): bool
{
    foreach ($action as $made) {
        foreach ($made->diagnostics ?? [] as $diagnostic) {
            if ($diagnostic->code === 'route.build-failed') {
                return false;
            }
        }
        foreach ($made->paths ?? [] as $operations) {
            foreach ($operations as $operation) {
                if (($operation->parameters ?? []) !== []) {
                    return true;
                }
            }
        }
    }

    return false;
}

/**
 * Refuses an answer in which many actions failed on both sides: failing alike says nothing about an action,
 * and on that many the tool itself is broken.
 *
 * @param  list<stdClass>  $base
 * @param  list<stdClass>  $new
 */
function generated_require_content(array $base, array $new): void
{
    $documented = count(array_filter(array_map(
        static fn (stdClass $one, stdClass $other): bool => generated_documented($one) || generated_documented($other),
        $base,
        $new,
    )));
    if ($documented < 0.9 * count($base)) {
        throw new RuntimeException(sprintf('FAILED: only %d of %d actions were documented at all, so nothing was compared', $documented, count($base)));
    }
}

/**
 * @param  array{base: string, new: string}  $checkouts
 * @param  resource  $out
 */
function generated_main(int $seed, array $checkouts, string $folder, $out = STDOUT): int
{
    $actions = generated_actions($seed);
    $build = generated_build($actions, $checkouts, $folder.'/all');
    generated_require_content($build['base']['actions'], $build['new']['actions']);
    $of = static fn (array $build, int $number): array => generated_differences($build['base']['actions'][$number], $build['new']['actions'][$number]);

    $differing = array_filter($actions, static fn (int $number): bool => $of($build, $number) !== [], ARRAY_FILTER_USE_KEY);
    $rest = generated_differences($build['base']['rest'], $build['new']['rest']);
    fwrite($out, sprintf("seed %d: %d actions, %d differ%s\n", $seed, count($actions), count($differing), $rest === [] ? '' : '; outside them: '.implode(', ', array_keys($rest))));
    if ($differing === []) {
        generated_print($rest, $out);
        fwrite($out, $rest === [] ? "SAME\n" : "DIFFERENT\n");

        return $rest === [] ? 0 : 1;
    }

    // PHP's sort is stable, so of two equally small the first generated is the one reduced.
    uasort($differing, static fn (array $one, array $other): int => generated_size($one) <=> generated_size($other));
    $smallest = generated_reduce(reset($differing), static function (array $candidates) use ($checkouts, $folder, $of): array {
        $build = generated_build($candidates, $checkouts, $folder.'/reducing');

        return array_values(array_filter(array_keys($candidates), static fn (int $number): bool => $of($build, $number) !== []));
    });

    fwrite($out, sprintf("DIFFERENT. The smallest, on a %s route:\n\n%s\n", $smallest['route'], generated_source($smallest, 0)));
    generated_print($of(generated_build([$smallest], $checkouts, $folder.'/smallest'), 0), $out);

    return 1;
}

/**
 * @param  array<string, array{0: mixed, 1: mixed}>  $differences
 * @param  resource  $out
 */
function generated_print(array $differences, $out): void
{
    foreach ($differences as $at => [$base, $new]) {
        fwrite($out, sprintf("%s\n  base %s\n  new  %s\n", $at, json_encode($base, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION), json_encode($new, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)));
    }
}

if (conventional_is_entry_script(__FILE__)) {
    if (($argv[1] ?? '') === '--build') {
        compare_child(array_slice($argv, 2), generated_documents(...));
    }

    $seed = 1;
    $paths = [];
    foreach (array_slice($argv, 1) as $argument) {
        if (preg_match('/^--seed=(\d+)$/', $argument, $given) === 1) {
            $seed = (int) $given[1];
        } else {
            $paths[] = $argument;
        }
    }
    $checkouts = compare_checkouts($paths, dirname(__DIR__));
    if ($checkouts === null) {
        exit(2);
    }
    [$folder, $using] = check_folder(dirname(__DIR__), 'compare-generated');
    $processors = check_wait(2, check_queue(), check_processors());
    exit(generated_main($seed, $checkouts, $folder));
}
