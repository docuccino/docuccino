<?php

declare(strict_types=1);

use Docuccino\Core\Draft\SchemaKeywords;
use Docuccino\Core\Support\FormatSamples;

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
    'number-members-merged' => $in('{"5":1,"7":2,"anyOf":[{"type":"null"},{"$ref":"#/components/schemas/A"}]}', ',"components":{"schemas":{"A":{"3":4,"type":["string","null"],"anyOf":[{"type":"null"},{"type":"string","9":1}]}}}'),
    'null-types' => $in('{"type":["string","integer","null"],"minLength":1,"minimum":2,"5":1,"anyOf":null}'),
    'type-list-numeric-key' => $in('{"type":["string","integer"],"5":1}'),
    'openapi30' => '{"openapi":"3.0.3","info":{"title":"T","version":"1"},"paths":{"/a":{"get":{"responses":{"200":{"description":"ok","content":{"application/json":{"schema":{"nullable":true,"allOf":[{"$ref":"#/components/schemas/A"}],"4":1}}}}}}}},"components":{"schemas":{"A":{"type":"string","nullable":true,"exclusiveMinimum":true,"minimum":1.0},"B":{"$ref":"#/components/schemas/A","description":"d","5":1}}}}',
    'openapi30-newline' => '{"openapi":"3.0\\n","components":{"schemas":{"A":{"nullable":true,"enum":[1]}}}}',
    'workflow-casts' => '{"openapi":"3.2.0","x-docuccino":{"workflows":[{"id":1.5,"steps":[{"id":1e25,"operation":true,"body":{"contentType":false},"parameters":[{"name":12,"in":0.1,"value":null}],"outcomes":[{"on":"success","action":"goto","retryAfter":1.0},{"on":"never"}],"successCriteria":[{"condition":7,"type":{"type":"jsonpath","version":"v"}}]}]}],"content":{"nav":[{"type":3}],"pages":[{"id":1,"slug":100000000000000000000.0}]}}}',
    'too-deep-30' => '{"openapi":"3.0.3","components":{"schemas":{'.implode(',', array_map(static fn (int $i): string => '"L'.$i.'":'.$nest($i, '{"not":', '}', '{"nullable":true,"enum":["a"]}').',"P'.$i.'":'.$nest(intdiv($i, 2), '{"properties":{"a/b":', '}}', '{"nullable":true,"description":"d","allOf":[{"items":{"not":{}}}]}'), range(112, 122))).'}}}',
    'float-ties' => $data('[12345678901234.5,12345678901235.5,1234567890123.45,0.123456789012345,99999999999999.5,1.00000000000005,2.5e-5,1.5e14,1.0e14,123456789012345.0]'),
    'postman-auth' => '{"security":[{"b":[],"a":["x"],"10":[],"9":[]}],"components":{"securitySchemes":{"a":{"type":"oauth2","flows":{"implicit":{"scopes":{"z":"","10":"","9":""},"authorizationUrl":"u"},"password":{"scopes":[]}}},"b":{"type":"http","scheme":"Digest"},"c":{"type":"apiKey","in":"cookie"},"d":{"type":"mutualTLS"},"e":{"type":"apiKey","in":"body"},"f":{"type":"oauth2","flows":{}},"k1":{"type":"apiKey"},"k01":{"type":"apiKey","name":"n","in":"query"}}},"paths":{"/a":{"get":{"security":[]},"put":{"security":[{}]},"post":{"security":[{"a":["s",1,"r"]}]},"patch":{"security":[{"c":[],"d":[],"nowhere":[]}]},"delete":{"security":[{"e":[]}]},"head":{"security":[{"f":[]}]},"trace":{"security":[{"k1":[],"k01":[]}]},"options":{"security":{"x":{"b":[]}}},"query":{"security":[{"b":[],"a":["x"]}]}}}}',
    'postman-urls' => '{"servers":[{"url":"https://{host}{{b}{c}}/{}/x","variables":{"host":{"enum":["a","b"],"description":" d "},"baseUrl":{"default":"x"},"b":{"default":"0"},"c":{"enum":[1]},"d":7}},{"url":" /two ","description":"0"},{"url":""},"x"],"paths":{"/a/{b}/{c}.json/{d}-{e}/{b}/{f\n}/{g}\n/{}//":{"parameters":[{"name":"g","in":"path","example":[1,[true,null],{"a":1.5}]},{"name":"zz","in":"path"},{"name":"b","in":"path","schema":{"type":"integer","minimum":3}},{"name":"b","in":"path","schema":{"type":"integer","minimum":4}}],"get":{"parameters":[{"name":"b","in":"path","description":"own. ..","schema":{"enum":[true,false,null,1.0,1e30,"x",[]]}},{"name":"q","in":"query","required":true,"schema":{"type":"number","exclusiveMinimum":0,"maximum":0.5}},{"name":"f","in":"query","style":"deepObject","schema":{"properties":{"10":{"type":"string","description":"d"},"9":false,"a":{"enum":["x"]}}}},{"name":"e","in":"query","style":"deepObject"},{"name":"never","in":"query","schema":false}]}}}}',
    'postman-headers' => '{"paths":{"/a":{"get":{"parameters":[{"name":"X-9","in":"header"},{"name":"10","in":"header"},{"name":"9","in":"header","required":true},{"name":"1e1","in":"header"},{"name":"ACCEPT","in":"header"},{"name":"cookie","in":"header","description":"mine"},{"name":"x-9","in":"header","required":true,"description":"two"},{"name":"c","in":"cookie"},{"name":"b","in":"cookie","required":true,"schema":{"const":1e999}}],"responses":{"200":{"headers":{"content-Type":{},"B":{"schema":{"type":"boolean"}},"a":{"description":"d","schema":{"enum":[1.5]}},"n":{"schema":false},"o":{"schema":{"type":"object"}}},"content":{"b/c+json":{},"a/b+json":{},"a/a":{}}},"2XX":{"content":{"x/y":{}}}}}}}}',
    'postman-bodies' => '{"paths":{"/a":{'.implode(',', array_map(static fn (int $i, string $body): string => '"'.['get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace', 'query'][$i].'":{"requestBody":{"content":'.$body.'}}', range(0, 8), [
        '{"multipart/form-data":{"schema":{"required":["b",1],"properties":{"b":{"type":"string","format":"binary"},"a":{"contentMediaType":"x","description":" d "},"10":{"type":"array","items":{"type":"integer"}},"9":false},"allOf":[{"$ref":"#/components/schemas/A"},{"$ref":"#/components/schemas/A"},{"$ref":"#/nowhere"},{"properties":{"b":{},"z":{"type":"object"}},"required":["z"]},true]},"example":{"a":false,"10":"ten"}}}',
        '{"application/x-www-form-urlencoded":{"schema":{"type":"string"}}}',
        '{"application/x-www-form-urlencoded":{"schema":{"$ref":"#/components/schemas/Missing"}}}',
        '{"application/octet-stream":{}}',
        '{"text/csv; charset=utf-8":{"schema":{"type":"string","format":"date"}}}',
        '{"image/png":{},"image/jpeg":{}}',
        '{"Application/JSON ; a=b":{"examples":{"10":{"value":null},"9":{"value":{}}}}}',
        '{"application/b+json":{"schema":{"$ref":"#/components/schemas/Loop"}},"application/a+json":{"schema":{"$ref":"#/components/schemas/Loop"}}}',
        '{"application/json":{"schema":{"type":"object","properties":{"0":{"type":"string"},"1":{"type":"null"}}}}}',
    ])).'}},"components":{"schemas":{"A":{"type":"object","properties":{"c":{"type":"boolean"}},"required":["c"]},"Loop":{"type":"object","properties":{"next":{"$ref":"#/components/schemas/Loop"},"all":{"type":"array","items":{"$ref":"#/components/schemas/Loop"}}}}}}}',
    'postman-values' => '{"paths":{"/a":{"post":{"requestBody":{"content":{"application/json":{"schema":{"type":"object","properties":{'.implode(',', array_map(static fn (int $i, string $schema): string => '"p'.$i.'":'.$schema, range(0, 31), [
        '{"type":"integer","exclusiveMinimum":2.5,"maximum":9}', '{"type":"number","multipleOf":0.1,"minimum":0.25}', '{"type":"integer","minimum":9223372036854775807,"multipleOf":2}', '{"type":"number","maximum":-1e300,"multipleOf":7}', '{"type":"integer","minimum":5,"maximum":4}',
        '{"type":"string","not":{"const":"string"}}', '{"type":"string","not":{"type":["integer","null"]}}', '{"not":{"enum":[1.0,null]}}', '{"type":"integer","not":{"enum":[1.5,0.0]}}', '{"not":{"enum":[[1]],"title":"t"}}', '{"not":{"pattern":"x"}}',
        '{"type":"array","contains":{"type":"integer"}}', '{"type":"array","items":{"type":"string"},"contains":{"const":"x"}}', '{"type":"array","contains":{"const":1},"maxContains":0}', '{"type":"array","contains":false,"minContains":0}', '{"type":"array","contains":false,"minContains":0,"maxContains":3}', '{"type":"array","contains":{"type":"object"},"minContains":2}',
        '{"allOf":[{"const":{"5":1,"a":2}},{"const":[3,4]},{"const":{"a":3}}]}', '{"allOf":[{"const":1},{"const":{"a":1}},{"const":2}]}', '{"allOf":[false]}', '{"allOf":[]}', '{"oneOf":[false,{"type":"null"}]}', '{"oneOf":[false],"anyOf":[true]}', '{"oneOf":["x"],"anyOf":[false,true]}', '{"oneOf":[{}],"type":"boolean"}',
        '{"type":["null"]}', '{"type":[1,"null","boolean"]}', '{"type":"object","required":["never"],"properties":{"never":false}}', '{"example":null,"const":{}}', '{"examples":{"b":1,"a":{"value":[2]}}}', '{"examples":[{"value":3}]}', '{"$ref":"#/components/schemas/a~1b/properties/0"}',
    ])).'}}}}}}}},"components":{"schemas":{"a/b":{"properties":{"0":{"type":"string","format":"uuid"}}}}}}',
    'postman-folders' => '{"tags":[{"name":"c","parent":"b","summary":"0","description":" "},{"name":"b","parent":"a"},{"name":"x","parent":"y"},{"name":"y","parent":"x"},{"name":"z","parent":"x"},{"name":"self","parent":"self"},{"name":"c","parent":"x"},{"name":""},{"name":"lost","parent":"nowhere"},{"name":"late","parent":"undeclared"}],"paths":{"/0":{"get":{"tags":["0"]}},"/a":{"get":{"tags":["a","c"]},"put":{"tags":["z"]},"post":{"tags":["y","self"]},"patch":{"tags":["lost"]},"head":{"tags":[""]},"delete":{"tags":["undeclared"]},"trace":{"tags":["late"]}}}}',
    'postman-folders-deep' => '{"tags":['.implode(',', array_map(static fn (int $i): string => '{"name":"t'.$i.'","parent":"t'.($i + 1).'"}', range(0, 199))).'],"paths":{"/a":{"get":{"tags":["t0"]}}}}',
    'postman-folders-empty' => '{"tags":['.implode(',', array_map(static fn (int $i): string => '{"name":"t'.$i.'","parent":"t'.($i + 1).'"}', range(0, 199))).'],"paths":{"/a":{"get":{"tags":["t199"]}}}}',
    'postman-prose' => '{"info":{"title":"","summary":"s","description":"0","contact":{"email":"e"},"license":{"name":"L","url":"u"},"termsOfService":"t"},"webhooks":{"b":{},"10":{},"9":{}},"paths":{"/b":{"get":{"callbacks":{"a":{}},"deprecated":true,"description":"x **Deprecated:** y","externalDocs":{"url":"u","description":"0"}}},"/a":{"$ref":"#/paths/~1b"},"/c":{"$ref":"#/paths/~1nowhere","get":{"callbacks":{"a":{}}}},"/d":{"get":{"deprecated":true,"operationId":"o","responses":{'.implode(',', array_map(static fn (string $code): string => '"'.$code.'":{"description":" d "}', ['default', '99', '200', '299', '404', '700', '007', '5XX', '99999999999999999999'])).'}}}}}',
    'postman-tag-number' => '{"tags":[{"name":"1"}],"paths":{}}',
    'postman-scheme-number' => '{"servers":[{"url":"/"}],"components":{"securitySchemes":{"1":{"type":"http","scheme":"bearer"}}}}',
    'postman-not-number' => $in('{"type":"string","not":{"5":1}}'),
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
    // Every status, a few to an operation since a collection keeps six, and every format there is a sample for.
    'postman-statuses' => '{"paths":{'.implode(',', array_map(
        static fn (array $codes): string => '"/'.$codes[0].'":{"get":{"responses":{'.implode(',', array_map(static fn (int $code): string => '"'.$code.'":{"description":"d"}', $codes)).'}}}',
        array_chunk(range(95, 605), 6),
    )).'}}',
    'postman-formats' => $in('{"type":"object","properties":{'.implode(',', array_map(static fn (string $format): string => '"'.$format.'":{"type":"string","format":"'.$format.'"}', [...FormatSamples::formats(), 'color', 'int32'])).'}}'),
    'workflows' => '{"info":{"title":null,"version":2},"paths":{"/a":{"get":{"operationId":"list","x-docuccino":{"id":"op1"},"responses":{"200":{},"404":{}}},"put":{"operationId":"","x-docuccino":{"id":"op2"}},"post":{"operationId":"make","x-docuccino":{"id":"op3"},"responses":{"200":{},"201":{}}},"patch":{"operationId":"first","x-docuccino":{"id":"twice"}}},"/b":{"$ref":"#/components/pathItems/B"}},"webhooks":{"w":{"post":{"operationId":"hook","x-docuccino":{"id":"twice"},"responses":{"204\n":{}}}}},"components":{"pathItems":{"B":{"get":{"operationId":"shared","x-docuccino":{"id":"op4"}}}}},"x-docuccino":{"workflows":[
        {"id":"one","summary":"s","inputs":{"type":"object","properties":{},"required":[],"patternProperties":{"0":{"items":{}}},"allOf":[{},{"not":{}}],"default":{},"x-a":[],"items":[],"mapping":[],"discriminator":{"mapping":{"0":"a"}},"dependentRequired":{"0":[]},"dependencies":{"a":[]},"examples":[{}],"enum":[{},[]],"unknown":{}},"steps":[
            {"id":"a","operation":"op1","description":"","parameters":[{"name":"p","in":"query","value":{"context":"c","selector":"s","type":"t"}},{"name":"q","in":"query","value":{"a":1}},{"name":"r","value":{}},{"name":"s","value":[{}]},{"name":"t"}],"body":{"contentType":"application/json","payload":{}},"outputs":{"a.b":"$response.body","a b":"x","0":"y"}},
            {"id":"b","operation":"op2"},{"id":"c","operation":"nowhere"},{"id":"d e","operation":"op3"},{"id":"f\n","operation":"op3","outputs":{"0":"a","1":"b"}},{"id":"g","operation":"twice"},{"id":"h","operation":"op4"}],"outputs":{"o":"$steps.a.outputs.0","\u202e":"x"}},
        {"id":"two words","steps":[{"id":"a","operation":"op1"}]},{"id":"empty","steps":[{"id":"a","operation":"nowhere"}]},{"id":"listed","inputs":{"0":{},"1":1},"steps":[{"id":"a","operation":"op1"}]}]}}',
    'workflows-lost' => '{"x-docuccino":{"workflows":[{"id":"a","steps":[{"id":"a","operation":"nowhere"}]}]}}',
    'workflows-deep' => '{"paths":{"/a":{"get":{"operationId":"o","x-docuccino":{"id":"o"}}}},"x-docuccino":{"workflows":[{"id":"a","inputs":'.$nest(140, '{"not":', '}', '{}').',"steps":[{"id":"a","operation":"o"}]}]}}',
    // Every character up to U+0100 and the odd ones after it, alone, first and in the middle of text.
    'characters' => $data((string) json_encode(array_merge(...array_map(
        static fn (int $code): array => [mb_chr($code), mb_chr($code).'a', 'a'.mb_chr($code).'b', 'a'.mb_chr($code)."\nb"],
        [...range(0, 0x100), 0x1680, 0x180E, 0x2000, 0x200A, 0x200B, 0x2028, 0x2029, 0x202F, 0x205F, 0x2060, 0x3000, 0xFEFF, 0xFFFD, 0xFFFF, 0x1F600, 0x10FFFF],
    )), JSON_THROW_ON_ERROR)),
];
