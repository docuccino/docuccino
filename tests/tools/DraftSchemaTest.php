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
    'Go, read whole by the core' => ['facts', 'go.json'],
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

    expect($files)->toBe(['go.json', 'laravel-go.json', 'laravel-php.json', 'laravel-rust.json', 'pack.yaml', 'performance.json', 'symfony.json']);
});

it('holds a known fact to its members', function (array $fact, bool $accepted): void {
    $root = dirname(__DIR__, 2).'/docs/design/multi-language';
    $bundle = json_decode((string) file_get_contents($root.'/examples/symfony.json'), true);
    $bundle['operations'][0]['facts'] = [['affects' => 'operation', 'producer' => 'inference', 'layer' => 'inference', ...$fact]];
    $draft = json_decode((string) file_get_contents($root.'/facts.schema.json'));

    $document = json_decode((string) json_encode($bundle));

    expect((new Validator)->validate($document, $draft)->isValid())->toBe($accepted);
})->with(function (): array {
    $string = ['kind' => 'scalar', 'scalar' => 'string'];
    $operation = ['fact' => 'operation', 'operationId' => 'posts.index'];
    $grant = ['grant' => 'permission', 'match' => 'any', 'values' => ['edit', 'publish']];
    $authorization = ['fact' => 'authorization', 'affects' => 'security', 'requires' => [$grant]];
    $parameter = ['fact' => 'parameter', 'affects' => 'query', 'name' => 'page', 'type' => $string, 'presence' => 'optional'];
    $body = ['fact' => 'body', 'affects' => 'body', 'type' => $string, 'mediaTypes' => ['application/json']];
    $header = ['name' => 'Retry-After', 'type' => $string, 'presence' => 'required'];
    $response = ['fact' => 'response', 'affects' => 'response:200', 'status' => 200, 'mediaType' => 'application/json', 'type' => $string];
    $examples = ['fact' => 'response.examples', 'affects' => 'response:200', 'status' => 200, 'mediaType' => 'application/json'];
    $settled = ['fact' => 'response.settled', 'affects' => 'response:302'];
    $throttled = static fn (array $header): array => ['fact' => 'error', 'affects' => 'response:429', 'status' => 429, 'headers' => [$header]];

    return [
        'an operation, whole' => [[...$operation, 'summary' => 'Lists posts.', 'description' => "Newest\nfirst.", 'tags' => ['Posts'], 'deprecated' => true, 'internal' => false, 'requestDescription' => 'Send it whole.'], true],
        'an operation named after another method of its route' => [[...$operation, 'routeOperationId' => 'posts.update'], true],
        'an operation on a host of its own' => [['fact' => 'operation', 'servers' => [['url' => 'https://{a}.example.com', 'variables' => ['a' => ['enum' => ['b'], 'default' => 'b']]]]], true],
        'a server variable with no default' => [['fact' => 'operation', 'servers' => [['url' => 'https://{a}.example.com', 'variables' => ['a' => ['enum' => ['b']]]]]], false],
        'an operation in part' => [['fact' => 'operation', 'deprecated' => true], true],
        'an operation of which nothing is said' => [['fact' => 'operation'], false],
        'an operation that affects something else' => [[...$operation, 'affects' => 'query'], false],
        'a tag that is not in a list' => [[...$operation, 'tags' => 'Posts'], false],
        'a control character in a tag' => [[...$operation, 'tags' => ["Posts\n"]], false],
        'a parameter with a default, examples and prose' => [[...$parameter, 'default' => 1, 'examples' => [1, 2], 'description' => 'The page.', 'deprecated' => true], true],
        'a misspelled member' => [[...$parameter, 'deafult' => 1], false],
        'a parameter with no name' => [[...$parameter, 'name' => ''], false],
        'a control character in a parameter\'s name' => [[...$parameter, 'name' => "page\n"], false],
        'a note' => [[...$parameter, 'constraints' => [['is' => 'note', 'note' => 'Send it whole.']]], true],
        'an empty note' => [[...$parameter, 'constraints' => [['is' => 'note', 'note' => '']]], false],
        'a blank note' => [[...$parameter, 'constraints' => [['is' => 'note', 'note' => " \n"]]], false],
        'a source' => [[...$parameter, 'source' => ['file' => 'app/..a/Links..php', 'symbol' => 'App::show']], true],
        'a closure\'s source' => [[...$parameter, 'source' => ['file' => 'routes/api.php', 'symbol' => 'routes/api.php::{closure}']], true],
        'a confidence and a specificity' => [[...$parameter, 'confidence' => 1, 'specificity' => 1], true],
        'a confidence above 1' => [[...$parameter, 'confidence' => 1.5], false],
        'a specificity that is not a whole number' => [[...$parameter, 'specificity' => 0.5], false],
        'an absolute source' => [[...$parameter, 'source' => ['file' => '/app/Links.php']], false],
        'a source on a drive' => [[...$parameter, 'source' => ['file' => 'C:\app\Links.php']], false],
        'a source at a backslash root' => [[...$parameter, 'source' => ['file' => '\app\Links.php']], false],
        'a source at a URL' => [[...$parameter, 'source' => ['file' => 'file:///app/Links.php']], false],
        'a source that climbs' => [[...$parameter, 'source' => ['file' => '../Links.php']], false],
        'a source that climbs from within' => [[...$parameter, 'source' => ['file' => 'app\..\..\Links.php']], false],
        'a source that is only a climb' => [[...$parameter, 'source' => ['file' => 'app/..']], false],
        'a control character in a source' => [[...$parameter, 'source' => ['file' => "app\n/Links.php"]], false],
        'an absolute symbol' => [[...$parameter, 'source' => ['file' => 'a.php', 'symbol' => '/srv/a.php::{closure}']], false],
        'a symbol at a backslash root' => [[...$parameter, 'source' => ['file' => 'a.php', 'symbol' => '\srv\a.php::{closure}']], false],
        'a symbol on a drive' => [[...$parameter, 'source' => ['file' => 'a.php', 'symbol' => 'C:/srv/a.php::{closure}']], false],
        'a control character in a symbol' => [[...$parameter, 'source' => ['file' => 'a.php', 'symbol' => "a\0b"]], false],
        'another fact\'s member' => [[...$body, 'delimiter' => ','], false],
        'examples that are not a list' => [[...$parameter, 'examples' => 'one'], false],
        'values sent as one' => [[...$parameter, 'type' => ['kind' => 'list', 'items' => $string, 'itemConstraints' => [['is' => 'oneOf', 'values' => ['title', '-title'], 'closed' => true]]], 'delimiter' => ','], true],
        'values with nothing known to be between them' => [[...$parameter, 'delimiter' => ''], false],
        'values sent as one in a header' => [[...$parameter, 'affects' => 'header', 'delimiter' => ','], false],
        'one key of an object' => [[...$parameter, 'memberOf' => 'filter', 'default' => 1], true],
        'a key of no object' => [[...$parameter, 'memberOf' => ''], false],
        'one key of a cookie' => [[...$parameter, 'affects' => 'cookie', 'memberOf' => 'filter'], false],
        'one key whose values are sent as one' => [[...$parameter, 'memberOf' => 'filter', 'delimiter' => ','], true],
        'one key with an unchecked default' => [[...$parameter, 'memberOf' => 'filter', 'default' => 1, 'defaultUnchecked' => true], false],
        'a key that may be left out' => [[...$parameter, 'memberOf' => 'filter', 'keyOptional' => true], true],
        'a key that may be left out of nothing' => [[...$parameter, 'keyOptional' => true], false],
        'a group' => [[...array_diff_key($parameter, ['type' => 1]), 'group' => true, 'description' => 'The filters.'], true],
        'a group with a type of its own' => [[...$parameter, 'group' => true], false],
        'a group that is a key itself' => [[...array_diff_key($parameter, ['type' => 1]), 'group' => true, 'memberOf' => 'filter'], false],
        'a group of cookies' => [[...array_diff_key($parameter, ['type' => 1]), 'affects' => 'cookie', 'group' => true], false],
        'values with a name and a description each' => [[...$parameter, 'constraints' => [['is' => 'oneOf', 'values' => [1, 2], 'closed' => true, 'names' => ['One', 'Two'], 'descriptions' => ['The first.', '']]]], true],
        'a value with no name' => [[...$parameter, 'constraints' => [['is' => 'oneOf', 'values' => [1], 'closed' => true, 'names' => ['']]]], false],
        'an empty format' => [[...$parameter, 'constraints' => [['is' => 'format', 'value' => '']]], true],
        'a key with keys of its own' => [[...$parameter, 'memberOf' => 'filter', 'keys' => 'brackets'], false],
        'a body that may be left out' => [[...$body, 'presence' => 'optional'], true],
        'a body that says it is about something else' => [[...$body, 'affects' => 'query'], false],
        'a body written out' => [[...array_diff_key($body, ['type' => true]), 'schema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'string']]]], true],
        'a body with limits' => [[...$body, 'constraints' => [['is' => 'maxLength', 'value' => 9]]], true],
        'limits on a body with no type beside them' => [[...array_diff_key($body, ['type' => true]), 'schema' => ['type' => 'string'], 'constraints' => [['is' => 'maxLength', 'value' => 9]]], false],
        'a body written out beside its type' => [[...$body, 'schema' => ['type' => 'string']], false],
        'a body of no type' => [array_diff_key($body, ['type' => true]), false],
        'a body sent as nothing' => [[...$body, 'mediaTypes' => []], false],
        'a body sent as something that is no media type' => [[...$body, 'mediaTypes' => ['json']], false],
        'a body whose media type has a parameter' => [[...$body, 'mediaTypes' => ['application/json; charset=utf-8']], true],
        'a body whose presence is unknown' => [[...$body, 'presence' => 'unknown'], false],
        'a default response' => [['fact' => 'error', 'affects' => 'response:default', 'status' => 'default'], true],
        'a range of statuses' => [['fact' => 'error', 'affects' => 'response:5XX', 'status' => '5XX'], true],
        'a range that does not exist' => [['fact' => 'error', 'affects' => 'response', 'status' => '6XX'], false],
        'a status that does not exist' => [['fact' => 'error', 'affects' => 'response', 'status' => 600], false],
        'part of a parameter' => [array_diff_key($parameter, ['type' => true, 'presence' => true]), true],
        'a parameter with a literal type' => [[...array_diff_key($parameter, ['type' => true]), 'schema' => ['not' => ['type' => 'null']]], true],
        'a parameter with its type said twice' => [[...$parameter, 'schema' => ['type' => 'string']], false],
        'a path parameter, and how its record is found' => [[...$parameter, 'affects' => 'path', 'presence' => 'required', 'binding' => ['key' => 'slug', 'scopedTo' => 'team', 'withTrashed' => true]], true],
        'a path parameter that may be left out' => [[...$parameter, 'affects' => 'path', 'presence' => 'optional'], false],
        'a query parameter that names a record' => [[...$parameter, 'binding' => ['key' => 'slug']], false],
        'a record found in no way' => [[...$parameter, 'affects' => 'path', 'presence' => 'required', 'binding' => new stdClass], false],
        'keys in brackets' => [[...$parameter, 'keys' => 'brackets'], true],
        'keys of a header in brackets' => [[...$parameter, 'affects' => 'header', 'keys' => 'brackets'], false],
        'a default that is not checked' => [[...$parameter, 'default' => 1, 'defaultUnchecked' => true], true],
        'no default, and it is not checked' => [[...$parameter, 'defaultUnchecked' => true], false],
        'a note the description says already' => [[...$parameter, 'constraints' => [['is' => 'note', 'note' => 'Whole.', 'inDescription' => true]]], true],
        'a response header' => [$throttled([...$header, 'description' => 'Seconds to wait.', 'example' => 30]), true],
        'a response header that does not say whether it is always sent' => [$throttled(array_diff_key($header, ['presence' => true])), true],
        'a response header with no type' => [$throttled(array_diff_key($header, ['type' => true])), false],
        'a whole Header Object' => [$throttled(['name' => 'Retry-After', 'openapi' => ['content' => []]]), true],
        'a response header that is not a token' => [$throttled([...$header, 'name' => 'Retry After']), false],
        'a body as a literal' => [[...array_diff_key($response, ['type' => true]), 'schema' => ['not' => ['type' => 'null']]], true],
        'a body with a limit' => [[...$response, 'constraints' => [['is' => 'maxLength', 'value' => 5]]], true],
        'a limit on no type' => [[...array_diff_key($response, ['type' => true]), 'schema' => [], 'constraints' => [['is' => 'maxLength', 'value' => 5]]], false],
        'a body said twice' => [[...$response, 'schema' => ['type' => 'string']], false],
        'a body in no media type' => [array_diff_key($response, ['mediaType' => true]), false],
        'a body that is the whole shape, in a media type somebody named' => [[...$response, 'isWhole' => true, 'namesMediaType' => true], true],
        'what a response with no body is the whole of' => [[...array_diff_key($response, ['type' => true, 'mediaType' => true]), 'isWhole' => true], false],
        'an example with a member made up' => [[...$examples, 'example' => ['a' => 'string'], 'filled' => ['a']], true],
        'a named example' => [[...$examples, 'examples' => ['Empty' => ['value' => []]]], true],
        'an example in no media type' => [[...array_diff_key($examples, ['mediaType' => true]), 'example' => 1], false],
        'members made up of no example' => [[...$examples, 'filled' => ['a']], false],
        'a redirect that is settled' => [[...$settled, 'status' => 302, 'standIn' => '3XX'], true],
        'a status that was settled and taken away' => [[...$settled, 'affects' => 'response', 'standIn' => 'default'], true],
        'a status a redirect range never stands in for' => [[...$settled, 'status' => 200, 'standIn' => '3XX'], false],
        'a range that is settled as another' => [[...$settled, 'status' => '2XX', 'standIn' => 'default'], false],
        'an error with a name of its own' => [['fact' => 'error', 'affects' => 'response:404', 'status' => 404, 'statusRead' => false, 'component' => 'NotFound', 'componentChosen' => false, 'componentCovers' => 'response', 'componentDescription' => 'It is gone.'], true],
        'a description of an error nobody named' => [['fact' => 'error', 'affects' => 'response:404', 'status' => 404, 'componentDescription' => 'It is gone.'], false],
        'a header parameter that is not a token' => [[...$parameter, 'affects' => 'header', 'name' => "X-Page\r\nX-Other"], false],
        'a query parameter that is not a token' => [[...$parameter, 'name' => 'filter[page]'], true],
        'an error component that is not a legal key' => [['fact' => 'error', 'status' => 404, 'component' => 'Not Found'], false],
        'a security requirement' => [['fact' => 'security', 'affects' => 'security', 'anyOf' => [['bearerAuth' => ['read:posts']]]], true],
        'a security requirement no scheme could be named by' => [['fact' => 'security', 'affects' => 'security', 'anyOf' => [['bearer auth' => ['read:posts']]]], false],
        'letting anybody in' => [['fact' => 'security', 'affects' => 'security', 'anyOf' => []], true],
        'letting anybody in, or a scheme' => [['fact' => 'security', 'affects' => 'security', 'anyOf' => [new stdClass, ['key' => []]]], true],
        'a security requirement said to affect something else' => [['fact' => 'security', 'affects' => 'query', 'anyOf' => []], false],
        'permissions, a role in one realm, and a note' => [[...$authorization, 'note' => 'Ask first.', 'requires' => [$grant, [...$grant, 'grant' => 'role', 'realm' => 'staff']]], true],
        'every ability of a token' => [[...$authorization, 'requires' => [[...$grant, 'grant' => 'tokenAbility', 'match' => 'all']]], true],
        'every one of several permissions in one requirement' => [[...$authorization, 'requires' => [[...$grant, 'match' => 'all']]], false],
        'a token\'s ability in a realm' => [[...$authorization, 'requires' => [[...$grant, 'grant' => 'tokenAbility', 'realm' => 'staff']]], false],
        'a grant nobody defined' => [[...$authorization, 'requires' => [[...$grant, 'grant' => 'guard']]], false],
        'an authorization that asks for nothing' => [[...$authorization, 'requires' => []], false],
        'rules on array items' => [[...$parameter, 'type' => ['kind' => 'list', 'items' => $string, 'itemConstraints' => [['is' => 'maxLength', 'value' => 255]]]], true],
        'an array item rule nobody defined' => [[...$parameter, 'type' => ['kind' => 'list', 'items' => $string, 'itemConstraints' => [['is' => 'max', 'value' => 255]]]], false],
    ];
});

it('holds the rest of a bundle to the rules the design states', function (Closure $change, bool $accepted): void {
    $root = dirname(__DIR__, 2).'/docs/design/multi-language';
    $bundle = json_decode((string) file_get_contents($root.'/examples/symfony.json'));
    $change($bundle);
    $draft = json_decode((string) file_get_contents($root.'/facts.schema.json'));

    expect((new Validator)->validate($bundle, $draft)->isValid())->toBe($accepted);
})->with([
    'prose that no fact says' => [function (stdClass $b): void {
        $b->operations[0]->summary = 'Lists posts.';
    }, false],
    'an operation that does not say who may call it' => [function (stdClass $b): void {
        unset($b->operations[0]->security);
    }, false],
    'an operation that says it in other words' => [function (stdClass $b): void {
        $b->operations[0]->security = 'open';
    }, false],
    'an operation that does not say whether a caller must have been granted anything' => [function (stdClass $b): void {
        unset($b->operations[0]->authorization);
    }, false],
    'an operation that says what a caller must have been granted' => [function (stdClass $b): void {
        $b->operations[0]->authorization = [(object) ['grant' => 'role', 'match' => 'any', 'values' => ['admin'], 'realm' => 'staff']];
    }, true],
    'an operation that asks for a grant nobody defined' => [function (stdClass $b): void {
        $b->operations[0]->authorization = [(object) ['grant' => 'guard', 'match' => 'any', 'values' => ['admin']]];
    }, false],
    'a group for the default tag' => [function (stdClass $b): void {
        $b->operations[0]->group = 'Blog posts';
    }, true],
    'a control character in the group' => [function (stdClass $b): void {
        $b->operations[0]->group = "Post\0";
    }, false],
    'a component name that is not a legal key' => [function (stdClass $b): void {
        $b->types->{'App\Entity\Post'}->component = 'Post/Summary';
    }, false],
    'a component name on an instance of a generic type' => [function (stdClass $b): void {
        $b->types->{'App\Entity\Post'}->component = 'PostSummary';
        $b->types->{'App\Entity\Post'}->arguments = [(object) ['kind' => 'scalar', 'scalar' => 'int']];
    }, false],
    'an item rule nobody translated, inside an argument' => [function (stdClass $b): void {
        $rule = (object) ['native' => (object) ['kind' => 'constraint', 'id' => 'iban']];
        $b->types->{'App\Entity\Post'}->arguments = [(object) ['kind' => 'list', 'items' => (object) ['kind' => 'scalar', 'scalar' => 'string'], 'itemConstraints' => [$rule]]];
    }, false],
    'a view with a component name, and a field with a default' => [function (stdClass $b): void {
        $type = $b->types->{'App\Entity\Post'};
        $type->view = 'list,public';
        $type->component = 'PostSummary';
        $type->fields[1]->default = '';
        $type->fields[1]->examples = ['Hello'];
        $type->fields[1]->deprecated = true;
    }, true],
    'an operation that says what it can be linked by' => [function (stdClass $b): void {
        $b->operations[0]->links = (object) [
            'takes' => (object) ['post' => (object) ['resource' => 'Post', 'key' => 'id', 'scopedTo' => 'user']],
            'gives' => [(object) ['status' => '200', 'resource' => 'Post', 'key' => 'id', 'pointer' => '/data/id']],
            'declared' => [(object) ['operation' => 'GET /posts', 'parameters' => (object) ['page' => 1]]],
        ];
    }, true],
    'a pointer that is none' => [function (stdClass $b): void {
        $b->operations[0]->links = (object) ['gives' => [(object) ['status' => '200', 'resource' => 'Post', 'key' => 'id', 'pointer' => 'id']]];
    }, false],
    'a parameter looked up by nothing' => [function (stdClass $b): void {
        $b->operations[0]->links = (object) ['takes' => (object) ['post' => (object) ['resource' => 'Post']]];
    }, false],
    'an operation that is a step of a workflow' => [function (stdClass $b): void {
        $b->operations[0]->workflowSteps = [(object) ['workflow' => 'publish', 'order' => 1, 'id' => 'list', 'description' => 'Find it.', 'parameters' => (object) ['page' => 1], 'body' => (object) ['a' => '$inputs.a'], 'contentType' => 'application/json', 'outputs' => (object) ['post' => '$response.body#/0/id']]];
    }, true],
    'a step with no place in its workflow' => [function (stdClass $b): void {
        $b->operations[0]->workflowSteps = [(object) ['workflow' => 'publish']];
    }, false],
    'a step whose place is no number that is kept' => [function (stdClass $b): void {
        $b->operations[0]->workflowSteps = [(object) ['workflow' => 'publish', 'order' => 1e30]];
    }, false],
    'a step that could not be sent' => [function (stdClass $b): void {
        $b->operations[0]->workflowSteps = [(object) ['workflow' => 'publish', 'unreadable' => 'A channel is no JSON.']];
    }, true],
    'a step that could not be sent, and was' => [function (stdClass $b): void {
        $b->operations[0]->workflowSteps = [(object) ['workflow' => 'publish', 'order' => 1, 'unreadable' => 'A channel is no JSON.']];
    }, false],
    'a webhook with nothing said of it' => [function (stdClass $b): void {
        $b->webhooks = [(object) ['name' => 'post.published', 'method' => 'POST', 'facts' => []]];
    }, true],
    'a webhook with no name' => [function (stdClass $b): void {
        $b->webhooks = [(object) ['method' => 'POST', 'facts' => []]];
    }, false],
    'a webhook that says who may call it' => [function (stdClass $b): void {
        $b->webhooks = [(object) ['name' => 'post.published', 'method' => 'POST', 'facts' => [(object) ['fact' => 'security', 'affects' => 'security', 'producer' => 'attribute', 'layer' => 'attribute', 'anyOf' => []]]]];
    }, false],
    'a webhook with a parameter in a path' => [function (stdClass $b): void {
        $b->webhooks = [(object) ['name' => 'post.published', 'method' => 'POST', 'facts' => [(object) ['fact' => 'parameter', 'affects' => 'path', 'producer' => 'attribute', 'layer' => 'attribute', 'name' => 'id']]]];
    }, false],
    'a webhook with a header' => [function (stdClass $b): void {
        $b->webhooks = [(object) ['name' => 'post.published', 'method' => 'POST', 'facts' => [(object) ['fact' => 'parameter', 'affects' => 'header', 'producer' => 'attribute', 'layer' => 'attribute', 'name' => 'X-Id']]]];
    }, true],
    'a webhook at a path' => [function (stdClass $b): void {
        $b->webhooks = [(object) ['name' => 'post.published', 'method' => 'POST', 'path' => '/posts', 'facts' => []]];
    }, false],
    'a diagnostic that says everything' => [function (stdClass $b): void {
        $b->diagnostics = [(object) ['severity' => 'warning', 'code' => 'route.unread', 'message' => 'Not read.', 'source' => (object) ['file' => 'src/A.php', 'line' => 3], 'routeSignature' => 'GET /posts', 'help' => "One.\nTwo."]];
    }, true],
    'a diagnostic with a severity nobody defined' => [function (stdClass $b): void {
        $b->diagnostics = [(object) ['severity' => 'fatal', 'code' => 'route.unread', 'message' => 'Not read.']];
    }, false],
    'a diagnostic found outside the project' => [function (stdClass $b): void {
        $b->diagnostics = [(object) ['severity' => 'hint', 'code' => 'route.unread', 'message' => 'Not read.', 'source' => (object) ['file' => '/srv/app/A.php']]];
    }, false],
    'a diagnostic with a message too long' => [function (stdClass $b): void {
        $b->diagnostics = [(object) ['severity' => 'info', 'code' => 'route.unread', 'message' => str_repeat('a', 65_537)]];
    }, false],
]);

it('asks of a security scheme what OpenAPI asks', function (array $scheme, bool $accepted, string $name = 'main'): void {
    $root = dirname(__DIR__, 2).'/docs/design/multi-language';
    $bundle = json_decode((string) file_get_contents($root.'/examples/symfony.json'));
    $bundle->securitySchemes = json_decode((string) json_encode([$name => $scheme]));
    $draft = json_decode((string) file_get_contents($root.'/facts.schema.json'));

    expect((new Validator)->validate($bundle, $draft)->isValid())->toBe($accepted);
})->with(function (): iterable {
    $key = ['type' => 'apiKey', 'name' => 'X-Key', 'in' => 'header'];
    $bearer = ['type' => 'http', 'scheme' => 'bearer'];
    $connect = ['type' => 'openIdConnect', 'openIdConnectUrl' => 'https://id.example.test/.well-known/openid-configuration'];

    yield 'an API key' => [$key, true];
    yield 'an API key with no name' => [['type' => 'apiKey', 'in' => 'header'], false];
    yield 'an API key that does not say where' => [['type' => 'apiKey', 'name' => 'X-Key'], false];
    yield 'an API key in the body' => [[...$key, 'in' => 'body'], false];
    yield 'an API key header that is not a token' => [[...$key, 'name' => 'X Key'], false];
    yield 'an API key in a query parameter that is not a token' => [[...$key, 'name' => 'auth[key]', 'in' => 'query'], true];
    yield 'a control character in an API key name' => [[...$key, 'name' => "key\0", 'in' => 'query'], false];
    yield 'a bearer token' => [[...$bearer, 'bearerFormat' => 'JWT', 'description' => 'A token.'], true];
    yield 'HTTP with no scheme' => [['type' => 'http'], false];
    yield 'an HTTP scheme that is not a token' => [[...$bearer, 'scheme' => 'bearer token'], false];
    yield 'a bearer format on basic' => [['type' => 'http', 'scheme' => 'basic', 'bearerFormat' => 'JWT'], false];
    yield 'mutual TLS' => [['type' => 'mutualTLS'], true];
    yield 'a type OpenAPI does not have' => [['type' => 'bearer'], false];
    yield 'no type' => [['scheme' => 'bearer'], false];
    yield 'a member of another type' => [[...$bearer, 'in' => 'header'], false];
    yield 'a misspelled member' => [[...$bearer, 'bearerFromat' => 'JWT'], false];
    yield 'a name that is not a legal key' => [$bearer, false, 'main scheme'];
    yield 'OpenID Connect' => [$connect, true];
    yield 'OpenID Connect with no URL' => [['type' => 'openIdConnect'], false];
    yield 'a URL that is not http' => [[...$connect, 'openIdConnectUrl' => 'javascript:alert(1)'], false];
    yield 'OAuth with no flows' => [['type' => 'oauth2'], false];
    yield 'a flow OpenAPI does not have' => [['type' => 'oauth2', 'flows' => ['magic' => ['scopes' => ['a' => 'A']]]], false];

    $flows = [
        'implicit' => ['authorizationUrl'],
        'password' => ['tokenUrl'],
        'clientCredentials' => ['tokenUrl'],
        'authorizationCode' => ['authorizationUrl', 'tokenUrl'],
        'deviceAuthorization' => ['deviceAuthorizationUrl', 'tokenUrl'],
    ];

    foreach ($flows as $flow => $urls) {
        $members = [...array_fill_keys($urls, 'https://id.example.test/oauth'), 'scopes' => ['read' => 'Read posts.']];

        yield $flow => [['type' => 'oauth2', 'flows' => [$flow => $members]], true];
        yield $flow.' with a member of no flow' => [['type' => 'oauth2', 'flows' => [$flow => [...$members, 'url' => 'https://id.example.test']]], false];

        foreach (array_keys($members) as $member) {
            yield $flow.' without '.$member => [['type' => 'oauth2', 'flows' => [$flow => array_diff_key($members, [$member => true])]], false];
        }

        foreach ($urls as $url) {
            yield $flow.' with a '.$url.' that is not http' => [['type' => 'oauth2', 'flows' => [$flow => [...$members, $url => 'ftp://id.example.test']]], false];
        }
    }
});

it('holds a fact to the rules the design states', function (array $fact, bool $accepted): void {
    $root = dirname(__DIR__, 2).'/docs/design/multi-language';
    $bundle = json_decode((string) file_get_contents($root.'/examples/laravel-go.json'), true);
    $bundle['operations'][0]['facts'] = [$fact];
    $draft = json_decode((string) file_get_contents($root.'/facts.schema.json'));

    $document = json_decode((string) json_encode($bundle));

    expect((new Validator)->validate($document, $draft)->isValid())->toBe($accepted);
})->with([
    'a known fact' => [['fact' => 'openapi', 'affects' => 'operation', 'producer' => 'inference', 'layer' => 'inference', 'target' => '/x-a', 'value' => 1], true],
    'a write of an extension\'s own' => [['fact' => 'openapi', 'affects' => 'query', 'producer' => 'Acme Docs', 'layer' => 'config', 'target' => '/parameters/query:a/description', 'value' => 'Too.', 'isNote' => true, 'inDescription' => true], true],
    'a known fact of a producer nobody knows' => [['fact' => 'parameter', 'name' => 'a', 'affects' => 'query', 'producer' => 'Acme Docs', 'layer' => 'integration'], false],
    'a known fact at the layer of the settings' => [['fact' => 'parameter', 'name' => 'a', 'affects' => 'query', 'producer' => 'inference', 'layer' => 'config'], false],
    'what only a note says' => [['fact' => 'openapi', 'affects' => 'operation', 'producer' => 'inference', 'layer' => 'inference', 'target' => '/x-a', 'value' => 1, 'inDescription' => true], false],
    'a fact nobody has defined yet' => [['fact' => 'acme.new', 'affects' => 'query', 'producer' => 'inference', 'layer' => 'inference'], false],
    'one that does not say what it affects' => [['fact' => 'openapi', 'producer' => 'inference', 'layer' => 'inference', 'target' => '/x-a', 'value' => 1], false],
    'a known fact missing a member' => [['fact' => 'parameter', 'affects' => 'query', 'producer' => 'inference', 'layer' => 'inference', 'type' => ['kind' => 'null']], false],
    'an absolute path' => [['fact' => 'openapi', 'affects' => 'operation', 'producer' => 'inference', 'layer' => 'inference', 'target' => '/x-a', 'value' => 1, 'source' => ['file' => '/home/app.go']], false],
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

it('holds a literal type, and what every type may spell, to the rules the design states', function (Closure $change, bool $accepted): void {
    $root = dirname(__DIR__, 2).'/docs/design/multi-language';
    $bundle = json_decode((string) file_get_contents($root.'/examples/symfony.json'));
    $literal = (object) ['identity' => 'App\Page', 'name' => 'Page', 'namespace' => ['App'], 'schema' => (object) ['type' => 'object']];
    $bundle->types->Page = $literal;
    $change($literal, $bundle);
    $draft = json_decode((string) file_get_contents($root.'/facts.schema.json'));

    expect((new Validator)->validate($bundle, $draft)->isValid())->toBe($accepted);
})->with([
    'a literal' => [function (): void {}, true],
    'a view of one' => [function (stdClass $t): void {
        $t->view = 'request/kind=a';
    }, true],
    'one that stands for no type' => [function (stdClass $t): void {
        unset($t->identity, $t->namespace);
    }, true],
    'a view of no type' => [function (stdClass $t): void {
        unset($t->identity, $t->namespace);
        $t->view = 'page';
    }, false],
    'an identity with no namespace' => [function (stdClass $t): void {
        unset($t->namespace);
    }, false],
    'a namespace with no identity' => [function (stdClass $t): void {
        unset($t->identity);
    }, false],
    'fields that stand for no type' => [function (stdClass $t): void {
        unset($t->identity, $t->namespace, $t->schema);
        $t->fields = [];
    }, true],
    'a type that does not say what it is' => [function (stdClass $t): void {
        unset($t->schema);
    }, false],
    'cases' => [function (stdClass $t): void {
        unset($t->schema);
        $t->description = 'Where a page is.';
        $t->cases = [(object) ['name' => 'Draft', 'value' => 'draft', 'description' => 'Not visible yet.'], (object) ['name' => 'Live', 'value' => 'live']];
    }, true],
    'a case with no name' => [function (stdClass $t): void {
        unset($t->schema);
        $t->cases = [(object) ['value' => 'draft']];
    }, false],
    'a literal and fields' => [function (stdClass $t): void {
        $t->fields = [];
    }, false],
    'a literal that is not an object' => [function (stdClass $t): void {
        $t->schema = true;
    }, false],
    'as many segments as may be' => [function (stdClass $t): void {
        $t->namespace = array_fill(0, 32, 'App');
    }, true],
    'one segment too many' => [function (stdClass $t): void {
        $t->namespace = array_fill(0, 33, 'App');
    }, false],
    'spellings as long as may be' => [function (stdClass $t): void {
        $t->identity = $t->name = $t->view = $t->component = str_repeat('a', 512);
        $t->namespace = [str_repeat('é', 512)];
    }, true],
    'an identity too long' => [function (stdClass $t): void {
        $t->identity = str_repeat('a', 513);
    }, false],
    'a name too long' => [function (stdClass $t): void {
        $t->name = str_repeat('a', 513);
    }, false],
    'a view too long' => [function (stdClass $t): void {
        $t->view = str_repeat('a', 513);
    }, false],
    'a component name too long' => [function (stdClass $t): void {
        $t->component = str_repeat('a', 513);
    }, false],
    'a segment too long' => [function (stdClass $t): void {
        $t->namespace = [str_repeat('a', 513)];
    }, false],
    'a key too long' => [function (stdClass $t, stdClass $b): void {
        $b->types->{str_repeat('a', 513)} = $t;
    }, false],
    'as many types as may be' => [function (stdClass $t, stdClass $b): void {
        $b->types = (object) array_fill_keys(array_map(static fn (int $n): string => "t{$n}", range(1, 20_000)), $t);
    }, true],
    'one type too many' => [function (stdClass $t, stdClass $b): void {
        $b->types = (object) array_fill_keys(array_map(static fn (int $n): string => "t{$n}", range(1, 20_001)), $t);
    }, false],
]);

/** Every adapter owes this: the core joins the segments into a published name and never recases one. */
it('sends namespace segments that read as words', function (string $example): void {
    $bundle = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/docs/design/multi-language/examples/'.$example), true);
    $segments = array_merge(...array_column($bundle['types'], 'namespace'));

    expect($segments)->not->toBe([]);

    foreach ($segments as $segment) {
        expect($segment)->toMatch('/\A[A-Z][A-Za-z0-9]*\z/');
    }
})->with(['laravel-go.json', 'laravel-php.json', 'laravel-rust.json', 'symfony.json']);
