<?php

declare(strict_types=1);

use Docuccino\Core\Extensions\Schema\SchemaClassAttributes;

require_once dirname(__DIR__, 2).'/tools/sync-attributes.php';

/*
 * attributes/catalogue.yaml against what is made from it and what it says of the rest of the repository.
 * That the PHP attributes keep their targets and signatures is AttributesTest's to say, by hand.
 */

function shippedCatalogue(): array
{
    return attribute_catalogue((string) file_get_contents(dirname(__DIR__, 2).'/attributes/catalogue.yaml'));
}

function attributesPage(): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/website/src/content/docs/laravel/reference/attributes.md');
}

afterEach(function (): void {
    removeTemporaryDirectory($this->folder ?? null);
});

it('has written every file, and no class without an entry', function (): void {
    $classes = attribute_classes(shippedCatalogue());

    expect(attribute_faults($classes))->toBe('')
        ->and(attribute_sync(attribute_files($classes, shippedCatalogue()), dirname(__DIR__, 2), check: true))->toBe([]);
});

it('reports a class that is missing, changed or has no entry, and never deletes one', function (): void {
    $this->folder = temporaryDirectory('attributes');
    $files = ['php/attributes/src/A.php' => 'a', 'go/docs/b.go' => 'b'];
    mkdir($this->folder.'/php/attributes/src', recursive: true);
    file_put_contents($this->folder.'/php/attributes/src/A.php', 'changed');
    file_put_contents($this->folder.'/php/attributes/src/Extra.php', 'by hand');

    $steps = ' is not what the catalogue says; edit attributes/catalogue.yaml and not the file, run `composer sync-attributes`, and update the attribute on the website\'s attributes page';

    expect(attribute_sync($files, $this->folder, check: true))->toBe([
        'php/attributes/src/A.php'.$steps,
        'go/docs/b.go'.$steps,
        'php/attributes/src/Extra.php has no entry in the catalogue; add one or delete it',
    ])
        ->and(attribute_sync($files, $this->folder, check: false))->toBe(['php/attributes/src/Extra.php has no entry in the catalogue; add one or delete it'])
        ->and(file_get_contents($this->folder.'/go/docs/b.go'))->toBe('b')
        ->and(file_get_contents($this->folder.'/php/attributes/src/Extra.php'))->toBe('by hand');
});

it('keeps in PHP what nothing reads', function (): void {
    $entry = 'Marked: { description: One., places: [operation], unread: [field], effect: Some., options: [{ name: a, type: string, default: null, unread: true, description: An option }] }';

    expect(attribute_classes(attribute_catalogue($entry))['Marked.php'])->toContain('TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::TARGET_PROPERTY', 'public ?string $a = null');
});

it('maps every type and every place the schema allows', function (): void {
    $schema = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/attributes/catalogue.schema.json'), true);
    $types = $schema['$defs']['option']['properties']['type']['oneOf'];
    $places = array_column($schema['$defs']['attribute']['properties']['places']['items']['oneOf'], 'const');

    expect(array_keys(ATTRIBUTE_TYPES))->toEqualCanonicalizing([...$types[0]['enum'], ...array_column($types, 'const')])
        ->and(array_values(array_unique(array_merge(...array_values(ATTRIBUTE_TARGETS)))))->toEqualCanonicalizing($places);
});

it('refuses an entry its schema does not allow', function (): void {
    expect(fn (): array => attribute_catalogue('Marked: { description: One., places: [planet], effect: Some. }'))->toThrow(RuntimeException::class, '/Marked/places/0');
});

it('refuses an entry PHP cannot load', function (string $name, string $options): void {
    $classes = attribute_classes(attribute_catalogue($name.': { description: One., places: [field], effect: Some., options: ['.$options.'] }'));

    expect(attribute_faults($classes))->toStartWith($name.'.php:');
})->with([
    'an option twice' => ['Marked', '{ name: a, type: string, description: An option }, { name: a, type: string, description: An option }'],
    'a default of another type' => ['Marked', '{ name: a, type: integer, default: one, description: An option }'],
    'a rest that is not last' => ['Marked', '{ name: a, type: string, rest: true, description: An option }, { name: b, type: string, description: An option }'],
    'a required option after an optional one' => ['Marked', '{ name: a, type: string, default: x, description: An option }, { name: b, type: string, description: An option }'],
    'a name an option cannot have' => ['Marked', '{ name: this, type: string, description: An option }'],
    'a name PHP keeps for itself' => ['List', '{ name: a, type: string, description: An option }'],
    'the name of the attribute it is marked with' => ['Attribute', '{ name: a, type: string, description: An option }'],
]);

it('refuses a Go function that would be two things', function (): void {
    $catalogue = attribute_catalogue(<<<'YAML'
        Marked: { description: One., places: [operation], effect: Some., options: [{ name: noted, type: string, default: null, description: An option }] }
        Noted: { description: Two., places: [operation], effect: Some., options: [{ name: text, type: string, description: An option }, { name: file, type: string, default: null, description: An option }] }
        YAML);

    expect(fn (): string => go_source($catalogue))->toThrow(RuntimeException::class, 'Noted is an attribute and an option in Go')
        ->and(go_source(['Noted' => ['names' => ['go' => 'Note']] + $catalogue['Noted']] + $catalogue))->toContain('func Note(', 'func Noted(');
});

it('names in Go every tag a field can have', function (): void {
    $onFields = array_filter(shippedCatalogue(), static fn (array $attribute): bool => in_array('field', $attribute['places'], true) && ! isset($attribute['not']['go']));
    preg_match_all('/^\/\/\t(\w+)\S* +([A-Z]\w+): /m', (string) file_get_contents(dirname(__DIR__, 2).'/go/docs/docs.go'), $tags);

    expect($tags[2])->toEqualCanonicalizing(array_keys($onFields))
        ->and($tags[1])->toBe(array_map(lcfirst(...), $tags[2]));
});

it('names only facts the bundle has', function (): void {
    $defs = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/docs/design/multi-language/facts.schema.json'), true)['$defs'];
    $members = [
        'type' => $defs['typeDeclaration']['properties'],
        'field' => $defs['field']['properties'],
        'webhook' => $defs['webhook']['properties'],
        'links' => $defs['links']['properties'],
        'workflowStep' => $defs['workflowStep']['properties'],
    ];
    foreach ($defs['fact']['allOf'] as $rule) {
        $fact = $rule['if']['properties']['fact'] ?? [];
        foreach ($fact['enum'] ?? array_filter([$fact['const'] ?? null]) as $kind) {
            $members[$kind] = ($members[$kind] ?? []) + ($rule['then']['properties'] ?? []);
        }
    }

    $unknown = [];
    $read = 0;
    foreach (shippedCatalogue() as $name => $attribute) {
        foreach ($attribute['facts'] ?? [] as $fact) {
            $read++;
            $dot = (int) strrpos($fact, '.');
            isset($members[substr($fact, 0, $dot)][substr($fact, $dot + 1)]) || $unknown[] = $name.': '.$fact;
        }
    }

    expect($unknown)->toBe([])->and($read)->toBeGreaterThan(60);
});

it('says of a type what a schema class is read for', function (): void {
    $onTypes = array_keys(array_filter(shippedCatalogue(), static fn (array $attribute): bool => in_array('type', $attribute['places'], true)));
    $read = array_map(static fn (string $class): string => substr((string) strrchr($class, '\\'), 1), array_keys(SchemaClassAttributes::HONOURED));

    expect($onTypes)->toEqualCanonicalizing($read);
});

it('is what the reference page lists', function (): void {
    preg_match_all('/^\| \[`#\[(\w+)]`]\(#\w+\) \| (.+) \|$/m', attributesPage(), $rows);

    expect(array_combine($rows[1], $rows[2]))->toEqual(array_map(static fn (array $attribute): string => $attribute['description'], shippedCatalogue()));
});

it('is what the reference page prints, option by option', function (): void {
    $wrong = [];
    foreach (shippedCatalogue() as $name => $attribute) {
        if (! isset($attribute['options'])) {
            continue;
        }

        $section = (string) strstr(attributesPage(), '### `#['.$name.']`');
        preg_match('/```php\npublic function __construct(.*?)```/s', $section, $block);
        preg_match_all('/\$(\w+)(?: = ([^,)\n]+))?/', (string) preg_replace('/\/\/.*/', '', $block[1] ?? ''), $printed, PREG_SET_ORDER);

        $printed = array_map(static fn (array $option): array => [$option[1], $option[2] ?? null], $printed);
        $options = array_map(static fn (array $option): array => [$option['name'], array_key_exists('default', $option) ? attribute_literal($option['default']) : null], $attribute['options']);
        $printed === $options || $wrong[] = $name;
    }

    expect($wrong)->toBe([]);
});
