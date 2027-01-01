<?php

declare(strict_types=1);

const ENDLESS = 'a random document with a media type that holds itself, which PHP would write until its memory is gone';

/**
 * Small documents that ask for an endless output or an enormous one. PHP has no limit for them, so what it would say
 * cannot be asked: here is each, the reason rust/core has to refuse it with, and the jobs it has to refuse. Any other
 * refusal is a difference, unless PHP refuses the document in the same words.
 *
 * @return array<string, array{string, string, list<string>}>
 */
function refused_documents(): array
{
    $endless = 'A shared media type holds itself, and a version that writes out what is shared would never end.';
    $large = 'Writing out everything this document refers to would make it too large.';
    $deep = 'Value nests more than 128 levels deep.';
    $both = ['openapi-3.1', 'openapi-3.1.yaml', 'openapi-3.1.ids', 'openapi-3.0', 'openapi-3.0.yaml', 'openapi-3.0.ids'];
    $only30 = array_slice($both, 3);

    $ref = static fn (string $section, string $name): string => '{"$ref":"#/components/'.$section.'/'.$name.'"}';
    $holds = static fn (string ...$names): string => '{"encoding":{'.implode(',', array_map(static fn (string $name, int $i): string => '"e'.$i.'":{"headers":{"H":{"content":{"a/b":'.$ref('mediaTypes', $name).'}}}}', $names, array_keys($names))).'}}';
    $media = static fn (array $types): string => '{"paths":{"/a":{"get":{"responses":{"200":{"content":{"a/b":'.$ref('mediaTypes', 'M0').'}}}}}},"components":{"mediaTypes":{'.implode(',', array_map(static fn (string $type, int $i): string => '"M'.$i.'":'.$type, $types, array_keys($types))).'}}}';
    $calls = static fn (array $names): string => '{"get":{"callbacks":{"c":{'.implode(',', array_map(static fn (string $name, int $i): string => '"u'.$i.'":'.$ref('pathItems', $name), $names, array_keys($names))).'}}}}';
    $items = static fn (array $items): string => '{"paths":{"/a":'.$ref('pathItems', 'P0').'},"components":{"pathItems":{'.implode(',', array_map(static fn (string $item, int $i): string => '"P'.$i.'":'.$item, $items, array_keys($items))).'}}}';
    $schema = '{"type":"object","properties":{'.implode(',', array_map(static fn (int $i): string => '"p'.$i.'":'.$ref('schemas', "S$i"), range(0, 59))).'}}';

    return [
        'refused/holds-itself' => [$media([$holds('M0')]), $endless, $both],
        'refused/holds-itself-through-others' => [$media([$holds('M1'), $holds('M2', 'M2'), $holds('M3', 'M0'), '{}']), $endless, $both],
        'refused/media-types-doubling' => [$media([...array_map(static fn (int $i): string => $holds("M$i", "M$i"), range(1, 40)), '{}']), $large, $both],
        // As JSON PHP gives the same reason. As YAML it writes what no parser reads.
        'refused/media-types-in-a-row' => [$media([...array_map(static fn (int $i): string => $holds("M$i"), range(1, 2000)), '{}']), $deep, ['openapi-3.1.yaml', 'openapi-3.0.yaml']],
        'refused/path-items-doubling' => [$items([...array_map(static fn (int $i): string => $calls(["P$i", "P$i"]), range(1, 40)), '{}']), $large, $only30],
        // One inside itself is left out, and there are still more ways through them than can be written.
        'refused/path-items-all-in-all' => [$items(array_fill(0, 20, $calls(array_map(static fn (int $i): string => "P$i", range(0, 19))))), $large, $only30],
        'refused/schemas-all-in-all' => ['{"paths":{"/a":{"post":{"requestBody":{"content":{"application/json":{"schema":'.$schema.'}}}}}},"components":{"schemas":{'.implode(',', array_map(static fn (int $i): string => '"S'.$i.'":'.$schema, range(0, 59))).'}}}', $large, ['postman', 'postman.samples']],
    ];
}

/** Whether a shared media type names itself anywhere inside, straight or through others. Asked of random documents. */
function a_media_type_holds_itself(string $json): bool
{
    $types = json_decode($json)->components->mediaTypes ?? null;
    $inside = [];
    foreach ($types instanceof stdClass ? get_object_vars($types) : (is_array($types) ? $types : []) as $name => $type) {
        preg_match_all('~"\$ref":"#/components/mediaTypes/([^"]*)"~', (string) json_encode($type, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR, 1024), $named);
        $inside[$name] = $named[1];
    }
    foreach (array_keys($inside) as $start) {
        $seen = [];
        $pending = $inside[$start];
        while (($name = array_pop($pending)) !== null) {
            if ($name === (string) $start) {
                return true;
            }
            if (! isset($seen[$name])) {
                $seen[$name] = true;
                array_push($pending, ...($inside[$name] ?? []));
            }
        }
    }

    return false;
}
