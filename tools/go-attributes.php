<?php

declare(strict_types=1);

/*
 * The Go functions of attributes/catalogue.yaml, for tools/sync-attributes.php. They do nothing: they are there to be
 * compiled and read. The package's own part is go/docs/docs.go.
 *
 * An option that has to be written, or is `positional`, is an argument, and a type among them a type argument. Any
 * other is a function of its own, shared by the attributes that take it. A struct tag is what a field takes, so an
 * attribute for fields alone has no function.
 */

/** The places each interface of the package stands for. Go has no place for several operations, and no Query Builder. */
const GO_PLACES = [
    'onOperation' => ['operation'],
    'onRenderer' => ['renderer'],
    'onType' => ['type', 'webhook', 'error', 'rule', 'change'],
];

/** Each neutral type in Go. A `type` and a `class` are type arguments. */
const GO_TYPES = [
    'string' => 'string',
    'integer' => 'int',
    'number' => 'float64',
    'boolean' => 'bool',
    'scalar' => 'any',
    'value' => 'any',
    'type' => null,
    'class' => null,
    'integer|string' => 'V',
    'list<string>' => '...string',
    'list<string|number>' => '...V',
    'list<scalar>' => '...V',
    'map<string>' => 'map[string]string',
    'map<value>' => 'map[string]any',
];

/** @param  array<string, array<string, mixed>>  $catalogue */
function go_source(array $catalogue): string
{
    $functions = $options = $taken = $names = [];
    foreach ($catalogue as $name => $attribute) {
        $names[$name] = go_name($attribute['names']['go'] ?? $name);
    }
    foreach ($catalogue as $name => $attribute) {
        $on = array_keys(array_filter(GO_PLACES, static fn (array $places): bool => array_intersect($places, $attribute['places']) !== []));
        if ($on === [] || isset($attribute['not']['go'])) {
            continue;
        }

        $go = $names[$name];
        $attribute = go_spelled($attribute, $names);
        $written = array_filter($attribute['options'] ?? [], static fn (array $option): bool => ! isset($option['unread']));
        $arguments = array_filter($written, go_is_argument(...));
        foreach (array_diff_key($written, $arguments) as $option) {
            $options[go_name($option['name'])][$go] = $option;
        }
        $functions[$go] = ['on' => $on, 'attribute' => $attribute, 'arguments' => $arguments, 'takes' => count($arguments) < count($written), 'also' => []];
    }

    foreach ($options as $go => $takers) {
        if (! isset($functions[$go])) {
            $taken[] = go_option($go, $takers);

            continue;
        }

        // One function is both, which it can only be where both are one string.
        $types = array_column([...$functions[$go]['arguments'], ...$takers], 'type');
        if ($functions[$go]['takes'] || count($functions[$go]['arguments']) !== 1 || array_unique($types) !== ['string']) {
            throw new RuntimeException("{$go} is an attribute and an option in Go; give the attribute another name there with `names`");
        }
        $functions[$go]['also'] = $takers;
    }

    return "// Code generated from attributes/catalogue.yaml by `composer sync-attributes`. DO NOT EDIT.\n\npackage docs\n\n"
        .implode("\n", [...array_map(go_attribute(...), array_keys($functions), $functions), ...$taken]);
}

/** @param  array{on: list<string>, attribute: array<string, mixed>, arguments: list<array<string, mixed>>, takes: bool, also: array<string, array<string, mixed>>}  $function */
function go_attribute(string $go, array $function): string
{
    ['on' => $on, 'attribute' => $attribute, 'arguments' => $arguments, 'takes' => $takes, 'also' => $also] = $function;

    $listed = array_map(static fn (array $option): string => '  - '.(GO_TYPES[$option['type']] === null ? 'the type argument' : go_parameter($option['name'])).': '.$option['description'], $arguments);
    $prose = [
        $go.': '.$attribute['description'],
        implode("\n", $listed),
        rtrim($attribute['details'] ?? ''),
        $also === [] ? '' : "As an option:\n\n".go_said($also),
        'Use in: '.implode(', ', [...array_map(static fn (string $method): string => substr($method, 2), $on), ...array_keys($also)]).'.',
    ];

    return go_comment(implode("\n\n", array_filter($prose)))
        .go_function($go, 'Attribute', $arguments, $takes ? 'options ...'.$go.'Option' : '')
        .go_methods($go, 'Attribute', [...$on, ...array_map(static fn (string $taker): string => 'on'.$taker, array_keys($also))])
        .($takes ? "\n// {$go}Option is what {$go} takes after its arguments.\ntype {$go}Option interface{ on{$go}() }\n" : '');
}

/** @param  non-empty-array<string, array<string, mixed>>  $takers  the option as each attribute has it */
function go_option(string $go, array $takers): string
{
    $isOne = count(array_unique(array_column($takers, 'description'))) === 1;
    $text = $isOne ? $go.': '.reset($takers)['description'].".\n\nUse in: ".implode(', ', array_keys($takers)).'.' : $go." is an option of several attributes:\n\n".go_said($takers);

    // The widest type any of them has.
    $types = array_column($takers, 'type', 'type');
    $type = match (true) {
        count(array_unique(array_map(static fn (string $type): ?string => GO_TYPES[$type], $types))) === 1 => array_key_first($types),
        array_diff($types, ['integer', 'string', 'integer|string']) === [] => 'integer|string',
        default => 'value',
    };

    return go_comment($text).go_function($go, 'Option', [['name' => 'value', 'type' => $type]])
        .go_methods($go, 'Option', array_map(static fn (string $taker): string => 'on'.$taker, array_keys($takers)));
}

/** @param  array<string, array<string, mixed>>  $takers */
function go_said(array $takers): string
{
    return implode("\n", array_map(static fn (string $taker, array $option): string => '  - '.$taker.': '.$option['description'], array_keys($takers), $takers));
}

/** @param  list<array<string, mixed>>  $arguments */
function go_function(string $go, string $kind, array $arguments, string $options = ''): string
{
    $generic = $parameters = [];
    foreach ($arguments as $option) {
        $type = GO_TYPES[$option['type']];
        if ($type === null) {
            $generic[] = ucfirst($option['name']).' any';

            continue;
        }
        if (str_ends_with($type, 'V')) {
            $generic[] = 'V Value';
        }
        $parameters[] = go_parameter($option['name']).' '.(($option['rest'] ?? false) ? '...' : '').$type;
    }
    $made = go_private($go).$kind;

    return 'func '.$go.($generic === [] ? '' : '['.implode(', ', $generic).']')
        .'('.implode(', ', array_filter([...$parameters, $options])).') '.$made." {\n\treturn ".$made."{}\n}\n";
}

/** @param  list<string>  $on */
function go_methods(string $go, string $kind, array $on): string
{
    return "\ntype ".go_private($go).$kind." struct{}\n\n"
        .implode("\n", array_map(static fn (string $method): string => 'func ('.go_private($go).$kind.') '.$method."() {}\n", $on));
}

/**
 * An attribute with prose that names the functions there are in Go, and its own arguments and options as they are there.
 *
 * @param  array<string, mixed>  $attribute
 * @param  array<string, string>  $functions  by the name in the catalogue
 * @return array<string, mixed>
 */
function go_spelled(array $attribute, array $functions): array
{
    $names = array_map(static fn (string $go): string => '`'.$go.'`', $functions);
    foreach ($attribute['options'] ?? [] as $option) {
        $names[$option['name']] = match (true) {
            ! go_is_argument($option) => '`'.go_name($option['name']).'`',
            GO_TYPES[$option['type']] === null => 'the type argument',
            default => '`'.go_parameter($option['name']).'`',
        };
    }
    array_walk_recursive($attribute, static function (mixed &$said, string|int $member) use ($names): void {
        if (is_string($said) && in_array($member, ['description', 'details'], true)) {
            $said = preg_replace_callback('/`([A-Za-z]+)`/', static fn (array $found): string => $names[$found[1]] ?? $found[0], $said);
        }
    });

    return $attribute;
}

/** @param  array<string, mixed>  $option */
function go_is_argument(array $option): bool
{
    return $option['positional'] ?? ! array_key_exists('default', $option);
}

/** `type` is a word of Go's own. */
function go_parameter(string $name): string
{
    return $name === 'type' ? 'kind' : $name;
}

/** Go spells an initialism in capitals. */
function go_name(string $name): string
{
    return (string) preg_replace_callback('/(Id|Api)(?=[A-Z]|$)/', static fn (array $found): string => strtoupper($found[0]), ucfirst($name));
}

/** And in small letters where a name that is not exported starts with one. */
function go_private(string $go): string
{
    return (string) preg_replace_callback('/^(ID|API|[A-Z])/', static fn (array $found): string => strtolower($found[0]), $go);
}

function go_comment(string $text): string
{
    return implode('', array_map(static fn (string $line): string => rtrim('// '.$line)."\n", explode("\n", $text)));
}
