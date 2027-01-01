//! Writes YAML as Symfony's dumper does with the settings the PHP core gives it: a block for every map and list
//! that has something in it, two spaces a level, and a literal block for text of more than one line.

use crate::map::Map;
use crate::php;
use crate::value::Value;

/// How many blocks Symfony's parser reads inside each other.
const MOST_LEVELS: usize = 128;

pub struct Written {
    pub text: String,
    /// What Symfony's parser says where it cannot read the text back.
    pub unreadable: Option<String>,
}

pub fn write(value: &Value) -> Written {
    if !is_block(value) {
        return Written { text: inline(value), unreadable: None };
    }
    let mut writer = Writer::default();
    writer.block(value, 0);
    let unreadable = writer.too_deep.map(|place| place.message(&writer.out));
    Written { text: writer.out, unreadable }
}

fn is_block(value: &Value) -> bool {
    !value.is_empty()
}

#[derive(Default)]
struct Writer {
    out: String,
    too_deep: Option<TooDeep>,
}

/// The first part of the text that is a level too deep, by where it starts and ends.
struct TooDeep {
    start: usize,
    end: usize,
}

impl TooDeep {
    /// The parser names the first line of the part and quotes the last, which at the end of the text is the nothing
    /// after the last newline. It has taken off the margin of the level above by then.
    fn message(&self, text: &str) -> String {
        let line = text.get(..self.start).unwrap_or_default().matches('\n').count() + 1;
        let part = text.get(..self.end).unwrap_or_default();
        let part = if self.end == text.len() { part } else { part.strip_suffix('\n').unwrap_or(part) };
        let last = part.rsplit('\n').next().and_then(|last| last.get(2 * MOST_LEVELS..)).unwrap_or_default();
        let near = if last.is_empty() { String::new() } else { format!(" (near \"{last}\")") };
        format!("Maximum nesting depth of {MOST_LEVELS} exceeded at line {line}{near}.")
    }
}

impl Writer {
    fn block(&mut self, value: &Value, level: usize) {
        match value {
            Value::List(items) => items.iter().for_each(|item| self.entry("-", item, level)),
            Value::Map(map) | Value::Object(map) => {
                map.iter().for_each(|(key, member)| self.entry(&format!("{}:", text(key)), member, level));
            }
            _ => {}
        }
    }

    fn entry(&mut self, label: &str, value: &Value, level: usize) {
        if !self.out.is_empty() && !self.out.ends_with('\n') {
            self.out.push('\n');
        }
        let margin = "  ".repeat(level);
        let line = self.out.len();
        self.out.push_str(&margin);
        self.out.push_str(label);
        match value {
            Value::Text(text) if fits_literal_block(text) => literal_block(text, &margin, &mut self.out),
            value if is_block(value) => {
                self.out.push('\n');
                let start = self.out.len();
                self.block(value, level + 1);
                self.nested(level + 1, start, self.out.len());
            }
            value => {
                self.out.push(' ');
                self.out.push_str(&inline(value));
                if matches!(value, Value::List(_) | Value::Map(_) | Value::Object(_)) {
                    self.nested(level + 1, line, self.out.len());
                }
                self.out.push('\n');
            }
        }
    }

    /// An empty `[]` or `{  }` counts as a level too.
    fn nested(&mut self, level: usize, start: usize, end: usize) {
        if level == MOST_LEVELS + 1 && self.too_deep.is_none() {
            self.too_deep = Some(TooDeep { start, end });
        }
    }
}

fn fits_literal_block(text: &str) -> bool {
    text.contains('\n')
        && !text.contains(|c| matches!(c, '\0'..='\u{8}' | '\u{b}'..='\u{1f}' | '\u{7f}' | '\u{85}' | '\u{2028}' | '\u{2029}'))
}

fn literal_block(text: &str, margin: &str, out: &mut String) {
    // A first line that starts with a space would be taken for the indent, so the indent is stated.
    let first = text.split('\n').find(|line| !line.is_empty());
    out.push_str(if first.is_some_and(|line| line.starts_with(' ')) { " |2" } else { " |" });
    out.push_str(match text {
        "\n" => "+",
        text if text.ends_with("\n\n") => "+",
        text if text.ends_with('\n') => "",
        _ => "-",
    });
    for line in text.split('\n') {
        out.push('\n');
        if !line.is_empty() {
            out.push_str(margin);
            out.push_str("  ");
            out.push_str(line);
        }
    }
}

fn inline(value: &Value) -> String {
    match value {
        Value::Null => "null".to_owned(),
        Value::Bool(flag) => flag.to_string(),
        Value::Int(number) => number.to_string(),
        Value::Float(number) => float(*number),
        Value::Text(value) => text(value),
        Value::List(items) => format!("[{}]", items.iter().map(inline).collect::<Vec<_>>().join(", ")),
        Value::Map(map) | Value::Object(map) => inline_map(map),
    }
}

fn inline_map(map: &Map) -> String {
    let members: Vec<String> = map.iter().map(|(key, member)| format!("{}: {}", text(key), inline(member))).collect();
    format!("{{ {} }}", members.join(", "))
}

/// **A float has 14 digits here** and all of them in JSON, so `0.30000000000000004` is `0.3` in YAML. A whole one
/// ends in `.0`, unless the 14 digits are no longer the same number.
fn float(number: f64) -> String {
    let text = php::text_of_float(number);
    if number.is_infinite() {
        return text.replace("INF", ".Inf");
    }
    let whole = number.fract() == 0.0 && !text.contains('E') && text.parse() == Ok(number);
    if whole { text + ".0" } else { text }
}

/// The value a reader has of the written text: the same one, but for the digits its floats lose.
pub fn read_back(value: Value) -> Value {
    let members = |map: Map| map.into_iter().map(|(key, member)| (key, read_back(member))).collect();
    match value {
        Value::Float(number) => float(number).parse().map_or(value, Value::Float),
        Value::List(items) => Value::List(items.into_iter().map(read_back).collect()),
        Value::Map(map) => Value::Map(members(map)),
        Value::Object(map) => Value::Object(members(map)),
        other => other,
    }
}

/// One line of text, quoted where YAML would read something else without quotes.
fn text(text: &str) -> String {
    if php::is_numeric(text) && !text.contains(['\u{c}', '\n', '\r', '\t', '\u{b}']) {
        return format!("'{text}'");
    }
    if text.is_empty() {
        return "''".to_owned();
    }
    // Symfony takes text for binary where it holds one of these control characters.
    if text.contains(|c| matches!(c, '\u{1}'..='\u{6}' | '\u{e}'..='\u{1a}' | '\u{1c}'..='\u{1f}')) {
        return format!("!!binary {}", base64(text.as_bytes()));
    }
    if text.contains(|c| matches!(c, '\0'..='\u{1f}' | '\u{7f}' | '\u{85}' | '\u{a0}' | '\u{2028}' | '\u{2029}')) {
        return double_quoted(text);
    }
    if needs_quotes(text) {
        let single = format!("'{}'", text.replace('\'', "''"));
        let double = double_quoted(text);
        return if text.contains('\'') && double.len() < single.len() { double } else { single };
    }
    if looks_like_a_number(text) || looks_like_a_date(text) {
        return format!("'{text}'");
    }
    text.to_owned()
}

fn double_quoted(text: &str) -> String {
    let mut out = String::from("\"");
    for character in text.chars() {
        match character {
            '\\' => out.push_str("\\\\"),
            '"' => out.push_str("\\\""),
            '\0' => out.push_str("\\0"),
            '\u{7}' => out.push_str("\\a"),
            '\u{8}' => out.push_str("\\b"),
            '\t' => out.push_str("\\t"),
            '\n' => out.push_str("\\n"),
            '\u{b}' => out.push_str("\\v"),
            '\u{c}' => out.push_str("\\f"),
            '\r' => out.push_str("\\r"),
            '\u{1b}' => out.push_str("\\e"),
            '\u{85}' => out.push_str("\\N"),
            '\u{a0}' => out.push_str("\\_"),
            '\u{2028}' => out.push_str("\\L"),
            '\u{2029}' => out.push_str("\\P"),
            '\u{1}'..='\u{1f}' | '\u{7f}' => out.push_str(&format!("\\x{:02x}", character as u32)),
            other => out.push(other),
        }
    }
    out.push('"');
    out
}

fn needs_quotes(text: &str) -> bool {
    let word = matches!(
        text.to_ascii_lowercase().as_str(),
        "null" | "~" | "true" | "false" | "y" | "n" | "yes" | "no" | "on" | "off" | ".inf" | ".nan" | "..."
    );
    // PCRE counts U+180E as a space, and Unicode no longer does.
    let anywhere =
        |c: char| c.is_whitespace() || matches!(c, '\u{180e}' | '\'' | '"' | ':' | '{' | '}' | '[' | ']' | ',' | '&' | '*' | '#' | '?');
    word || text.contains(anywhere) || text.starts_with(['-', '?', '|', '<', '>', '=', '!', '%', '@', '`', '\u{feff}'])
}

/// `1_000`, `0o17` and `0x1F`, which YAML reads as numbers and PHP does not.
fn looks_like_a_number(text: &str) -> bool {
    // PHP's `$` lets one newline follow, but text with one never gets here.
    let unsigned = text.strip_prefix(['+', '-']).unwrap_or(text);
    let run = |digits: &str, allowed: fn(char) -> bool| !digits.is_empty() && digits.chars().all(|c| c == '_' || allowed(c));
    if let Some(octal) = unsigned.strip_prefix("0o") {
        return run(octal, |c| matches!(c, '0'..='7'));
    }
    if let Some(hex) = text.strip_prefix("0x") {
        return run(hex, |c| c.is_ascii_hexdigit());
    }
    let (whole, fraction) = unsigned.split_once('.').map_or((unsigned, None), |(whole, fraction)| (whole, Some(fraction)));
    whole.starts_with(|c: char| c.is_ascii_digit())
        && run(whole, |c| c.is_ascii_digit())
        && fraction.is_none_or(|fraction| run(fraction, |c| c.is_ascii_digit()))
}

/// `2020-01-02`, one or two digits for the month and the day. One with a time after it holds a `:`, so it has
/// its quotes already.
fn looks_like_a_date(text: &str) -> bool {
    let parts: Vec<&str> = text.split('-').collect();
    let digits =
        |part: &str, lengths: std::ops::RangeInclusive<usize>| lengths.contains(&part.len()) && part.bytes().all(|b| b.is_ascii_digit());
    matches!(parts[..], [year, month, day] if digits(year, 4..=4) && digits(month, 1..=2) && digits(day, 1..=2))
}

fn base64(bytes: &[u8]) -> String {
    const ALPHABET: &[u8; 64] = b"ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/";
    let mut out = String::new();
    for chunk in bytes.chunks(3) {
        let bits = chunk.iter().enumerate().fold(0, |bits, (at, byte)| bits | u32::from(*byte) << (16 - 8 * at));
        for at in 0..4 {
            let letter = ALPHABET.get((bits >> (18 - 6 * at)) as usize & 63).filter(|_| at <= chunk.len());
            out.push(letter.map_or('=', |letter| char::from(*letter)));
        }
    }
    out
}

#[cfg(test)]
mod tests {
    use super::{base64, text, write};
    use crate::map::Map;
    use crate::value::Value;

    #[test]
    fn quotes_what_yaml_would_misread() {
        for (value, written) in [
            ("plain", "plain"),
            ("a b", "'a b'"),
            ("Yes", "'Yes'"),
            ("1e3", "'1e3'"),
            ("1_000", "'1_000'"),
            ("2020-1-2", "'2020-1-2'"),
            ("it's", "\"it's\""),
            ("a\tb", "\"a\\tb\""),
            ("", "''"),
            ("a-b", "a-b"),
            ("-b", "'-b'"),
            ("a\u{1}", "!!binary YQE="),
        ] {
            assert_eq!(text(value), written);
        }
    }

    /// The messages are those of Symfony's parser for the same text.
    #[test]
    fn says_where_the_text_is_too_deep_to_read_back() {
        let nested = |levels: usize, core: Value| (0..levels).fold(core, |inner, _| Map::new().with("a", inner).into());
        let beside = |inner: Value| Value::from(Map::new().with("p", inner).with("q", Value::Int(1)));
        for (value, near) in [
            (nested(129, Value::Int(1)), None),
            (nested(128, Value::List(Vec::new())), None),
            (nested(129, Value::List(Vec::new())), Some("129 (near \"a: []\")")),
            (nested(129, Value::empty_object()), Some("129 (near \"a: {  }\")")),
            (nested(130, Value::Int(1)), Some("130")),
            (beside(nested(130, Value::Int(1))), Some("130 (near \"    a: 1\")")),
            (beside(nested(130, "x\ny\n".into())), Some("130 (near \"      y\")")),
            (beside(nested(130, "x\n\ny\n\n".into())), Some("130")),
            (beside(nested(129, Value::List(Vec::new()))), Some("130 (near \"  a: []\")")),
        ] {
            let message = near.map(|near| format!("Maximum nesting depth of 128 exceeded at line {near}."));
            assert_eq!(write(&value).unreadable, message);
        }
    }

    #[test]
    fn encodes_base64() {
        assert_eq!([b"".as_slice(), b"a", b"ab", b"abc"].map(base64), ["", "YQ==", "YWI=", "YWJj"]);
    }
}
