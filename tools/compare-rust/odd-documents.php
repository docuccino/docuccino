<?php

declare(strict_types=1);

use Docuccino\Core\Draft\SchemaKeywords;

/*
 * Documents made to be hard to write the same way twice, as JSON text by name. They are text and not arrays,
 * since some of what they hold (a repeated key, `-0`, half a surrogate pair) has no PHP value to encode.
 */

$in = static fn (string $schema, string $more = ''): string => '{"openapi":"3.2.0","info":{"title":"T","version":"1"},"paths":{"/a":{"get":{"responses":{"200":{"description":"ok","content":{"application/json":{"schema":'.$schema.'}}}}}}}'.$more.'}';
$data = static fn (string $value): string => $in('{"type":"object","default":'.$value.',"example":'.$value.',"const":'.$value.',"enum":['.$value.'],"x-raw":'.$value.'}');
$nest = static fn (int $depth, string $open, string $close, string $core): string => str_repeat($open, $depth).$core.str_repeat($close, $depth);
$parameters = static fn (array $names): string => '{"openapi":"3.2.0","info":{"title":"T","version":"1"},"paths":{"/a":{"get":{"parameters":'.json_encode(array_map(static fn (string $name): array => ['name' => $name, 'in' => 'query', 'schema' => ['type' => 'string']], $names)).',"responses":{"200":{"description":"ok"}}}}}}';

$numbers = ['1.0', '1', '-0', '-0.0', '0.0', '0.1', '1e2', '100.0', '1E400', '-1e400', '1e-7', '0.0001', '0.00001', '0.00012345', '5e-324', '1.7976931348623157e308', '2.2250738585072014e-308',
    '123456789012345678901234567890', '9223372036854775807', '9223372036854775808', '-9223372036854775808', '-9223372036854775809', '9007199254740993', '9007199254740993.0', '1e15', '1e16', '1e17', '1e18',
    '100000000000000.5', '99999999999999.99', '999999999999999.9', '0.30000000000000004', '3.141592653589793', '123456.789e3', '1.5e300', '4.35', '1e22', '1e23', '12345678901234567.0', '0.1e-3'];

$cases = [];
foreach ($numbers as $number) {
    $cases['number-'.$number] = $data($number);
}

$finite = implode(',', array_filter($numbers, static fn (string $n): bool => ! str_contains(strtolower($n), 'e400')));

$strings = [
    'line-separators' => '"a\u2028b\u2029c"', 'controls' => '"\u0000\u0001\b\f\n\r\t\u001f\u007f\u0080\u0085\u009f"', 'slashes' => '"a/b\\\\c\"d\/e"', 'astral' => '"\ud83d\ude00 é ü 漢字 \u00a0\ufeff"',
    'half-pair-high' => '"\ud800"', 'half-pair-low' => '"\udc00"', 'half-pair-then-text' => '"\ud800x"', 'raw-tab' => "\"\t\"", 'invalid-utf8' => "\"\xff\"", 'cut-utf8' => "\"\xe2\x80\"", 'overlong' => "\"\xc0\xaf\"", 'surrogate-bytes' => "\"\xed\xa0\x80\"",
    'bidi' => '"\u200e\u202a\u2066\u061c"', 'escape-in-key' => '{"a/b~c\u2028\"":1}', 'nul-in-key' => '{"a\u0000b":1}', 'nul-first-in-key' => '{"\u0000b":1}', 'empty-key' => '{"":1,"_empty_":2}',
];
foreach ($strings as $name => $string) {
    $cases['string-'.$name] = $data($string);
}

foreach (['', ' ', 'null', 'Null', '~', 'true', 'yes', 'No', 'ON', 'y', '.inf', '.NaN', '...', '---', '1', ' 1', '1 ', "1\n", '01', '+1', '-1', '1.', '.5', '1e3', '1e', '0x1F', '0o17', '0b1', '1_000', '1:30', '2020-01-02', '2020-1-2 3:04:05', '2020-01-02T03:04:05.5Z', '2020-13-45',
    '- a', '-a', '-', '?a', '? a', 'a: b', 'a:b', ':', 'a #b', 'a#b', '#', '&a', '*a', '!a', '!!binary x', '|', '>', '%a', '@a', '`a', '{a}', '[a]', 'a,b', "it's", "it's \"both\"", '"q"', "a'b", '=', '<<', "a\nb", "a\nb\n", "a\n\n", "\n", "\n\n", " a\nb", "a\n b\n\n", "\ta\nb", "a\tb", "a\r\nb", "a\u{85}b", "a\u{a0}b", "a\u{2028}b", "a\u{3000}b", "a\u{180e}b", "\u{feff}a", "a\u{feff}", "a\nb\u{7f}", 'é', '\\', '\\n', "a\\\nb", "\u{1f600}", "\x1b", str_repeat('long ', 60)] as $i => $text) {
    $cases['yaml-text-'.$i] = $data((string) json_encode($text));
    $cases['yaml-key-'.$i] = $in('{"type":"object","properties":'.json_encode((object) [$text => ['type' => 'string']]).'}');
}

$keys = '"9":1,"10":2,"1e1":3,"200":4,"a":5,"B":6,"é":7,"z":8,"Z":9,"_":10,"-1":11,"01":12,"":13,"~":14,"/":15,"ä":16,"\ud83d\ude00":17,"\uff5e":18';

return $cases + [
    'numbers-together' => $data('['.$finite.']'),
    'numbers-enum' => $in('{"enum":['.$finite.',1,1.0,"1",true,null,[],{},[1],{"0":1},{"a":1.0},{"a":1}]}'),
    'number-bounds' => $in('{"type":"number","minimum":1.0,"maximum":1e30,"exclusiveMinimum":0.0,"multipleOf":0.01}'),
    'not-finite-enum' => $in('{"enum":[1e999,2,1e999,-1e999]}'),
    'keys' => $data('{'.$keys.'}'),
    'keys-properties' => $in('{"type":"object","properties":{'.preg_replace('/:(\d+)/', ':{"minimum":$1}', $keys).'},"required":["9","10","9"]}'),
    'keys-schema-members' => $in('{"type":"object",'.$keys.'}'),
    'keys-extension' => $data('{"x-b":{"b":1,"a":2},"x-a":{"z":{"b":1,"a":2}},"a":{"x-c":{"b":1,"a":1},"b":1,"a":2}}'),
    'keys-repeated' => $data('{"a":1,"b":2,"a":3}'),
    'list-like-keys' => $in('{"type":"object","properties":{"0":{"type":"string"},"1":{"type":"integer"}}}'),
    'list-like-keys-swapped' => $in('{"type":"object","properties":{"1":{"type":"string"},"0":{"type":"integer"}}}'),
    'list-like-twelve' => $in('{"type":"object","properties":{'.implode(',', array_map(static fn (int $i): string => '"'.$i.'":{"minimum":'.$i.'}', range(0, 11))).'}}'),
    'list-like-statuses' => '{"openapi":"3.1.0","paths":{"0":{"get":{"responses":{"0":{"description":"a"},"1":{"description":"b"}}}}},"components":{"schemas":{"0":{"type":"string"},"1":true}}}',
    'list-for-object' => '{"openapi":"3.2.0","info":[1,2,3,4,5,6,7,8,9,10,11,12],"paths":[{"get":{"responses":[{"description":"a"}]}}],"components":[1],"servers":{"a":{"url":"/"}},"tags":{"b":{"name":"x"}}}',
    'empties' => '{"openapi":"3.2.0","info":{},"servers":[],"security":[{}],"tags":[],"paths":{},"webhooks":[],"components":{"schemas":{"A":{},"B":[],"C":null,"D":{"properties":{},"required":[],"items":{},"allOf":[]},"E":{"properties":[],"items":[],"allOf":{}},"F":true,"G":7},"responses":{},"parameters":[]},"x-docuccino":{}}',
    'empties-data' => $data('[{},[],[{}],[[]],{"a":{}},{"a":[]},null,"",0,false]'),
    'nothing' => '{}',
    'nothing-list' => '[]',
    'nothing-null' => 'null',
    'no-text' => '',
    'cut-short-mismatch' => '{"a":1]',
    'cut-short-mismatch-list' => '{"a":[}',
    'read-nul-after' => "{}\0",
    'read-bytes-outside-text' => "{\"a\":\xff}",
    'read-half-pair-then-broken' => '{"a":"\ud800\u12"}',
    'read-text-out-of-place' => "{\"a\" \"\xff\"}",
    'cut-short' => '{"openapi":"3.2.0"',
    'two-values' => '{} {}',
    'trailing-comma' => '{"a":1,}',
    'byte-order-mark' => "\u{feff}{}",
    'root-numbers' => '{"0":1,"1":2}',
    'root-unknown' => '{"openapi":"3.2.0","zeta":1,"alpha":{"b":1,"a":2},"x-z":{"b":1,"a":2},"9":1,"10":2,"$schema":"s","uir":"1.0"}',
    'depth-120' => $in($nest(100, '{"items":', '}', '{"type":"string"}')),
    'depth-127' => $data($nest(117, '[', ']', '1')),
    'depth-128' => $data($nest(118, '[', ']', '1')),
    'depth-129' => $data($nest(119, '[', ']', '1')),
    'depth-empty' => $data($nest(118, '[', ']', '{}')),
    'depth-500' => $data($nest(480, '[', ']', '1')),
    'depth-512' => $nest(512, '{"a":', '}', '1'),
    'depth-513' => $nest(513, '{"a":', '}', '1'),
    'depth-properties' => $in($nest(40, '{"properties":{"a":', '}}', '{"type":"string"}')),
    'parameters-numeric' => $parameters(['9', '10', '1a', '1e1', '10.0', '010', ' 10', '10 ', 'a', 'B', '1', '01']),
    'parameters-loop' => $parameters(['10', '1a', '9', '9', '1a', '10', '1b', '100', '2', '1e0', '1c']),
    'parameters-many' => $parameters(array_map(static fn (int $i): string => ['', 'a', 'e1', '.0', ' '][$i % 5] === '' ? (string) ($i * 7 % 41) : ($i * 7 % 41).['', 'a', 'e1', '.0', ' '][$i % 5], range(0, 39))),
    'parameters-thousands' => $parameters(array_map(static fn (int $i): string => ($i * 7919 % 1500).['', 'a', 'e1'][$i % 3], range(0, 1299))),
    'parameters-huge' => $parameters(['9223372036854775808', '9223372036854775809', '9223372036854775807', '99999999999999999999', '1e19', '1e400', '2e400', '-9223372036854775809']),
    'ref-siblings' => $in('{"$ref":"#/components/schemas/A","description":"d","nullable":true}', ',"components":{"schemas":{"A":{"type":"string"}}}'),
    'invalid-many' => '{"openapi":"3.2.0","info":{"title":1},"paths":{"a":{},"/b":{"get":{"responses":{"20":{},"ok":{"description":1}},"parameters":['.implode(',', array_fill(0, 60, '{"name":1,"in":"nowhere"}')).']}}}}',
    'invalid-key-newline' => '{"openapi":"3.2.0","info":{"title":"T","version":"1"},"paths":{"/a":{"get":{"operationId":"x","responses":{"200\n":{"description":"d"},"default":{"description":"d"}}},"post":{"operationId":"x"}}}}',
    'operation-ids' => '{"openapi":"3.2.0","info":{"title":"T","version":"1"},"paths":{"/a":{"get":{"operationId":"1"},"post":{"operationId":"1"},"put":{"operationId":"b\u202e"},"patch":{"operationId":"b\u202e"}}}}',
    'spread-renumbers' => $in('{"5":1,"7":2,"anyOf":[{"type":"null"},{"$ref":"#/components/schemas/A"}]}', ',"components":{"schemas":{"A":{"3":4,"type":["string","null"],"anyOf":[{"type":"null"},{"type":"string","9":1}]}}}'),
    'null-types' => $in('{"type":["string","integer","null"],"minLength":1,"minimum":2,"5":1,"anyOf":null}'),
    'type-list-numeric-key' => $in('{"type":["string","integer"],"5":1}'),
    'openapi30' => '{"openapi":"3.0.3","info":{"title":"T","version":"1"},"paths":{"/a":{"get":{"responses":{"200":{"description":"ok","content":{"application/json":{"schema":{"nullable":true,"allOf":[{"$ref":"#/components/schemas/A"}],"4":1}}}}}}}},"components":{"schemas":{"A":{"type":"string","nullable":true,"exclusiveMinimum":true,"minimum":1.0},"B":{"$ref":"#/components/schemas/A","description":"d","5":1}}}}',
    'openapi30-newline' => '{"openapi":"3.0\\n","components":{"schemas":{"A":{"nullable":true,"enum":[1]}}}}',
    'workflow-casts' => '{"openapi":"3.2.0","x-docuccino":{"workflows":[{"id":1.5,"steps":[{"id":1e25,"operation":true,"body":{"contentType":false},"parameters":[{"name":12,"in":0.1,"value":null}],"outcomes":[{"on":"success","action":"goto","retryAfter":1.0},{"on":"never"}],"successCriteria":[{"condition":7,"type":{"type":"jsonpath","version":"v"}}]}]}],"content":{"nav":[{"type":3}],"pages":[{"id":1,"slug":100000000000000000000.0}]}}}',
    'too-deep-30' => '{"openapi":"3.0.3","components":{"schemas":{'.implode(',', array_map(static fn (int $i): string => '"L'.$i.'":'.$nest($i, '{"not":', '}', '{"nullable":true,"enum":["a"]}').',"P'.$i.'":'.$nest(intdiv($i, 2), '{"properties":{"a/b":', '}}', '{"nullable":true,"description":"d","allOf":[{"items":{"not":{}}}]}'), range(112, 122))).'}}}',
    'float-ties' => $data('[12345678901234.5,12345678901235.5,1234567890123.45,0.123456789012345,99999999999999.5,1.00000000000005,2.5e-5,1.5e14,1.0e14,123456789012345.0]'),
    'parameter-refs' => '{"paths":{"/a":{"parameters":[{"$ref":"#"}],"get":{"parameters":['.implode(',', array_map(static fn (string $ref): string => '{"$ref":"'.$ref.'","in":"query","name":"n","x-docuccino":{"id":"'.$ref.'"}}', ['', '#', '#é', 'é', '/', '#/', '#//', 'other.json', 'other.json#/a', '#/components/parameters', '#/components/parameters/A', '#/components/parameters/B'])).']}}},"webhooks":{"w":{"post":{"parameters":[{"$ref":"#"}]}}},"components":{"parameters":{"A":{"$ref":"#"},"B":{"$ref":""}}}}',
    // Finite, and much larger written out than shared: two media types and a path item, each in sixty places.
    'shared-by-many' => '{"openapi":"3.2.0","info":{"title":"T","version":"1"},"paths":{'.implode(',', array_map(static fn (int $i): string => '"/m'.$i.'":{"get":{"responses":{"200":{"description":"d","content":{"a/b":{"$ref":"#/components/mediaTypes/A"},"a/c":{"$ref":"#/components/mediaTypes/B"}}}}}},"/p'.$i.'":{"$ref":"#/components/pathItems/P"}', range(0, 59))).'},"components":{"pathItems":{"P":{"$ref":"#/components/pathItems/Q","get":{"callbacks":{"c":{"u":{"$ref":"#/components/pathItems/P"},"v":{"$ref":"#/components/pathItems/Q"},"w":{"$ref":"#/components/pathItems/R"}}}}},"Q":{"description":"q","put":{"callbacks":{"c":{"u":{"$ref":"#/components/pathItems/R"}}}}},"R":{"post":{"responses":{"200":{"description":"d","content":{"a/b":{"$ref":"#/components/mediaTypes/B"}}}}}}},"mediaTypes":{"A":{"encoding":{"x":{"headers":{"H":{"content":{"a/b":{"$ref":"#/components/mediaTypes/B"}}}}}}},"B":{"schema":{"type":"object","properties":{'.implode(',', array_map(static fn (int $i): string => '"p'.$i.'":{"type":["string","null"]}', range(0, 49))).'}}}}}}',
    // Every keyword the PHP core knows, with each kind of value and beside several types.
    'keywords' => '{"openapi":"3.1.0","info":{"title":"T","version":"1"},"paths":{},"components":{"schemas":{'.implode(',', array_map(
        static fn (string $keyword): string => implode(',', array_map(
            static fn (string $value, int $i): string => '"'.trim($keyword, '$').$i.'":{"type":["string","integer","null"],"'.$keyword.'":'.$value.'}',
            $values = ['{}', '[]', '{"a":{"nullable":true,"x-docuccino":{"id":"i"},"const":1}}', '[{"type":"null","x-docuccino":{"id":"i"}},{"items":[]}]', 'true', '1', '"a"'],
            array_keys($values),
        )),
        array_keys(SchemaKeywords::classification()),
    )).'}}}',
    // Every character up to U+0100 and the odd ones after it, alone, first and in the middle of text.
    'characters' => $data((string) json_encode(array_merge(...array_map(
        static fn (int $code): array => [mb_chr($code), mb_chr($code).'a', 'a'.mb_chr($code).'b', 'a'.mb_chr($code)."\nb"],
        [...range(0, 0x100), 0x1680, 0x180E, 0x2000, 0x200A, 0x200B, 0x2028, 0x2029, 0x202F, 0x205F, 0x2060, 0x3000, 0xFEFF, 0xFFFD, 0xFFFF, 0x1F600, 0x10FFFF],
    )), JSON_THROW_ON_ERROR)),
];
