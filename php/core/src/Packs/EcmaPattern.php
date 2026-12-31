<?php

declare(strict_types=1);

namespace Docuccino\Core\Packs;

/**
 * Whether a pattern is one JSON Schema can hold: an ECMA-262 regular expression, by the grammar its `u` flag
 * sets, which has no escape, bracket or count that means nothing. It reads the pattern, and never changes it.
 *
 * @internal
 */
final class EcmaPattern
{
    /** The values of General_Category, which `\p{…}` takes with or without its name. */
    private const string CATEGORIES = 'C|Other|Cc|Control|cntrl|Cf|Format|Cn|Unassigned|Co|Private_Use|Cs|Surrogate'
        .'|L|Letter|LC|Cased_Letter|Ll|Lowercase_Letter|Lm|Modifier_Letter|Lo|Other_Letter|Lt|Titlecase_Letter|Lu|Uppercase_Letter'
        .'|M|Mark|Combining_Mark|Mc|Spacing_Mark|Me|Enclosing_Mark|Mn|Nonspacing_Mark'
        .'|N|Number|Nd|Decimal_Number|digit|Nl|Letter_Number|No|Other_Number'
        .'|P|Punctuation|punct|Pc|Connector_Punctuation|Pd|Dash_Punctuation|Pe|Close_Punctuation|Pf|Final_Punctuation|Pi|Initial_Punctuation|Po|Other_Punctuation|Ps|Open_Punctuation'
        .'|S|Symbol|Sc|Currency_Symbol|Sk|Modifier_Symbol|Sm|Math_Symbol|So|Other_Symbol'
        .'|Z|Separator|Zl|Line_Separator|Zp|Paragraph_Separator|Zs|Space_Separator';

    /** The properties a character has or has not. */
    private const string BINARY = 'ASCII|ASCII_Hex_Digit|AHex|Alphabetic|Alpha|Any|Assigned|Bidi_Control|Bidi_C|Bidi_Mirrored|Bidi_M|Case_Ignorable|CI|Cased'
        .'|Changes_When_Casefolded|CWCF|Changes_When_Casemapped|CWCM|Changes_When_Lowercased|CWL|Changes_When_NFKC_Casefolded|CWKCF|Changes_When_Titlecased|CWT|Changes_When_Uppercased|CWU'
        .'|Dash|Default_Ignorable_Code_Point|DI|Deprecated|Dep|Diacritic|Dia|Emoji|Emoji_Component|EComp|Emoji_Modifier|EMod|Emoji_Modifier_Base|EBase|Emoji_Presentation|EPres|Extended_Pictographic|ExtPict|Extender|Ext'
        .'|Grapheme_Base|Gr_Base|Grapheme_Extend|Gr_Ext|Hex_Digit|Hex|IDS_Binary_Operator|IDSB|IDS_Trinary_Operator|IDST|ID_Continue|IDC|ID_Start|IDS|Ideographic|Ideo|Join_Control|Join_C'
        .'|Logical_Order_Exception|LOE|Lowercase|Lower|Math|Noncharacter_Code_Point|NChar|Pattern_Syntax|Pat_Syn|Pattern_White_Space|Pat_WS|Quotation_Mark|QMark|Radical|Regional_Indicator|RI'
        .'|Sentence_Terminal|STerm|Soft_Dotted|SD|Terminal_Punctuation|Term|Unified_Ideograph|UIdeo|Uppercase|Upper|Variation_Selector|VS|White_Space|space|XID_Continue|XIDC|XID_Start|XIDS';

    private const string GROUP_NAME = '[\p{L}\p{Nl}$_][\p{L}\p{Nl}\p{Mn}\p{Mc}\p{Nd}\p{Pc}$]*';

    private int $at = 0;

    private int $groups = 0;

    private int $highestReference = 0;

    /** @var array<string, true> */
    private array $names = [];

    /** @var array<string, true> */
    private array $namesReferred = [];

    private function __construct(private readonly string $pattern) {}

    public static function accepts(string $pattern): bool
    {
        if (preg_match('//u', $pattern) !== 1) {
            return false;
        }

        $reader = new self($pattern);

        return $reader->alternatives()
            && $reader->at === strlen($pattern)
            && $reader->highestReference <= $reader->groups
            && array_diff_key($reader->namesReferred, $reader->names) === [];
    }

    /** Everything up to the `)` that closes this group, or the end. */
    private function alternatives(): bool
    {
        while ($this->at < strlen($this->pattern) && $this->pattern[$this->at] !== ')') {
            if ($this->take('\|') !== null) {
                continue;
            }

            $repeatable = $this->term();
            if ($repeatable === null) {
                return false;
            }

            $count = $this->take('(?:[*+?]|\{(\d+)(?:(,)(\d*))?\})\??');
            if ($count !== null && (! $repeatable || self::isReversed($count))) {
                return false;
            }
        }

        return true;
    }

    /** One term: whether a count may follow it, or null where it is none. */
    private function term(): ?bool
    {
        if ($this->take('\^|\$|\\\\[bB]') !== null) {
            return false;
        }
        if ($this->take('\(') !== null) {
            return $this->group();
        }
        if ($this->take('\[') !== null) {
            return $this->characterClass() ? true : null;
        }
        if ($this->take('\\\\') !== null) {
            return $this->reference() || $this->escape() !== null ? true : null;
        }

        return $this->take('[^*+?{}\]()|\\\\]') === null ? null : true;
    }

    private function group(): ?bool
    {
        $isLook = $this->take('\?<?[=!]') !== null;
        if (! $isLook && $this->take('\?:') === null) {
            $name = $this->take('\?<('.self::GROUP_NAME.')>');
            if ($name !== null) {
                if (isset($this->names[$name[1]])) {
                    return null;
                }
                $this->names[$name[1]] = true;
            }
            // Any other `(?` leaves its `?` with nothing to repeat.
            $this->groups++;
        }

        return $this->alternatives() && $this->take('\)') !== null ? ! $isLook : null;
    }

    private function reference(): bool
    {
        $number = $this->take('[1-9]\d*');
        if ($number !== null) {
            $this->highestReference = max($this->highestReference, (int) $number[0]);

            return true;
        }

        $name = $this->take('k<('.self::GROUP_NAME.')>');
        if ($name !== null) {
            $this->namesReferred[$name[1]] = true;
        }

        return $name !== null;
    }

    /** The rest of a class whose `[` is read. */
    private function characterClass(): bool
    {
        $this->take('\^');
        while ($this->take('\]') === null) {
            $from = $this->member();
            if ($from === null) {
                return false;
            }
            if ($this->take('-(?!\])') === null) {
                continue;
            }

            $to = $this->member();
            if ($to === null || $from < 0 || $to < 0 || $from > $to) {
                return false;
            }
        }

        return true;
    }

    /** One member of a class as {@see escape()} answers. */
    private function member(): ?int
    {
        if ($this->take('\\\\') !== null) {
            return match (true) {
                $this->take('b') !== null => 0x08,
                $this->take('-') !== null => 0x2D,
                default => $this->escape(),
            };
        }

        $character = $this->take('.');

        return $character === null ? null : mb_ord($character[0], 'UTF-8');
    }

    /** What the escape stands for: a code point, -1 for a set of them, or null where it is no escape. */
    private function escape(): ?int
    {
        if ($this->take('[dDwWsS]') !== null) {
            return -1;
        }

        $property = $this->take('[pP]\{(?:(\w+)=)?(\w+)\}');
        if ($property !== null) {
            return self::isProperty($property[1], $property[2]) ? -1 : null;
        }

        // Two halves of a surrogate pair are one character.
        $pair = $this->take('u([dD][89abAB][0-9a-fA-F]{2})\\\\u([dD][c-fC-F][0-9a-fA-F]{2})');
        if ($pair !== null) {
            return 0x10000 + (((int) hexdec($pair[1]) - 0xD800) << 10) + (int) hexdec($pair[2]) - 0xDC00;
        }

        $hex = $this->take('(?:x([0-9a-fA-F]{2})|u([0-9a-fA-F]{4})|u\{0*([0-9a-fA-F]{1,6})\})');
        if ($hex !== null) {
            $code = (int) hexdec((string) end($hex));

            return $code <= 0x10FFFF ? $code : null;
        }

        $control = $this->take('c([a-zA-Z])');
        if ($control !== null) {
            return ord($control[1]) % 32;
        }

        $plain = $this->take('[fnrtv]|0(?!\d)|[\^$\\\\.*+?()\[\]{}|\/]');

        return $plain === null ? null : match ($plain[0]) {
            'f' => 0x0C, 'n' => 0x0A, 'r' => 0x0D, 't' => 0x09, 'v' => 0x0B, '0' => 0,
            default => ord($plain[0]),
        };
    }

    private static function isProperty(string $name, string $value): bool
    {
        return match ($name) {
            '' => preg_match('/^(?:'.self::CATEGORIES.'|'.self::BINARY.')$/D', $value) === 1,
            'General_Category', 'gc' => preg_match('/^(?:'.self::CATEGORIES.')$/D', $value) === 1,
            // The list of scripts grows with Unicode, so the one PCRE carries answers, in the case ECMA-262 asks for.
            'Script', 'sc', 'Script_Extensions', 'scx' => preg_match('/^[A-Z][A-Za-z]+(?:_[A-Z][A-Za-z]+)*$/D', $value) === 1
                && ! preg_match('/^(?:'.self::CATEGORIES.'|'.self::BINARY.')$/D', $value)
                && @preg_match('/\p{'.$value.'}/u', '') !== false,
            default => false,
        };
    }

    /** @param array<string> $count */
    private static function isReversed(array $count): bool
    {
        // Compared as numbers of any length, which a cast would cut short.
        $least = ltrim($count[1] ?? '', '0');
        $most = ltrim($count[3] ?? '', '0');

        return ($count[3] ?? '') !== '' && [strlen($least), $least] > [strlen($most), $most];
    }

    /**
     * What the expression matches from here, which is then behind.
     *
     * @return array<string>|null
     */
    private function take(string $expression): ?array
    {
        if (preg_match('/\G(?:'.$expression.')/us', $this->pattern, $match, 0, $this->at) !== 1) {
            return null;
        }
        $this->at += strlen($match[0]);

        return $match;
    }
}
