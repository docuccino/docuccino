<?php

declare(strict_types=1);

/** A number JSON can say and `json_encode` cannot, put in after encoding. */
const RANDOM_NUMBERS = ['-0', '-0.0', '1.0', '1e1', '1E+2', '0.1', '0.30000000000000004', '1e15', '123456789012345678', '1e17', '1e25', '1.5e-7', '9223372036854775807', '9223372036854775808',
    '-9223372036854775809', '12345678901234.5', '12345678901235.5', '1.7976931348623157e308', '5e-324', '100000000000000000000.0', '0.1e1', '1e400', '3.0', '200', '2.50'];
const RANDOM_SCALARS = [null, true, false, 0, 1, -1, 7, '', '0', '9', '10', '1e1', '+1', ' 1', '1 ', "a\nb", "a\n", "\n", "  a\nb", "a\r\nb", "tab\there", "nul\0", "\x07", "\x1b", "\u{7f}", "\u{80}", "\u{85}", "\u{a0}",
    "\u{2028}", "\u{2029}", "\u{202e}", "\u{feff}", "\u{180e}", "\u{ad}", 'é', "e\u{301}", '😀', '日本', 'a/b', 'a~b', '~1', '%41', '"q"', "it's", '\\', 'null', 'Null', '~', 'yes', 'No', '0x1F', '0o17', '1_000',
    '2020-01-02', '2020-1-2 10:20:30', '12:30', '- a', '#x', 'a #b', 'a: b', '{a}', '[a]', '!!t', '@a', '`a`', '%a', '|', '>', '.5', '5.', '1.5', '-1.5e3', '.inf', '.NaN', 'object', 'string', 'integer', 'number',
    'array', 'boolean', 'path', 'query', 'header', 'cookie', 'querystring', 'form', 'simple', '3.0.3', '3.0', '3.1.0', '3.2.0', 'apiKey', 'http', 'oauth2', 'mutualTLS', 'bearer', 'warning', 'hint', 'goto', 'success',
    '#/components/schemas/A', '#/components/schemas/Error', '#/components/parameters/A', '#/components/responses/A', '#/components/pathItems/A', '#/components/mediaTypes/A', '#/', '#', 'other.json#/a',
    '#/components/schemas/a~1b', '#/components/schemas/a%7E1b', '#/paths/0', '#/servers/0', '#/servers/00'];
const RANDOM_KEYS = ['0', '1', '2', '9', '10', '200', '404', 'default', '-1', '01', '1.5', '', ' ', 'é', 'z', 'Z', '😀', "a\nb", "200\n", 'a/b', 'a~b', 'x-a', 'x-docuccino', 'x-enum', 'x-tagGroups', '$ref', 'type', 'nullable',
    'null', 'yes', 'A', 'B', '/a', '/a/{b}', 'application/json', 'text/html; charset=utf-8', '9223372036854775808', '^x-', '__proto__'];
const RANDOM_SHAPES = ['{"type":["string","null"]}', '{"type":"null"}', '{"anyOf":[{"type":"null"},{"$ref":"#/components/schemas/A"}]}', '{"oneOf":[{"type":"string"},{"type":"null"}],"description":"x"}',
    '{"nullable":true}', '{"nullable":true,"allOf":[{"$ref":"#/components/schemas/A"}]}', '{"type":["string","integer"],"maxLength":3,"minimum":1}', '{"const":1.0}', '{"enum":[1,1.0,"1",null,{},[]]}', '{"const":null,"type":"null"}',
    '{"exclusiveMinimum":true,"minimum":3}', '{"exclusiveMinimum":2}', '{"exclusiveMaximum":2,"maximum":3}', '{"examples":["a","b"]}', '{"contentEncoding":"base64","contentMediaType":"image/png"}',
    '{"$ref":"#/components/schemas/A","description":"d"}', '{"$ref":"#/components/parameters/A","x-docuccino":{"id":"u"}}', '{"$ref":"#/components/responses/A","x-docuccino":{"id":"u","provenance":[{"producer":"p","layer":"l","overrode":[{"field":"$ref","value":"#/components/schemas/A"}]}]}}',
    '{"$ref":"#"}', '{"$ref":""}', '{"$ref":"#é","x-docuccino":{"id":"u"}}', '{"parameters":[{"$ref":"#"},{"$ref":"é","x-docuccino":{"id":"u"}}]}', '{"get":{"parameters":[{"$ref":"#é"}]}}',
    '{"$ref":"#/components/pathItems/A"}', '{"$ref":"#/components/mediaTypes/A"}', '{"in":"querystring","name":"q","content":{"text/plain":{}}}', '{"in":"cookie","name":"c","style":"cookie","schema":true}',
    '{"in":"path","name":"9"}', '{"in":"path","name":"10"}', '{"in":"path","name":"1e1"}', '{"in":"query","name":"a","x-docuccino":{"mock":{"faker":"name"}}}', '{"additionalProperties":false,"properties":{"a":true,"0":false}}',
    '{"patternProperties":{"^x":{"type":"string"}},"propertyNames":{"pattern":"a"}}', '{"if":{"type":"string"},"then":{"minLength":1},"else":false}', '{"discriminator":{"propertyName":"k","mapping":{"a":"#/components/schemas/A"}},"oneOf":[{"$ref":"#/components/schemas/A"}]}',
    '{"x-docuccino":{"uses":{"responses":{"200":{"id":"a"}},"parameters":{"query":{"a":{"id":"b"}}}}}}', '{"type":"mutualTLS"}', '[{"bearerAuth":[]},{},{"a":[]}]', '{"bearerAuth":[]}', '{"dataValue":{"a":1},"summary":"s"}',
    '{"type":"http","scheme":"Basic"}', '{"type":"apiKey","in":"query","name":"k"}', '{"type":"oauth2","flows":{"password":{"tokenUrl":"t","scopes":{"b":"","a":""}}}}', '{"in":"query","name":"f","style":"deepObject","schema":{"properties":{"b":{"type":"integer"},"a":{"enum":["x"]}}}}',
    '{"in":"header","name":"9","required":true}', '{"in":"cookie","name":"c","example":1.5}', '{"multipart/form-data":{"schema":{"properties":{"f":{"format":"binary"},"a":{"type":"string"}},"required":["a"]}}}', '{"application/x-www-form-urlencoded":{"schema":{"$ref":"#/components/schemas/A"}}}', '{"text/plain":{"example":"x"}}',
    '{"type":"integer","minimum":3,"multipleOf":4}', '{"type":"number","exclusiveMinimum":0,"exclusiveMaximum":1}', '{"type":"array","items":{"type":"string"},"contains":{"const":"x"}}', '{"type":"string","format":"date","not":{"const":1}}', '{"name":"A","parent":"B","description":"d"}', '{"url":"https://{a}/b","variables":{"a":{"default":"x"}}}',
    '{"workflows":[{"id":"w","inputs":{"properties":{}},"steps":[{"id":"s","operation":"o"}]}]}', '{"id":"o"}', '{"id":"s","operation":"o","outputs":{"a":"b"}}', '{"name":"n","in":"query","value":{"a":{}}}', '{"contentType":"a/b","payload":{}}',
    '{"itemSchema":{"type":"string"},"prefixEncoding":[{"headers":{"A":{"$ref":"#/x","a":1}}}]}', '{"variables":{"a":{"enum":["x"]},"b":{}},"url":"/","name":"n"}', '{"dependentRequired":{"a":["b","b"]},"dependentSchemas":{"a":{"type":"null"}}}', '{}', '[]', '[[]]', '[{}]'];

/**
 * A random document: a committed one cut down to a few of its parts and then damaged, with values swapped for odd
 * ones, subtrees moved, and keys renamed, dropped and added. The same seed and number make the same document.
 *
 * @param  non-empty-list<string>  $from  documents to start from
 */
function random_document(array $from, int $seed, int $number): string
{
    mt_srand(crc32("$seed/$number"));
    $pick = static fn (array $from): mixed => $from[mt_rand(0, count($from) - 1)];

    /** A few of the members of anything large, so that a run gets through many documents. */
    $cut = static function (mixed $node, int $most) use (&$cut): mixed {
        if ($node instanceof stdClass || is_array($node)) {
            $members = (array) $node;
            while (count($members) > $most) {
                unset($members[array_keys($members)[mt_rand(0, count($members) - 1)]]);
            }
            $members = array_map(static fn (mixed $value): mixed => $cut($value, $most), $members);

            return is_array($node) ? array_values($members) : (object) $members;
        }

        return $node;
    };

    /** Every place in a tree: its parent and its key. */
    $places = static function (mixed $root): array {
        $found = [];
        $pending = [$root];
        while (($node = array_pop($pending)) !== null) {
            foreach (get_object_vars($node) as $key => $value) {
                $found[] = [$node, (string) $key];
                if ($value instanceof stdClass) {
                    $pending[] = $value;
                }
            }
        }

        return $found;
    };
    // Lists are held as objects with a mark while they are changed, so that one way of changing does for both.
    $open = static function (mixed $node) use (&$open): mixed {
        if (is_array($node)) {
            return (object) ['@list' => true, ...array_combine(array_map(static fn (int $i): string => "i$i", array_keys($node)), array_map($open, $node))];
        }

        return $node instanceof stdClass ? (object) array_map($open, get_object_vars($node)) : $node;
    };
    $close = static function (mixed $node) use (&$close): mixed {
        if (! $node instanceof stdClass) {
            return $node;
        }
        $members = get_object_vars($node);
        $list = isset($members['@list']);
        unset($members['@list']);
        $members = array_map($close, $members);

        return $list ? array_values($members) : (object) $members;
    };
    $value = static function () use ($pick, $open): mixed {
        return match (mt_rand(0, 3)) {
            0 => '@raw:'.$pick(RANDOM_NUMBERS).'@',
            1 => $pick(RANDOM_SCALARS),
            default => $open(json_decode($pick(RANDOM_SHAPES))),
        };
    };
    $copy = static fn (mixed $node): mixed => unserialize(serialize($node));

    $root = $open($cut(json_decode($pick($from)), mt_rand(2, 9)));
    for ($change = mt_rand(0, 25); $change > 0; $change--) {
        $all = $places($root);
        if ($all === []) {
            break;
        }
        [$parent, $key] = $pick($all);
        if ($key === '@list') {
            $parent->{'i'.mt_rand(100, 999)} = $value();

            continue;
        }
        switch (mt_rand(0, 7)) {
            case 0:
            case 1:
                $parent->{$key} = $value();
                break;
            case 2:
                [$from, $name] = $pick($all);
                $parent->{$key} = $copy($from->{$name});
                break;
            case 3:
                unset($parent->{$key});
                break;
            case 4:
                [, $name] = $pick($all);
                $parent->{$name === '@list' ? 'type' : $name} = $value();
                break;
            case 5:
                $parent->{$pick(RANDOM_KEYS)} = $value();
                break;
            case 6:
                [$from, $name] = $pick($all);
                $parent->{$pick(RANDOM_KEYS)} = $copy($from->{$name});
                break;
            case 7:
                $moved = $parent->{$key};
                unset($parent->{$key});
                $parent->{$pick(RANDOM_KEYS)} = $moved;
        }
        if (mt_rand(0, 15) === 0) {
            $root->openapi = $pick(['3.0.3', '3.0', '3.1.0', '3.2.0', '3.0.0']);
        }
    }
    $json = (string) json_encode($close($root), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION, 1024);

    return (string) preg_replace('/"@raw:([^"@]+)@"/', '$1', $json);
}
