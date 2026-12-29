<?php

declare(strict_types=1);

use Opis\JsonSchema\Helper;
use Opis\JsonSchema\Validator;
use Symfony\Component\Yaml\Yaml;

/*
 * The draft schemas beside docs/design/multi-language.md, held to the examples that document points
 * at. No code reads either, so without this they could drift apart unnoticed.
 */

dataset('draft documents', [
    'Laravel PHP' => ['facts', 'laravel-php.json'],
    'Laravel Go' => ['facts', 'laravel-go.json'],
    'Laravel Rust' => ['facts', 'laravel-rust.json'],
    'Symfony' => ['facts', 'symfony.json'],
    'a pack' => ['pack', 'pack.yaml'],
    'performance evidence' => ['performance', 'performance.json'],
]);

it('accepts every example', function (string $schema, string $example): void {
    $root = dirname(__DIR__, 2).'/docs/design/multi-language';
    $document = Yaml::parseFile($root.'/examples/'.$example, Yaml::PARSE_OBJECT_FOR_MAP);
    $draft = json_decode((string) file_get_contents($root.'/'.$schema.'.schema.json'));

    expect((new Validator)->validate(Helper::toJSON($document), $draft)->isValid())->toBeTrue();
})->with('draft documents');

it('has a row for every example', function (): void {
    $files = array_map(basename(...), (array) glob(dirname(__DIR__, 2).'/docs/design/multi-language/examples/*'));
    sort($files);

    expect($files)->toBe(['laravel-go.json', 'laravel-php.json', 'laravel-rust.json', 'pack.yaml', 'performance.json', 'symfony.json']);
});

it('holds a fact to the rules the design states', function (array $fact, bool $accepted): void {
    $root = dirname(__DIR__, 2).'/docs/design/multi-language';
    $bundle = json_decode((string) file_get_contents($root.'/examples/laravel-go.json'), true);
    $bundle['operations'][0]['facts'] = [$fact];
    $draft = json_decode((string) file_get_contents($root.'/facts.schema.json'));

    $document = json_decode((string) json_encode($bundle));

    expect((new Validator)->validate($document, $draft)->isValid())->toBe($accepted);
})->with([
    'a fact nobody has defined yet' => [['fact' => 'acme.new', 'affects' => 'query', 'producer' => 'inference', 'layer' => 'inference'], true],
    'one that does not say what it affects' => [['fact' => 'acme.new', 'producer' => 'inference', 'layer' => 'inference'], false],
    'a known fact missing a member' => [['fact' => 'query.list', 'affects' => 'query', 'producer' => 'inference', 'layer' => 'inference', 'name' => 'sort'], false],
    'an absolute path' => [['fact' => 'acme.new', 'affects' => 'query', 'producer' => 'inference', 'layer' => 'inference', 'source' => ['file' => '/home/app.go']], false],
]);

it('holds a generic type to the rules the design states', function (Closure $change, bool $accepted): void {
    $root = dirname(__DIR__, 2).'/docs/design/multi-language';
    $bundle = json_decode((string) file_get_contents($root.'/examples/laravel-go.json'));
    $change($bundle->types->{'go.laravel.com/pagination/Paginator[app/models/Post]'});
    $draft = json_decode((string) file_get_contents($root.'/facts.schema.json'));

    expect((new Validator)->validate($bundle, $draft)->isValid())->toBe($accepted);
})->with([
    'several arguments, one of them nested' => [function (stdClass $t): void {
        $t->arguments[] = (object) ['kind' => 'list', 'items' => (object) ['kind' => 'scalar', 'scalar' => 'int']];
    }, true],
    'a const generic' => [function (stdClass $t): void {
        $t->arguments = [(object) ['kind' => 'literal', 'value' => 3]];
    }, true],
    'an inline object as the argument' => [function (stdClass $t): void {
        $field = (object) ['name' => 'id', 'presence' => 'required', 'type' => (object) ['kind' => 'scalar', 'scalar' => 'int']];
        $t->arguments = [(object) ['kind' => 'object', 'fields' => [$field]]];
    }, true],
    'no arguments, for a type described at its bounds' => [function (stdClass $t): void {
        unset($t->arguments);
    }, true],
    'a named union' => [function (stdClass $t): void {
        unset($t->fields);
        $t->type = (object) ['kind' => 'union', 'members' => [(object) ['kind' => 'ref', 'type' => 'app/models/Post'], (object) ['kind' => 'null']]];
    }, true],
    'an empty argument list' => [function (stdClass $t): void {
        $t->arguments = [];
    }, false],
    'an argument that is not known' => [function (stdClass $t): void {
        $t->arguments = [(object) ['kind' => 'unknown', 'reason' => 'not read']];
    }, false],
    'an argument that is not known further down' => [function (stdClass $t): void {
        $t->arguments = [(object) ['kind' => 'list', 'items' => (object) ['kind' => 'unknown', 'reason' => 'not read']]];
    }, false],
    'an inline argument with a field nobody translated' => [function (stdClass $t): void {
        $native = (object) ['kind' => 'native', 'native' => (object) ['kind' => 'type', 'id' => 'money']];
        $t->arguments = [(object) ['kind' => 'object', 'fields' => [(object) ['name' => 'price', 'presence' => 'required', 'type' => $native]]]];
    }, false],
    'an instance spelled into the name' => [function (stdClass $t): void {
        $t->name = 'Paginator[Post]';
    }, false],
    'arguments repeated on a reference' => [function (stdClass $t): void {
        $t->fields[1]->type->items->args = [(object) ['kind' => 'scalar', 'scalar' => 'int']];
    }, false],
    'an inline argument with a rule nobody translated' => [function (stdClass $t): void {
        $rule = (object) ['native' => (object) ['kind' => 'constraint', 'id' => 'iban']];
        $field = (object) ['name' => 'account', 'presence' => 'required', 'type' => (object) ['kind' => 'scalar', 'scalar' => 'string'], 'constraints' => [$rule]];
        $t->arguments = [(object) ['kind' => 'object', 'fields' => [$field]]];
    }, false],
    'an inline argument with a rule that is known' => [function (stdClass $t): void {
        $rule = (object) ['is' => 'maxLength', 'value' => 34];
        $field = (object) ['name' => 'account', 'presence' => 'required', 'type' => (object) ['kind' => 'scalar', 'scalar' => 'string'], 'constraints' => [$rule]];
        $t->arguments = [(object) ['kind' => 'object', 'fields' => [$field]]];
    }, true],
    'a view' => [function (stdClass $t): void {
        $t->view = 'simplePage';
    }, true],
    'an identity that spells a view' => [function (stdClass $t): void {
        $t->identity .= '#page';
    }, false],
    'a control character in the identity' => [function (stdClass $t): void {
        $t->identity .= "\0";
    }, false],
    'a line break at the end of the view' => [function (stdClass $t): void {
        $t->view = "page\n";
    }, false],
    'a control character in the name' => [function (stdClass $t): void {
        $t->name .= "\x07";
    }, false],
    'a control character in the namespace' => [function (stdClass $t): void {
        $t->namespace[] = "web\x07";
    }, false],
    'both fields and a type' => [function (stdClass $t): void {
        $t->type = (object) ['kind' => 'null'];
    }, false],
]);

it('gives performance layers that sum to the total', function (): void {
    $evidence = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/docs/design/multi-language/examples/performance.json'), true);
    $iterations = $evidence['scenarios'][0]['iterations'];

    expect($iterations)->toHaveCount(3);

    foreach ($iterations as $iteration) {
        expect(array_sum($iteration['time']['layers']))->toBe($iteration['time']['total']);
    }
});

it('accepts performance evidence with no plans, which is the default', function (): void {
    $root = dirname(__DIR__, 2).'/docs/design/multi-language';
    $evidence = json_decode((string) file_get_contents($root.'/examples/performance.json'));
    unset($evidence->indexes, $evidence->scenarios[0]->queries[1]->plan);
    $draft = json_decode((string) file_get_contents($root.'/performance.schema.json'));

    expect((new Validator)->validate($evidence, $draft)->isValid())->toBeTrue();
});

it('refuses performance evidence that would mislead', function (Closure $spoil): void {
    $root = dirname(__DIR__, 2).'/docs/design/multi-language';
    $evidence = json_decode((string) file_get_contents($root.'/examples/performance.json'));
    $spoil($evidence);
    $draft = json_decode((string) file_get_contents($root.'/performance.schema.json'));

    expect((new Validator)->validate($evidence, $draft)->isValid())->toBeFalse();
})->with([
    'times taken under a coverage driver' => [function (stdClass $e): void {
        $e->environment->instrumented = true;
    }],
    'fractional times' => [function (stdClass $e): void {
        $e->scenarios[0]->iterations[0]->time->total = 1.5;
    }],
    'no database layer' => [function (stdClass $e): void {
        unset($e->scenarios[0]->iterations[0]->time->layers->database);
    }],
    'bound values' => [function (stdClass $e): void {
        $e->scenarios[0]->queries[0]->bindings = ['secret'];
    }],
    'a condition copied from a plan' => [function (stdClass $e): void {
        $e->scenarios[0]->queries[1]->plan->root->filter = "email = 'someone@example.test'";
    }],
    'a plan that does not say whose statistics it used' => [function (stdClass $e): void {
        unset($e->scenarios[0]->queries[1]->plan->statistics);
    }],
]);
