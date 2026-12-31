<?php

declare(strict_types=1);

use Docuccino\Core\Packs\EcmaPattern;
use Opis\JsonSchema\Validator;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** Each accepted pattern with a value it matches and one it does not. */
dataset('ecma patterns', [
    'a dot' => ['^.+@.+$', 'a@b', 'ab'],
    'a letter of any script' => ['^\p{L}+$', 'Größe', 'a1'],
    'a script' => ['^\p{Script=Greek}+$', 'αβγ', 'abc'],
    'no letter' => ['^\P{L}$', '1', 'a'],
    'a look-ahead' => ['^(?=.*\d)[a-z\d]+$', 'a1', 'ab'],
    'a negative look-ahead' => ['^(?!x)[a-z]+$', 'ab', 'xb'],
    'a look-behind' => ['(?<=\$)\d+', '$42', '42'],
    'a named group and its reference' => ['^(?<q>[ab])\k<q>$', 'aa', 'ab'],
    'a numbered reference' => ['^(a|b)\1$', 'bb', 'ba'],
    'a group left out' => ['^(?:ab){2}$', 'abab', 'ab'],
    'counts' => ['^a{1,2}b{2,}c{0}d??$', 'abb', 'ab'],
    'escaped syntax' => ['^\[\]\{\}\(\)\/\.\*\+\?\|\^\$\\\\$', '[]{}()/.*+?|^$\\', 'x'],
    'control escapes' => ['^\t\x41\cJ$', "\tA\n", 'x'],
    'an escape in a class' => ['^[\w\-.]+$', 'a-b.c', 'a b'],
    'a hyphen at the end of a class' => ['^[a-c-]+$', 'a-c', 'd'],
    'an opening bracket in a class' => ['^[[a]+$', '[a', 'b'],
    'a word boundary' => ['\bab\b', 'x ab y', 'xaby'],
    'text in another script' => ['^[ä-ü]+$', 'öü', 'o'],
    'nothing on one side' => ['^(?:a|)$', '', 'b'],
]);

dataset('no ecma patterns', [
    'a POSIX class' => ['^[[:alpha:]]+$'],
    'a possessive star' => ['a*+'],
    'a possessive plus' => ['a++'],
    'a possessive count' => ['a{2}+'],
    'an atomic group' => ['(?>a)'],
    'an inline flag' => ['(?i)a'],
    'a flag for a group' => ['(?i:a)'],
    'a comment' => ['a(?#b)'],
    'a PHP named group' => ['(?P<a>b)'],
    'the PHP start' => ['\Aa'],
    'the PHP end' => ['a\z'],
    'the PHP end before a line break' => ['a\Z'],
    'a horizontal space' => ['\h'],
    'a quoted run' => ['\Qa\E'],
    'an escaped letter with no meaning' => ['\a'],
    'an escaped character that needs none' => ['a\-b'],
    'an escaped at sign' => ['a\@b'],
    'an octal escape' => ['\01'],
    'a property in braces only PHP has' => ['\p{L&}'],
    'a property with no braces' => ['\pL'],
    'an unknown property' => ['\p{Letters}'],
    'a script with no name for it' => ['\p{Greek}'],
    'an unknown script' => ['\p{Script=Elvish}'],
    'a category as a script' => ['\p{Script=Lu}'],
    'a code point past the last' => ['\u{110000}'],
    'half an escape' => ['\x4'],
    'a trailing backslash' => ['a\\'],
    'an open group' => ['(a'],
    'a closing bracket alone' => ['a)'],
    'an open class' => ['[a'],
    'a closing square bracket alone' => ['a]'],
    'a brace alone' => ['a{'],
    'a closing brace alone' => ['a}'],
    'a count with no least' => ['a{,2}'],
    'a count the wrong way round' => ['a{3,2}'],
    'a long count the wrong way round' => ['a{100000000000000000001,100000000000000000000}'],
    'a count of nothing' => ['*a'],
    'a count of a count' => ['a{1}{2}'],
    'a count of the start' => ['^*'],
    'a count of a look-ahead' => ['(?=a)*'],
    'a range the wrong way round' => ['[z-a]'],
    'a range from a set' => ['[\d-z]'],
    'a reference to no group' => ['(a)\2'],
    'a reference to no name' => ['(?<a>b)\k<c>'],
    'a name given twice' => ['(?<a>b)(?<a>c)'],
    'bytes that are no text' => ["\xff"],
]);

it('accepts what ECMA-262 does, and the validator reads it so', function (string $pattern, string $match, string $other): void {
    $schema = (object) ['type' => 'string', 'pattern' => $pattern];

    expect(EcmaPattern::accepts($pattern))->toBeTrue()
        ->and((new Validator)->validate($match, $schema)->isValid())->toBeTrue()
        ->and((new Validator)->validate($other, $schema)->isValid())->toBeFalse();
})->with('ecma patterns');

/** ECMA-262 writes these otherwise than PCRE, so the validator here cannot be asked about them. */
it('accepts the escapes only ECMA-262 has', function (string $pattern): void {
    expect(EcmaPattern::accepts($pattern))->toBeTrue();
})->with([['\u0041'], ['\p{General_Category=Decimal_Number}'], ['\p{gc=Lu}'], ['\p{Emoji_Presentation}'], ['\u{1F600}'], ['[\u{1F600}-\u{1F64F}]'], ['[\uD83D\uDE00-\uD83D\uDE4F]'], ['[]'], ['[^]'], ['(?<$a>b)'], ['\k<a>(?<a>b)'], ['\0']]);

it('refuses what ECMA-262 does', function (string $pattern): void {
    expect(EcmaPattern::accepts($pattern))->toBeFalse();
})->with('no ecma patterns');

it('answers as a JavaScript engine does', function (): void {
    $node = (new ExecutableFinder)->find('node');
    if ($node === null) {
        $this->markTestSkipped('needs node');
    }

    // Each syntax character and letter alone, escaped, in a class and repeated, beside the shapes above.
    $patterns = ['^.+@.+$', '^\p{L}+$', '^[[:alpha:]]+$', 'a++', '(?=a)*', '(?<a>b)\k<a>', '\p{Script=Greek}', '\p{Greek}', '\p{Script=Lu}', '[\uD83D\uDE00-\uD83D\uDE4F]', 'a{3,2}'];
    foreach (range(0x20, 0x7E) as $code) {
        $character = chr($code);
        array_push($patterns, $character, '\\'.$character, '['.$character.']', '[\\'.$character.']', 'a'.$character.'+', '(?'.$character.'a)', 'a{1'.$character.'}', '[!-'.$character.']');
    }

    $process = new Process([$node, '-e', 'const out = JSON.parse(require("fs").readFileSync(0, "utf8")).map(p => { try { new RegExp(p, "u"); return true } catch { return false } }); console.log(JSON.stringify(out))']);
    $process->setInput(json_encode($patterns, JSON_THROW_ON_ERROR));
    $process->mustRun();
    $expected = array_combine($patterns, json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR));

    expect(count($patterns))->toBeGreaterThan(700)
        ->and(array_combine($patterns, array_map(EcmaPattern::accepts(...), $patterns)))->toBe($expected);
});
