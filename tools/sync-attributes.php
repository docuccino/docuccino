<?php

declare(strict_types=1);

use Docuccino\Core\SpecValidation\Finding;
use Docuccino\Core\SpecValidation\SchemaFindings;
use Opis\JsonSchema\Helper;
use Opis\JsonSchema\Validator;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;

require_once dirname(__DIR__).'/vendor/autoload.php';
require_once __DIR__.'/conventional-commit.php';
require_once __DIR__.'/go-attributes.php';

/*
 * Writes the PHP attribute classes and the Go functions from attributes/catalogue.yaml.
 *
 *   composer sync-attributes         # write php/attributes/src and go/docs/attributes.go
 *   composer sync-attributes:check   # fail (exit 1) where a file is not what a run would write
 */

/** Where the classes are. Every file there is one of them. */
const ATTRIBUTE_CLASSES = 'php/attributes/src/';

/** The `#[Attribute]` targets of each place, in the order PHP declares them. */
const ATTRIBUTE_TARGETS = [
    'CLASS' => ['group', 'webhook', 'type', 'error', 'rule', 'filter', 'change'],
    'METHOD' => ['operation', 'renderer'],
    'FUNCTION' => ['operation'],
    'PROPERTY' => ['field'],
    'CLASS_CONSTANT' => ['case'],
];

/** Each neutral type as PHP declares it, and as a docblock says it where that is more. */
const ATTRIBUTE_TYPES = [
    'string' => ['string'],
    'integer' => ['int'],
    'number' => ['int|float'],
    'boolean' => ['bool'],
    'scalar' => ['string|int|float|bool'],
    'value' => ['mixed'],
    'type' => ['string'],
    'class' => ['string'],
    'integer|string' => ['int|string'],
    'list<string>' => ['array', 'list<string>'],
    'list<string|number>' => ['array', 'list<string|int|float>'],
    'list<scalar>' => ['array', 'list<string|int|float|bool|null>'],
    'map<string>' => ['array', 'array<string, string>'],
    'map<value>' => ['array', 'array<string, mixed>'],
];

/**
 * The catalogue, or an exception naming what its schema refuses.
 *
 * @return array<string, array<string, mixed>>
 */
function attribute_catalogue(string $yaml): array
{
    $catalogue = Yaml::parse($yaml, Yaml::PARSE_OBJECT_FOR_MAP);
    $schema = json_decode((string) file_get_contents(dirname(__DIR__).'/attributes/catalogue.schema.json'), flags: JSON_THROW_ON_ERROR);

    $error = SchemaFindings::collecting(new Validator)->validate(Helper::toJSON($catalogue), $schema)->error();
    if ($error !== null) {
        throw new RuntimeException(implode("\n", array_map(static fn (Finding $finding): string => (string) $finding, SchemaFindings::fromError($error))));
    }

    return json_decode(json_encode($catalogue, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * Every class the catalogue asks for, by its path under ATTRIBUTE_CLASSES.
 *
 * @param  array<string, array<string, mixed>>  $catalogue
 * @return array<string, string>
 */
function attribute_classes(array $catalogue): array
{
    $classes = [];
    foreach ($catalogue as $name => $attribute) {
        $classes[(isset($attribute['package']) ? $attribute['package'].'/' : '').$name.'.php'] = attribute_class($name, $attribute);
    }

    return $classes;
}

/**
 * Everything that is written, by its path in the repository.
 *
 * @param  array<string, string>  $classes
 * @param  array<string, array<string, mixed>>  $catalogue
 * @return array<string, string>
 */
function attribute_files(array $classes, array $catalogue): array
{
    $paths = array_map(static fn (string $class): string => ATTRIBUTE_CLASSES.$class, array_keys($classes));

    return [...array_combine($paths, $classes), 'go/docs/attributes.go' => go_source($catalogue)];
}

/** @param  array<string, mixed>  $attribute */
function attribute_class(string $name, array $attribute): string
{
    $written = [...$attribute['places'], ...$attribute['unread'] ?? []];
    $targets = array_keys(array_filter(ATTRIBUTE_TARGETS, static fn (array $places): bool => array_intersect($places, $written) !== []));
    $flags = array_map(static fn (string $target): string => 'Attribute::TARGET_'.$target, $targets);
    if ($attribute['repeats'] ?? false) {
        $flags[] = 'Attribute::IS_REPEATABLE';
    }

    $prose = array_filter([$attribute['description'], $attribute['details'] ?? null, $attribute['php'] ?? null]);

    return "<?php\n\ndeclare(strict_types=1);\n\n"
        ."// Generated from attributes/catalogue.yaml by `composer sync-attributes`.\n\n"
        .'namespace Docuccino\Attributes'.(isset($attribute['package']) ? '\\'.$attribute['package'] : '').";\n\nuse Attribute;\n\n"
        .attribute_docblock(implode("\n\n", array_map(rtrim(...), $prose)))
        .'#[Attribute('.implode(' | ', $flags).")]\n"
        .'final readonly class '.$name.(isset($attribute['options']) ? "\n{\n".attribute_body($attribute['options'])."}\n" : " {}\n");
}

/** @param  list<array<string, mixed>>  $options */
function attribute_body(array $options): string
{
    $members = $documented = $parameters = $assignments = [];
    foreach ($options as $option) {
        $name = $option['name'];
        $optional = array_key_exists('default', $option);
        $nullable = $optional && $option['default'] === null && $option['type'] !== 'value';
        $native = ATTRIBUTE_TYPES[$option['type']][0];
        $said = ATTRIBUTE_TYPES[$option['type']][1] ?? $native;
        $rest = $option['rest'] ?? false;
        // A list may arrive with keys, which would publish it as an object.
        $relisted = $rest || (str_starts_with($option['type'], 'list<') && ! $nullable);

        if (isset($option['assumed'])) {
            $members[] = attribute_docblock('What a null `'.$name.'` is read as.', '    ')
                .'    public const string DEFAULT_'.strtoupper((string) preg_replace('/(?=[A-Z])/', '_', $name)).' = '.var_export($option['assumed'], true).";\n";
        }
        if ($relisted) {
            $members[] = attribute_docblock('@var '.($rest ? 'list<'.$said.'>' : $said), '    ').'    public array $'.$name.";\n";
            $assignments[] = '        $this->'.$name.' = array_values($'.$name.");\n";
            $said = $rest ? $said : str_replace('list<', 'array<array-key, ', $said);
        }

        $documented[] = '@param  '.$said.($nullable ? '|null' : '').'  '.($rest ? '...' : '').'$'.$name.'  '.$option['description'];
        $parameters[] = '        '.($relisted ? '' : 'public ')
            .($nullable ? (str_contains($native, '|') ? $native.'|null' : '?'.$native) : $native)
            .' '.($rest ? '...' : '').'$'.$name.($optional ? ' = '.attribute_literal($option['default']) : '').",\n";
    }

    $members[] = attribute_docblock(implode("\n", $documented), '    ')
        ."    public function __construct(\n".implode('', $parameters).'    ) {'.($assignments === [] ? '' : "\n".implode('', $assignments).'    ')."}\n";

    return implode("\n", $members);
}

function attribute_literal(mixed $value): string
{
    return match ($value) {
        null => 'null',
        [] => '[]',
        default => var_export($value, true),
    };
}

function attribute_docblock(string $text, string $indent = ''): string
{
    $lines = array_map(static fn (string $line): string => rtrim($indent.' * '.$line)."\n", explode("\n", $text));

    return $indent."/**\n".implode('', $lines).$indent." */\n";
}

/**
 * What PHP says of the classes when it loads them, which is nothing where they are right.
 *
 * @param  array<string, string>  $classes
 */
function attribute_faults(array $classes): string
{
    // In a process of its own, since PHP does not survive a class it refuses.
    $load = 'foreach (json_decode(stream_get_contents(STDIN), true) as $file => $source) { ini_set("error_prepend_string", $file.":"); eval(substr($source, 5)); }';
    $process = new Process([PHP_BINARY, '-d', 'display_errors=1', '-d', 'log_errors=0', '-d', 'error_reporting=-1', '-r', $load], input: json_encode($classes, JSON_THROW_ON_ERROR));
    $process->run();
    $said = trim((string) preg_replace('/\s+/', ' ', $process->getOutput().$process->getErrorOutput()));

    return $said === '' && ! $process->isSuccessful() ? 'PHP could not load the classes' : $said;
}

/**
 * Writes the files, or only compares them, and answers what is wrong. A class with no entry is never deleted.
 *
 * @param  array<string, string>  $files  by path under `$folder`
 * @return list<string>
 */
function attribute_sync(array $files, string $folder, bool $check): array
{
    $wrong = [];
    foreach ($files as $file => $source) {
        if ($check && (! is_file($folder.'/'.$file) || file_get_contents($folder.'/'.$file) !== $source)) {
            $wrong[] = $file.' is not what the catalogue says; edit attributes/catalogue.yaml and not the file, run `composer sync-attributes`, and update the attribute on the website\'s attributes page';
        }
        if (! $check) {
            is_dir(dirname($folder.'/'.$file)) || mkdir(dirname($folder.'/'.$file), 0755, true);
            file_put_contents($folder.'/'.$file, $source);
        }
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder.'/'.ATTRIBUTE_CLASSES, FilesystemIterator::SKIP_DOTS)) as $path => $_) {
        $file = str_replace(DIRECTORY_SEPARATOR, '/', substr((string) $path, strlen($folder) + 1));
        if (! isset($files[$file])) {
            $wrong[] = $file.' has no entry in the catalogue; add one or delete it';
        }
    }

    return $wrong;
}

if (conventional_is_entry_script(__FILE__)) {
    $arguments = array_slice($argv, 1);
    if (! in_array($arguments, [[], ['--check']], true)) {
        fwrite(STDERR, "Usage: sync-attributes.php [--check]\n");
        exit(1);
    }

    $root = dirname(__DIR__);
    try {
        $catalogue = attribute_catalogue((string) file_get_contents($root.'/attributes/catalogue.yaml'));
        $classes = attribute_classes($catalogue);
        $faults = attribute_faults($classes);
        $wrong = $faults === '' ? attribute_sync(attribute_files($classes, $catalogue), $root, $arguments !== []) : [$faults];
    } catch (RuntimeException $exception) {
        $wrong = [$exception->getMessage()];
    }

    fwrite($wrong === [] ? STDOUT : STDERR, $wrong === [] ? count($classes)." attributes in sync\n" : implode("\n", $wrong)."\n");
    exit($wrong === [] ? 0 : 1);
}
