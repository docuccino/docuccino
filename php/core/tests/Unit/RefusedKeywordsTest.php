<?php

declare(strict_types=1);

use Docuccino\Core\Extensions\Validation\RefusedKeywords;

it('takes out what no schema may hold, and names it', function (array $keywords, array $kept, array $named): void {
    expect(RefusedKeywords::without($keywords))->toBe([$kept, $named]);
})->with([
    'a const of another type' => [['type' => 'string', 'const' => true, 'format' => 'uri'], ['type' => 'string', 'format' => 'uri'], ['const']],
    'a const that is not in the list' => [['type' => 'boolean', 'const' => false, 'enum' => [true]], ['type' => 'boolean', 'enum' => [true]], ['const']],
    'a negative minLength' => [['minLength' => -1], [], ['minLength']],
    'a fraction for maxLength' => [['maxLength' => 2.5], [], ['maxLength']],
    'a negative minItems' => [['type' => 'array', 'minItems' => -1], ['type' => 'array'], ['minItems']],
    'a negative maxItems' => [['type' => 'array', 'maxItems' => -1], ['type' => 'array'], ['maxItems']],
    'a negative minProperties' => [['type' => 'object', 'minProperties' => -1], ['type' => 'object'], ['minProperties']],
    'a negative maxProperties' => [['type' => 'object', 'maxProperties' => -1], ['type' => 'object'], ['maxProperties']],
    'a step of nothing' => [['type' => 'integer', 'multipleOf' => 0], ['type' => 'integer'], ['multipleOf']],
    'a step backwards' => [['type' => 'number', 'multipleOf' => -0.5], ['type' => 'number'], ['multipleOf']],
    'a pattern that is none' => [['type' => 'string', 'pattern' => '^\d{4,2}$'], ['type' => 'string'], ['pattern']],
    'more than one' => [['type' => 'string', 'const' => true, 'minLength' => -1, 'maxLength' => 5], ['type' => 'string', 'maxLength' => 5], ['const', 'minLength']],
]);

it('leaves what a schema may hold, whether or not a value fits it', function (array $keywords): void {
    expect(RefusedKeywords::without($keywords))->toBe([$keywords, []]);
})->with([
    'nothing' => [[]],
    'a const of its type' => [['type' => 'boolean', 'const' => true, 'description' => 'Agreed.']],
    'a const with no type' => [['const' => true]],
    'limits at nought' => [['minLength' => 0, 'maxLength' => 0, 'minimum' => -5.5, 'multipleOf' => 0.01]],
    'limits that cross' => [['type' => 'string', 'minLength' => 9, 'maxLength' => 5]],
    'a list no value of which fits the format' => [['type' => 'string', 'enum' => ['x', 'y'], 'format' => 'email']],
    'a list on an array, which takes none of it' => [['type' => 'array', 'enum' => ['x', 'y'], 'x-enumNames' => ['X', 'Y']]],
    'an empty list' => [['type' => 'array', 'enum' => []]],
    'one value of the list that fits' => [['type' => 'string', 'enum' => [1, 'x']]],
    'a keyword nobody knows' => [['x-mine' => -1]],
]);
