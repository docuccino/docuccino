<?php

declare(strict_types=1);

use Docuccino\Core\Additions\AdditionFiles;
use Docuccino\Core\Contract\ContractIndex;
use Docuccino\Core\Contract\Coverage\CoverageReport;
use Docuccino\Core\Diagnostics\Diagnostic;
use Docuccino\Core\Diagnostics\Severity;
use Docuccino\Core\Document\Operation;
use Docuccino\Core\Emit\EmitOptions;
use Docuccino\Core\Emit\Formats;
use Docuccino\Core\Emit\ProvenanceLevel;
use Docuccino\Core\Extensions\Context\DocumentConfig;
use Docuccino\Core\Extensions\Schema\ComponentRegistry;
use Docuccino\Core\Identity\IdentityGenerator;
use Docuccino\Core\Identity\OperationIdentities;
use Docuccino\Core\Overlay\OverlayDocument;
use Docuccino\Core\Pipeline\Assembler;
use Docuccino\Core\Pipeline\DocumentCompiler;
use Docuccino\Core\Pipeline\GenerationResult;
use Docuccino\Core\Pipeline\OperationFragment;
use Docuccino\Core\Provenance\ProvenanceRecord;
use Docuccino\Core\SpecValidation\OpenApiMetaSchema;
use Docuccino\Core\SpecValidation\Validator;

/*
 * OpenAPI written by hand joins the document of an application. The code here is one route, `GET /invoices/{invoice}`,
 * which publishes `Invoice`; whatever a file says, those two stay as they are.
 */

/**
 * @param  array<string, string>  $files
 * @param  array<string, mixed>  $raw
 */
$build = static function (array $files, array $raw = [], array $overlays = []): GenerationResult {
    $identity = new IdentityGenerator;
    $components = new ComponentRegistry;
    $components->registerSchema('Invoice', ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]], 'App\\Invoice');
    $components->registerSchema('Unused', ['type' => 'object'], 'App\\Unused');
    $operation = Operation::fromArray([
        'operationId' => 'invoices.show',
        'tags' => ['Invoices'],
        'responses' => ['200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Invoice']]]]],
    ]);

    return (new DocumentCompiler(new Assembler('docuccino'), new Validator, '1.0.0'))->compile(
        new DocumentConfig('default', ['title' => 'T', 'version' => '1.0.0'], security: $raw['security'] ?? [], tags: $raw['tags'] ?? [], raw: $raw),
        [new OperationFragment('/invoices/{invoice}', 'get', (new OperationIdentities)->stamp($operation, $identity->operationId('doc:default', 'GET', '/invoices/{invoice}')), 'GET /invoices/{invoice}')],
        $components,
        overlays: $overlays,
        additions: $files,
    );
};
$codes = static fn (GenerationResult $result): array => array_map(static fn (Diagnostic $diagnostic): string => $diagnostic->code, $result->diagnostics);
$export = static fn (GenerationResult $result, string $format = 'openapi-3.2'): array => (array) json_decode(Formats::emit($format, $result->document, new EmitOptions)->output, true);
$ok = ['responses' => ['200' => ['description' => 'OK']]];
$json = static fn (array $document): string => (string) json_encode(['openapi' => '3.1.0', 'info' => ['title' => 'By hand', 'version' => '9'], ...$document]);

it('publishes a route of which a file says only the path', function () use ($build, $codes): void {
    $result = $build(['docs/legacy.yaml' => <<<'YAML'
        paths:
          /reports/{report}:
            get:
              responses:
                '200': { description: The report. }
        YAML]);

    $document = $result->document->toArray();
    $operation = $document['paths']['/reports/{report}']['get'];

    expect($codes($result))->toBe([])
        ->and($operation['operationId'])->toBe('get.reports.@report')
        ->and($operation['x-docuccino'])->toBe([
            // What the same route would have if the code had it, whatever it calls the parameter.
            'id' => (new IdentityGenerator)->operationId('doc:default', 'GET', '/reports/{id}'),
            'provenance' => [['producer' => ProvenanceRecord::BY_HAND, 'layer' => 'integration', 'fields' => ['responses'], 'source' => ['file' => 'docs/legacy.yaml', 'line' => 3]]],
        ])
        ->and($document['info']['title'])->toBe('T');
    foreach (array_keys(OpenApiMetaSchema::SCHEMAS) as $format) {
        expect(OpenApiMetaSchema::findings($format, json_decode(Formats::emit($format, $result->document, new EmitOptions)->output)))->toBe([]);
    }
});

it('adds operations, webhooks, components and tags, and says nothing of what every file has', function () use ($build, $codes, $export, $json, $ok): void {
    $result = $build(['a.json' => $json([
        'paths' => ['/reports' => ['get' => ['tags' => ['Reports'], 'responses' => ['200' => ['$ref' => '#/components/responses/Report']]]]],
        'webhooks' => ['report.ready' => ['post' => ['requestBody' => ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Report']]]], ...$ok]]],
        'components' => [
            'schemas' => ['Report' => ['type' => 'object', 'properties' => ['invoice' => ['$ref' => '#/components/schemas/Invoice'], 'x-docuccino' => ['type' => 'string']]], 'Anything' => (object) [], 'Any' => true],
            'responses' => ['Report' => ['description' => 'A report', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Report']]]]],
        ],
        'tags' => [['name' => 'Reports', 'description' => 'Made at night', 'externalDocs' => ['url' => 'https://example.com']]],
    ])]);
    $document = $export($result);

    expect($codes($result))->toBe([])
        ->and($document['paths']['/reports']['get']['responses']['200'])->toBe(['$ref' => '#/components/responses/Report'])
        ->and($document['webhooks']['report.ready']['post']['operationId'])->toBe('report.ready')
        // The code's own, by the name it has in the document; and a property may be called anything.
        ->and($document['components']['schemas']['Report']['properties'])->toBe(['invoice' => ['$ref' => '#/components/schemas/Invoice'], 'x-docuccino' => ['type' => 'string']])
        ->and(array_keys($document['components']['schemas']))->toBe(['Any', 'Anything', 'Invoice', 'Report'])
        ->and($document['tags'])->toBe([['name' => 'Reports', 'description' => 'Made at night', 'externalDocs' => ['url' => 'https://example.com']]])
        ->and($result->document->toArray()['webhooks']['report.ready']['post']['x-docuccino']['id'])->toBe((new IdentityGenerator)->webhookId('doc:default', 'post', 'report.ready'));
});

it('moves nothing the code publishes', function () use ($build, $json, $ok): void {
    $before = $build([])->document->toArray();
    $after = $build(['a.json' => $json(['paths' => ['/reports' => ['get' => $ok]], 'components' => ['schemas' => ['Report' => ['type' => 'string']]]])])->document->toArray();
    unset($after['paths']['/reports'], $after['components']['schemas']['Report'], $after['x-docuccino']['document']['contentHash'], $before['x-docuccino']['document']['contentHash']);

    expect($after)->toBe($before);
});

it('keeps what the code says, and says who tried to say otherwise', function () use ($build, $codes, $json, $ok): void {
    $result = $build(['a.json' => $json([
        'paths' => ['/invoices/{id}' => ['get' => ['summary' => 'Mine', ...$ok], 'delete' => $ok]],
        'components' => ['schemas' => ['Invoice' => ['type' => 'string']]],
        'tags' => [['name' => 'Invoices', 'description' => 'Mine']],
    ])], ['tags' => ['definitions' => [['name' => 'Invoices', 'description' => 'Ours']]]]);
    $document = $result->document->toArray();

    expect($codes($result))->toBe(array_fill(0, 4, 'additions.already-documented'))
        ->and(array_unique(array_map(static fn (Diagnostic $diagnostic): Severity => $diagnostic->severity, $result->diagnostics), SORT_REGULAR))->toBe([Severity::Error])
        ->and(implode("\n", array_map(static fn (Diagnostic $diagnostic): string => $diagnostic->message, $result->diagnostics)))->toContain('GET /invoices/{id} in a.json', 'components.schemas.Invoice in a.json', 'The tag "Invoices" in a.json')
        ->and($document['paths']['/invoices/{invoice}']['get'])->not->toHaveKey('summary')
        ->and($document['paths']['/invoices/{invoice}'])->not->toHaveKey('delete')
        ->and($document['components']['schemas']['Invoice']['type'])->toBe('object')
        ->and($document['tags'])->toBe([['name' => 'Invoices', 'description' => 'Ours']]);
});

it('takes what two files say from the first by path, and lets them share a component', function () use ($build, $codes, $json, $ok): void {
    $error = ['schemas' => ['Error' => ['type' => 'object']]];
    $files = [
        'a.json' => $json(['paths' => ['/reports' => ['get' => ['summary' => 'A', ...$ok]]], 'components' => $error, 'tags' => [['name' => 'R']]]),
        'b.json' => $json(['paths' => ['/reports' => ['get' => ['summary' => 'B', ...$ok]]], 'components' => $error, 'tags' => [['name' => 'R']]]),
    ];
    $result = $build($files);

    expect($codes($result))->toBe(['additions.already-documented'])
        ->and($result->diagnostics[0]->message)->toBe('GET /reports in b.json was not published: a.json states it too, and comes first.')
        ->and($result->document->toArray()['paths']['/reports']['get']['summary'])->toBe('A');
});

it('sees one route in two paths that differ by the name of a parameter', function () use ($build, $codes, $json, $ok): void {
    $result = $build(['a.json' => $json(['paths' => ['/reports/{a}' => ['get' => $ok], '/reports/{b}' => ['get' => $ok]]])]);

    expect($codes($result))->toBe(['additions.already-documented'])
        ->and(array_keys($result->document->toArray()['paths']))->toEqualCanonicalizing(['/invoices/{invoice}', '/reports/{a}']);
});

it('publishes nothing of a file that is not valid OpenAPI, and says where', function (string $text, string $says, ?int $line) use ($build, $codes): void {
    $result = $build(['docs/bad.yaml' => $text]);

    expect($codes($result))->toBe(['additions.invalid'])
        ->and($result->diagnostics[0]->message)->toContain('docs/bad.yaml is not valid OpenAPI', $says)
        ->and($result->diagnostics[0]->source?->line)->toBe($line)
        ->and(array_keys($result->document->toArray()['paths']))->toBe(['/invoices/{invoice}']);
})->with([
    'a parameter that is nowhere' => ["paths:\n  /a:\n    get:\n      parameters:\n        - { name: page, schema: {} }\n  /b:\n    get:\n      responses: { '200': { description: OK } }\n", 'line 5, /paths/~1a/get/parameters/0', 5],
    'a path without its slash' => ["paths:\n  a:\n    get:\n      responses: { '200': { description: OK } }\n", '/paths', 2],
    'text that is no YAML' => ["paths:\n  /a: [\n", 'not valid YAML', 3],
    'a list' => ["- a\n", 'docs/bad.yaml', null],
    'nothing' => ['', 'empty', null],
    'JSON that names a path twice' => ["{\"paths\": {\n\"/a\": {},\n\"\\/a\": {\"get\": {\"security\": [], \"responses\": {}}}}}", 'line 3, column 1: its object has a member of this name already', 3],
    'Swagger' => ["openapi: 2.0.0\npaths: {}\n", 'OpenAPI "2.0.0"', 1],
]);

it('leaves out what refers to nothing, and whatever needs that, and keeps the rest', function (string $ref) use ($build, $codes, $json): void {
    $answer = static fn (string $to): array => ['responses' => ['200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => ['$ref' => $to]]]]]];
    $result = $build(['a.json' => $json([
        'paths' => [
            '/whole' => ['get' => $answer('#/components/schemas/Whole')],
            '/broken' => ['get' => $answer('#/components/schemas/Outer')],
            '/into' => ['get' => $answer('#/components/schemas/Outer/properties/inner')],
        ],
        'components' => ['schemas' => [
            'Whole' => ['type' => 'object', 'properties' => ['self' => ['$ref' => '#/components/schemas/Whole']], 'example' => ['$ref' => '#/not/a/reference']],
            'Outer' => ['type' => 'object', 'properties' => ['inner' => ['$ref' => '#/components/schemas/Inner']]],
            'Inner' => ['type' => 'object', 'properties' => ['gone' => ['$ref' => $ref]]],
        ]],
    ])]);
    $document = $result->document->toArray();

    expect($codes($result))->toBe(array_fill(0, 4, 'additions.unresolved-reference'))
        ->and(array_keys($document['paths']))->toEqualCanonicalizing(['/invoices/{invoice}', '/whole'])
        ->and(array_keys($document['components']['schemas']))->toBe(['Invoice', 'Whole'])
        ->and(OpenApiMetaSchema::referenceFindings(json_decode((string) json_encode($document))))->toBe([])
        ->and(implode(' ', array_map(static fn (Diagnostic $diagnostic): string => $diagnostic->message, $result->diagnostics)))->toContain("components.schemas.Inner in a.json refers to {$ref}, which nothing in the document defines");
})->with(['#/components/schemas/Gone', 'other.yaml#/components/schemas/Gone', 'https://example.com/schema.json', 'Invoice', '#/components/schemas/Unused']);

it('reads the targets of a discriminator as references', function (string $target, array $expected) use ($build, $codes, $json): void {
    $result = $build(['a.json' => $json(['components' => ['schemas' => [
        'Pet' => ['oneOf' => [['$ref' => '#/components/schemas/Dog']], 'discriminator' => ['propertyName' => 'kind', 'mapping' => ['dog' => $target]]],
        'Dog' => ['type' => 'object'],
    ]]])]);

    expect($codes($result))->toBe($expected);
})->with([['Dog', []], ['#/components/schemas/Dog', []], ['Cat', ['additions.unresolved-reference']], ['#/components/schemas/Cat', ['additions.unresolved-reference']]]);

it('gives a route that states no security what the document asks for', function (array $file, array $operation, ?array $expected) use ($build, $codes, $json, $ok): void {
    $schemes = ['key' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Key']];
    $result = $build(['a.json' => $json([...$file, 'paths' => ['/reports' => ['get' => [...$operation, ...$ok]]], 'components' => ['securitySchemes' => $schemes]])], [
        'security' => ['schemes' => ['bearer' => ['type' => 'http', 'scheme' => 'bearer']], 'document' => [['bearer' => []]]],
    ]);
    $document = $result->document->toArray();

    expect($codes($result))->toBe([])
        ->and($document['security'])->toBe([['bearer' => []]])
        // Absent is the document's requirement. An empty list would say that anybody may call it.
        ->and($document['paths']['/reports']['get']['security'] ?? null)->toBe($expected);
})->with([
    'nothing' => [[], [], null],
    'an empty list for the file' => [['security' => []], [], null],
    'one for the file' => [['security' => [['key' => []]]], [], [['key' => []]]],
    'one for the file and public itself' => [['security' => [['key' => []]]], ['security' => []], []],
    'public itself' => [[], ['security' => []], []],
]);

it('writes on each operation what its path and its file say for all', function () use ($build, $codes, $json, $ok): void {
    $parameter = static fn (string $name, string $says): array => ['name' => $name, 'in' => 'query', 'description' => $says, 'schema' => ['type' => 'string']];
    $result = $build(['a.json' => $json([
        'servers' => [['url' => 'https://old.example.com']],
        'paths' => ['/reports' => [
            'summary' => 'Reports',
            'parameters' => [$parameter('a', 'shared'), ['$ref' => '#/components/parameters/B'], ['$ref' => '#/components/parameters/C']],
            'get' => ['parameters' => [$parameter('a', 'own'), $parameter('b', 'own')], ...$ok],
            'post' => ['summary' => 'Make one', 'servers' => [['url' => 'https://new.example.com']], ...$ok],
        ]],
        'components' => ['parameters' => ['B' => $parameter('b', 'shared'), 'C' => $parameter('c', 'shared')]],
    ])]);
    ['get' => $get, 'post' => $post] = $result->document->toArray()['paths']['/reports'];

    expect($codes($result))->toBe([])
        ->and(array_map(static fn (array $one): string => $one['$ref'] ?? "{$one['name']} {$one['description']}", $get['parameters']))->toBe(['a own', 'b own', '#/components/parameters/C'])
        // A parameter stated elsewhere has no name here to make an id of.
        ->and($get['parameters'][2])->not->toHaveKey('x-docuccino')
        ->and([$get['summary'], $post['summary']])->toBe(['Reports', 'Make one'])
        ->and([$get['servers'][0]['url'], $post['servers'][0]['url']])->toBe(['https://old.example.com', 'https://new.example.com']);
});

it('is known by its host, as a route of the code that is bound to one', function (array $urls, ?string $host) use ($build, $json, $ok): void {
    $servers = $urls === [] ? [] : ['servers' => array_map(static fn (string $url): array => ['url' => $url], $urls)];
    $document = $build(['a.json' => $json(['paths' => ['/reports' => ['get' => [...$servers, ...$ok]]]])])->document->toArray();

    expect($document['paths']['/reports']['get']['x-docuccino']['id'])->toBe((new IdentityGenerator)->operationId('doc:default', 'GET', '/reports', $host));
})->with([
    'none' => [[], null],
    'one' => [['https://old.example.com:8443/base'], 'old.example.com'],
    'one over two schemes' => [['http://old.example.com', 'https://old.example.com'], 'old.example.com'],
    'two' => [['https://a.example.com', 'https://b.example.com'], null],
    'a path alone' => [['/v1'], null],
    'a template' => [['https://{account}.example.com'], '{tenant}.example.com'],
]);

it('reads each version in its own meaning', function (?string $version, array $schema, array $expected) use ($build, $codes, $export, $ok): void {
    $result = $build(['a.json' => (string) json_encode([...($version === null ? [] : ['openapi' => $version]), 'paths' => ['/reports' => ['get' => $ok]], 'components' => ['schemas' => ['Report' => $schema]]])]);

    expect($codes($result))->toBe([])
        ->and($export($result)['components']['schemas']['Report'])->toBe($expected);
})->with([
    '3.0' => ['3.0.3', ['type' => 'string', 'nullable' => true], ['type' => ['string', 'null']]],
    '3.1' => ['3.1.1', ['type' => ['string', 'null']], ['type' => ['string', 'null']]],
    '3.2' => ['3.2.0', ['type' => ['string', 'null']], ['type' => ['string', 'null']]],
    'none' => [null, ['type' => ['string', 'null']], ['type' => ['string', 'null']]],
]);

it('takes a method that looks like a number', function () use ($build, $codes, $ok): void {
    $result = $build(['a.json' => (string) json_encode(['paths' => ['/n' => ['additionalOperations' => ['123' => $ok]]]])]);

    expect($codes($result))->toBe([])
        ->and($result->document->toArray()['paths']['/n']['additionalOperations'])->toHaveKey('123');
});

it('writes one method called 0 as a name, and no list', function () use ($build, $ok): void {
    $result = $build(['a.json' => (string) json_encode(['paths' => ['/n' => ['additionalOperations' => (object) ['0' => $ok]]]])]);

    expect(OpenApiMetaSchema::findings('openapi-3.2', json_decode(Formats::emit('openapi-3.2', $result->document, new EmitOptions)->output)))->toBe([]);
});

it('reads a link component as it reads a link', function (string $operationId, array $published) use ($build, $json, $ok): void {
    $result = $build(['a.json' => $json([
        'components' => ['links' => ['To' => ['operationId' => $operationId]]],
        'paths' => ['/m' => ['get' => ['operationId' => 'm', ...$ok]], '/n' => ['get' => ['responses' => ['200' => ['description' => 'OK', 'links' => ['to' => ['$ref' => '#/components/links/To']]]]]]],
    ])]);

    expect(array_keys($result->document->toArray()['paths']))->toBe($published)
        ->and(array_map(static fn (Diagnostic $diagnostic): string => $diagnostic->message, $result->diagnostics))->toBe($operationId !== 'ghost' ? [] : [
            'components.links.To in a.json refers to the operationId "ghost", which nothing in the document defines, so it was not published.',
            'GET /n in a.json refers to #/components/links/To, which its file states but which was not published, so it was not published.',
        ]);
    if ($operationId === 'ghost') {
        expect($result->diagnostics[0]->help)->toContain('`operationId`')->not->toContain('#/components');
    }
})->with([
    'to an operation of the file' => ['m', ['/invoices/{invoice}', '/m', '/n']],
    'to one of the code' => ['invoices.show', ['/invoices/{invoice}', '/m', '/n']],
    'to nothing' => ['ghost', ['/invoices/{invoice}', '/m']],
]);

it('publishes nothing twice, and gives every part it leaves out a true report', function (array $files, array $published, array $reports) use ($build, $export, $json): void {
    $result = $build(array_map($json, $files));
    $document = $export($result);
    $operations = [];
    foreach ($document['paths'] as $path => $item) {
        foreach ($item as $method => $operation) {
            $operations["{$method} {$path}"] = $operation['operationId'];
        }
    }

    expect($operations)->toEqual(['get /invoices/{invoice}' => 'invoices.show', ...$published])
        ->and(array_map(static fn (Diagnostic $diagnostic): string => $diagnostic->message, $result->diagnostics))->toEqualCanonicalizing($reports);
})->with(static function () use ($ok): array {
    $to = static fn (string $schema): array => ['responses' => ['200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => ['$ref' => "#/components/schemas/{$schema}"]]]]]];
    $a = static fn (string $path, string $id, array $more, string $method = 'get'): array => ['paths' => [$path => [$method => ['operationId' => $id, ...$more]]]];
    $gone = 'refers to #/components/schemas/Gone, which nothing in the document defines, so it was not published.';
    $too = '; that part is left out as well, see its own report.';

    return [
        'an operationId of a part that falls' => [
            ['a.json' => $a('/a', 'x', $to('Gone')), 'b.json' => $a('/b', 'x', $ok)],
            [],
            ["GET /a in a.json {$gone}", 'GET /b in b.json was not published: another operation in a.json has its operationId "x", and a client names a function after each'.$too],
        ],
        'the operationId of the code, by a part that would fall and by one that would not' => [
            ['a.json' => $a('/a', 'invoices.show', $to('Gone')), 'b.json' => $a('/b', 'invoices.show', $ok), 'c.json' => $a('/c', 'c', $ok)],
            ['get /c' => 'c'],
            array_map(static fn (string $of): string => "GET {$of} was not published: another operation in the document has its operationId \"invoices.show\", and a client names a function after each.", ['/a in a.json', '/b in b.json']),
        ],
        'a path as a part that falls writes it' => [
            ['a.json' => $a('/r/{a}', 'x', $to('Gone')), 'b.json' => $a('/r/{b}', 'y', $ok, 'post')],
            [],
            ["GET /r/{a} in a.json {$gone}", 'POST /r/{b} in b.json was not published: a.json writes this path as /r/{a}, and OpenAPI takes the two for one path'.$too],
        ],
        'the place of a part that falls' => [
            ['a.json' => $a('/a', 'x', $to('Gone')), 'b.json' => $a('/a', 'y', $ok)],
            [],
            ["GET /a in a.json {$gone}", 'GET /a in b.json was not published: a.json states it too, and comes first'.$too],
        ],
        'a component that falls, and what needs the one that lost to it' => [
            ['a.json' => ['components' => ['schemas' => ['Report' => ['$ref' => '#/components/schemas/Gone']]]], 'b.json' => ['components' => ['schemas' => ['Report' => ['type' => 'string']]], ...$a('/b', 'x', $to('Report'))]],
            [],
            [
                "components.schemas.Report in a.json {$gone}",
                'components.schemas.Report in b.json was not published: a.json states it too, and comes first'.$too,
                'GET /b in b.json refers to #/components/schemas/Report, which its file states but which was not published, so it was not published.',
            ],
        ],
        'an operationId of a part that stays' => [
            ['a.json' => $a('/a', 'x', $ok), 'b.json' => $a('/b', 'x', $ok), 'c.json' => $a('/c', 'x', $ok)],
            ['get /a' => 'x'],
            array_map(static fn (string $of): string => "GET {$of} was not published: another operation in a.json has its operationId \"x\", and a client names a function after each.", ['/b in b.json', '/c in c.json']),
        ],
    ];
});

it('gives what two files state to the first by path, in whatever order it gets them', function () use ($build, $json, $ok): void {
    $file = static fn (string $summary): string => $json(['paths' => ['/reports' => ['get' => ['summary' => $summary, ...$ok]]]]);

    expect($build(['b.json' => $file('b'), 'a.json' => $file('a')])->document->toArray()['paths']['/reports']['get']['summary'])->toBe('a');
});

it('reads a component two files state alike by what each of them means with it', function () use ($build, $codes, $json, $ok): void {
    $link = ['components' => ['links' => ['To' => ['operationId' => 'x']]]];
    $linked = ['get' => ['responses' => ['200' => ['description' => 'OK', 'links' => ['to' => ['$ref' => '#/components/links/To']]]]]];
    $x = ['/x' => ['get' => ['operationId' => 'x', ...$ok]]];
    $result = $build(['a.json' => $json(['paths' => $x]), 'b.json' => $json([...$link, 'paths' => [...$x, '/b' => $linked]]), 'c.json' => $json([...$link, 'paths' => ['/c' => $linked]])]);

    expect(array_keys($result->document->toArray()['paths']))->toBe(['/invoices/{invoice}', '/x', '/c'])
        ->and($codes($result))->toBe(['additions.unresolved-reference', 'additions.unresolved-reference', 'additions.already-documented']);
});

it('says a component two files state alike is from the first', function () use ($build, $codes, $json): void {
    $file = $json(['components' => ['schemas' => ['Report' => ['type' => 'string']]]]);
    $result = $build(['b.json' => $file, 'a.json' => $file]);

    expect($codes($result))->toBe([])
        ->and($result->document->toArray()['components']['schemas']['Report']['x-docuccino']['provenance'][0]['source']['file'])->toBe('a.json');
});

it('keeps a component two files state alike when one of them loses what it refers to', function () use ($build, $codes, $json): void {
    $refers = static fn (string $name): array => ['$ref' => "#/components/schemas/{$name}"];
    $operation = ['get' => ['responses' => ['200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => $refers('Box')]]]]]];
    $file = static fn (string $path, string $part): string => $json(['components' => ['schemas' => ['Box' => $refers('Part'), 'Part' => ['type' => $part]]], 'paths' => [$path => $operation]]);
    $result = $build(['a.json' => $json(['components' => ['schemas' => ['Part' => ['type' => 'string']]]]), 'b.json' => $file('/b', 'integer'), 'c.json' => $file('/c', 'string')]);

    expect(array_keys($result->document->toArray()['paths']))->toBe(['/invoices/{invoice}', '/c'])
        ->and($codes($result))->toBe(['additions.already-documented', 'additions.unresolved-reference', 'additions.unresolved-reference'])
        ->and($result->document->toArray()['components']['schemas']['Box']['x-docuccino']['provenance'][0]['source']['file'])->toBe('c.json');
});

it('takes a name that looks like a number', function () use ($build, $codes, $json, $ok): void {
    $result = $build(['a.json' => $json(['webhooks' => ['1' => ['post' => $ok]], 'components' => ['responses' => ['404' => ['description' => 'Gone']]], 'tags' => [['name' => '2027']]])]);
    $document = $result->document->toArray();

    expect($codes($result))->toBe([])
        ->and($document['webhooks']['1']['post']['operationId'])->toBe('1')
        ->and($document['components']['responses']['404'])->toBe(['description' => 'Gone'])
        ->and($document['tags'])->toBe([['name' => '2027']]);
});

it('names the file when reading OpenAPI 3.0 loses something', function () use ($build, $ok): void {
    $result = $build(['old.json' => (string) json_encode(['openapi' => '3.0.3', 'paths' => ['/reports' => ['get' => $ok]], 'components' => ['schemas' => ['Any' => ['nullable' => true, 'enum' => ['a']]]]])]);

    expect($result->diagnostics[0]->code)->toBe('upgrade.nullable-without-type')
        ->and($result->diagnostics[0]->message)->toStartWith('old.json: Read `nullable: true` at #/components/schemas/Any')
        ->and($result->diagnostics[0]->source?->file)->toBe('old.json');
});

it('says what it leaves out of a file', function () use ($build, $codes, $json, $ok): void {
    $result = $build(['a.json' => $json([
        'externalDocs' => ['url' => 'https://example.com'],
        'x-owner' => 'me',
        'paths' => ['/reports' => ['x-note' => 1, 'get' => ['x-kept' => 1, 'x-docuccino' => ['id' => 'op:v1:0000000000000000'], ...$ok]]],
        'tags' => [['name' => 'Child', 'parent' => 'Nobody'], ['name' => 'Grown', 'parent' => 'Child']],
    ])]);
    $document = $result->document->toArray();

    expect($codes($result))->toBe(['additions.not-read', 'additions.not-read'])
        ->and(array_map(static fn (Diagnostic $diagnostic): string => $diagnostic->message, $result->diagnostics))->toEqualCanonicalizing([
            'a.json: left out of the document: externalDocs, x-owner, x-note at /reports, x-docuccino.',
            'a.json: left out of the document: the parent "Nobody" of the tag "Child".',
        ])
        ->and($document['paths']['/reports']['get']['x-kept'])->toBe(1)
        ->and($document['paths']['/reports']['get']['x-docuccino']['id'])->not->toBe('op:v1:0000000000000000')
        ->and($document['tags'])->toBe([['name' => 'Child'], ['name' => 'Grown', 'parent' => 'Child']]);
});

it('groups its tags with the others', function () use ($build, $json, $ok): void {
    $result = $build(
        ['a.json' => $json(['paths' => ['/reports' => ['get' => ['tags' => ['Reports'], ...$ok]]], 'tags' => [['name' => 'Reports', 'parent' => 'Billing']]])],
        ['tags' => ['definitions' => [['name' => 'Billing']]]],
    );

    expect($result->document->toArray()['x-tagGroups'])->toBe([['name' => 'Billing', 'tags' => ['Reports']]]);
});

it('is left out of contract coverage, as the exported document says who wrote it', function () use ($build, $json, $ok): void {
    $full = Formats::emit('full', $build(['a.json' => $json(['paths' => ['/reports' => ['get' => $ok]]])])->document, (new EmitOptions)->withProvenance(ProvenanceLevel::Winners))->output;
    $report = CoverageReport::of(ContractIndex::fromJson($full), []);

    expect($report->byHand)->toBe(['GET /reports'])
        ->and(array_column($report->rows, 'label'))->toBe(['GET /invoices/{invoice}']);
});

it('is open to an overlay', function () use ($build, $codes, $json, $ok): void {
    $overlay = OverlayDocument::fromArray(['overlay' => '1.0.0', 'actions' => [['target' => "$.paths['/reports'].get", 'update' => ['summary' => 'Overlaid']]]]);
    $result = $build(['a.json' => $json(['paths' => ['/reports' => ['get' => $ok]]])], overlays: [$overlay]);

    expect($codes($result))->toBe([])
        ->and($result->document->toArray()['paths']['/reports']['get']['summary'])->toBe('Overlaid');
});

it('leaves out an operation whose operationId another has, wherever either is written', function (array $files) use ($build, $json): void {
    $result = $build(array_map($json, $files));
    $reports = array_values(array_filter($result->diagnostics, static fn (Diagnostic $diagnostic): bool => $diagnostic->code === 'additions.already-documented'));

    expect($reports)->toHaveCount(1)
        ->and($reports[0]->message)->toContain('has its operationId "')
        ->and(OpenApiMetaSchema::findings('openapi-3.1', json_decode(Formats::emit('openapi-3.1', $result->document, new EmitOptions)->output)))->toBe([]);
})->with([
    'the code, on a path' => [['a.json' => ['paths' => ['/n' => ['get' => ['operationId' => 'invoices.show', ...$ok]]]]]],
    'the code, in a component' => [['a.json' => ['components' => ['pathItems' => ['Shared' => ['get' => ['operationId' => 'invoices.show', ...$ok]]]]]]],
    'the code, in a callback' => [['a.json' => ['paths' => ['/n' => ['get' => [...$ok, 'callbacks' => ['done' => ['{$request.body#/url}' => ['post' => ['operationId' => 'invoices.show', ...$ok]]]]]]]]]],
    'itself, in a callback' => [['a.json' => ['paths' => ['/n' => ['get' => ['operationId' => 'same', ...$ok, 'callbacks' => ['done' => ['{$request.body#/url}' => ['post' => ['operationId' => 'same', ...$ok]]]]]]]]]],
    'another file' => [['a.json' => ['paths' => ['/n' => ['get' => ['operationId' => 'same', ...$ok]]]], 'b.json' => ['paths' => ['/m' => ['get' => ['operationId' => 'same', ...$ok]]]]]],
    'another file, by the one it is given' => [['a.json' => ['paths' => ['/n' => ['get' => $ok]]], 'b.json' => ['paths' => ['/m' => ['get' => ['operationId' => 'get.n', ...$ok]]]]]],
]);

it('leaves out what links to an operation nobody has', function (array $link, bool $published) use ($build, $codes, $json, $ok): void {
    $linked = ['responses' => ['200' => ['description' => 'OK', 'links' => ['next' => $link]]]];
    $result = $build(['a.json' => $json(['paths' => ['/n' => ['get' => $linked], '/m' => ['get' => ['operationId' => 'm', ...$ok]]]])]);

    expect(isset($result->document->toArray()['paths']['/n']))->toBe($published)
        ->and($codes($result))->toBe($published ? [] : ['additions.unresolved-reference']);
})->with([
    'an operationId of the code' => [['operationId' => 'invoices.show'], true],
    'an operationId of the file' => [['operationId' => 'm'], true],
    'an operationId of nothing' => [['operationId' => 'ghost'], false],
    'a place in the file' => [['operationRef' => '#/paths/~1m/get'], true],
    'a place in the code' => [['operationRef' => '#/paths/~1invoices~1{invoice}/get'], true],
    'a place that is not there' => [['operationRef' => '#/paths/~1ghost/get'], false],
    'another document' => [['operationRef' => 'https://example.com/openapi.json#/paths/~1ghost/get'], true],
    'values that look like a reference' => [['operationId' => 'm', 'parameters' => ['operationId' => 'ghost', '$ref' => '#/ghost']], true],
]);

it('leaves out a reference to a place its component does not have', function (string $place, bool $published) use ($build, $json): void {
    $result = $build(['a.json' => $json(['components' => ['schemas' => [
        'Report' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]],
        'Uses' => ['$ref' => '#/components/schemas/Report/properties/'.$place],
    ]]])]);

    expect(isset($result->document->toArray()['components']['schemas']['Uses']))->toBe($published);
})->with(['there' => ['id', true], 'not there' => ['ghost', false]]);

it('leaves out a reference that is no text', function () use ($build, $codes, $json): void {
    $result = $build(['a.json' => $json(['components' => ['schemas' => ['P' => ['$ref' => 5]]]])]);

    expect($codes($result))->toBe(['additions.unresolved-reference'])
        ->and($result->document->toArray()['components']['schemas'])->not->toHaveKey('P');
});

it('refuses a path the document writes with other parameter names, and says which to write', function (array $files, string $file, string $path) use ($build, $json): void {
    $result = $build(array_map($json, $files));
    $report = $result->diagnostics[0];

    expect($result->diagnostics)->toHaveCount(1)
        ->and($report->code)->toBe('additions.already-documented')
        ->and($report->message)->toContain('POST ', "in {$file} was not published", "writes this path as {$path},")
        ->and($report->help)->toContain("Write the path as {$path},")
        ->and([$report->source?->file, $report->source?->line])->toBe([$file, 1])
        ->and(array_keys($result->document->toArray()['paths']))->toBe(array_values(array_unique(['/invoices/{invoice}', $path])));
})->with([
    'the code' => [['a.json' => ['paths' => ['/invoices/{id}' => ['post' => $ok]]]], 'a.json', '/invoices/{invoice}'],
    'a file before it' => [['a.json' => ['paths' => ['/r/{a}' => ['get' => $ok]]], 'b.json' => ['paths' => ['/r/{b}' => ['post' => $ok]]]], 'b.json', '/r/{a}'],
    'the same file' => [['a.json' => ['paths' => ['/r/{a}/{b}' => ['get' => $ok], '/r/{b}/{a}' => ['post' => $ok]]]], 'a.json', '/r/{a}/{b}'],
]);

it('points no operation at a component of another meaning', function () use ($build, $codes, $json): void {
    $uses = static fn (string $ref): array => ['responses' => ['200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => ['$ref' => $ref]]]]]];
    $result = $build([
        'a.json' => $json([
            'paths' => ['/own' => ['get' => $uses('#/components/schemas/Invoice')], '/deep' => ['get' => $uses('#/components/schemas/Invoice/properties/id')], '/list' => ['get' => $uses('#/components/schemas/Invoices')]],
            'components' => ['schemas' => ['Invoice' => ['type' => 'string'], 'Invoices' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Invoice']]]],
        ]),
        'b.json' => $json(['paths' => ['/theirs' => ['get' => $uses('#/components/schemas/Invoice')]]]),
    ]);

    expect(array_count_values($codes($result)))->toBe(['additions.already-documented' => 1, 'additions.unresolved-reference' => 4])
        ->and(array_keys($result->document->toArray()['paths']))->toBe(['/invoices/{invoice}', '/theirs'])
        ->and($result->diagnostics[1]->message)->toContain('which its file states but which was not published');
});

it('requires no security scheme of another meaning', function () use ($build, $codes, $json, $ok): void {
    $scheme = static fn (string $name): array => ['components' => ['securitySchemes' => ['key' => ['type' => 'apiKey', 'in' => 'header', 'name' => $name]]]];
    $result = $build([
        'a.json' => $json($scheme('X-A')),
        'b.json' => $json(['paths' => ['/n' => ['get' => ['security' => [['key' => []]], ...$ok]]], ...$scheme('X-B')]),
    ]);

    expect($codes($result))->toBe(['additions.already-documented', 'additions.unresolved-reference'])
        ->and($result->document->toArray()['paths'])->not->toHaveKey('/n');
});

it('says which members of a path it does not know', function () use ($build, $json, $ok): void {
    $result = $build(['a.json' => $json(['paths' => ['/n' => ['GET' => $ok, 'gett' => $ok, 'post' => $ok]]])]);

    expect($result->diagnostics)->toHaveCount(1)
        ->and($result->diagnostics[0]->message)->toContain('GET at /n, gett at /n')
        ->and(array_keys($result->document->toArray()['paths']['/n']))->toBe(['post']);
});

it('adds an operation of a method only 3.2 can carry', function () use ($build, $codes, $export, $ok): void {
    $result = $build(['a.json' => (string) json_encode(['paths' => ['/reports' => ['additionalOperations' => ['COPY' => $ok]]]])]);

    expect($codes($result))->toBe([])
        ->and($export($result)['paths']['/reports']['additionalOperations']['COPY']['operationId'])->toBe('copy.reports');
});

describe('the files', function (): void {
    beforeEach(function (): void {
        $this->root = sys_get_temp_dir().'/docuccino-additions-'.bin2hex(random_bytes(6));
        foreach (['app/docs/b.yaml', 'app/docs/a/z.yml', 'app/docs/C.json', 'app/docs/README.md', 'app/docs/.hidden.yaml', 'app/one.txt', 'out/secret.yaml'] as $file) {
            @mkdir(dirname("{$this->root}/{$file}"), 0777, true);
            file_put_contents("{$this->root}/{$file}", $file);
        }
        mkdir($this->root.'/app/none');
    });
    afterEach(function (): void {
        exec('rm -rf '.escapeshellarg($this->root));
    });

    it('are those listed and those in the folders listed, once each, in the order of their paths', function (): void {
        $expected = ['docs/C.json' => 'app/docs/C.json', 'docs/a/z.yml' => 'app/docs/a/z.yml', 'docs/b.yaml' => 'app/docs/b.yaml', 'one.txt' => 'app/one.txt'];

        expect(AdditionFiles::read($this->root.'/app', ['one.txt', 'docs', './docs/b.yaml']))->toBe([$expected, []])
            ->and(AdditionFiles::read($this->root.'/app/', ['docs/b.yaml', 'docs/', 'one.txt']))->toBe([$expected, []]);
    });

    it('are inside the project, whatever a link says', function (): void {
        symlink($this->root.'/out/secret.yaml', $this->root.'/app/docs/link.yaml');
        symlink($this->root.'/out', $this->root.'/app/docs/folder');
        symlink($this->root.'/out', $this->root.'/app/outside');

        [$files, $diagnostics] = AdditionFiles::read($this->root.'/app', ['docs', 'outside', '../out/secret.yaml', $this->root.'/out/secret.yaml', "a\0b"]);

        expect(array_keys($files))->toBe(['docs/C.json', 'docs/a/z.yml', 'docs/b.yaml'])
            ->and(array_map(static fn (Diagnostic $diagnostic): string => $diagnostic->code, $diagnostics))->toBe(array_fill(0, 5, 'additions.escapes-base-path'));
    });

    it('are never the whole project', function (): void {
        symlink($this->root.'/app', $this->root.'/app/all');

        [$files, $diagnostics] = AdditionFiles::read($this->root.'/app', ['', '.', './', 'docs/..', 'all']);

        expect($files)->toBe([])
            ->and(array_map(static fn (Diagnostic $diagnostic): string => $diagnostic->code, $diagnostics))->toBe(array_fill(0, 5, 'additions.escapes-base-path'))
            ->and($diagnostics[1]->message)->toBe('additions: "." is not a path to something inside the application, so it was rejected and nothing in it was published.');
    });

    it('are read once by whatever names they go', function (): void {
        symlink($this->root.'/app/docs/b.yaml', $this->root.'/app/docs/same.yaml');
        $other = is_file($this->root.'/app/DOCS/B.YAML') ? ['DOCS/B.YAML'] : [];

        [$files, $diagnostics] = AdditionFiles::read($this->root.'/app', ['docs', ...$other]);

        expect(array_count_values($files)['app/docs/b.yaml'])->toBe(1)
            ->and($diagnostics)->toBe([]);
    });

    it('are reported where there are none', function (): void {
        [$files, $diagnostics] = AdditionFiles::read($this->root.'/app', ['none', 'gone.yaml', 'docs/*.yaml']);

        expect($files)->toBe([])
            ->and(array_map(static fn (Diagnostic $diagnostic): string => $diagnostic->code, $diagnostics))->toBe(array_fill(0, 3, 'additions.missing'))
            ->and(array_map(static fn (Diagnostic $diagnostic): string => $diagnostic->message, $diagnostics))->toBe([
                'additions: "none" holds no .yaml, .yml or .json file, so it added nothing to the document.',
                'additions: "gone.yaml" could not be read, so it added nothing to the document.',
                'additions: "docs/*.yaml" could not be read, so it added nothing to the document.',
            ]);
    });
});
