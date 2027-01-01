//! Writes JSON: the canonical form a document is published in, and PHP's compact form, which two values are
//! compared by.

use crate::map::Map;
use crate::php;
use crate::value::Value;
use std::fmt;

/// How deep a document may nest.
pub const MAX_DEPTH: usize = 128;

/// Why a document is not written.
#[derive(Clone, Copy, Debug, PartialEq, Eq)]
pub enum Refusal {
    TooDeep,
    NotFinite,
    TooLarge,
    Endless,
}

impl fmt::Display for Refusal {
    fn fmt(&self, f: &mut fmt::Formatter<'_>) -> fmt::Result {
        match self {
            Refusal::TooDeep => write!(f, "Value nests more than {MAX_DEPTH} levels deep."),
            Refusal::NotFinite => f.write_str("Non-finite floats cannot be serialised to JSON."),
            Refusal::TooLarge => f.write_str("Writing out everything this document refers to would make it too large."),
            Refusal::Endless => {
                f.write_str("A shared media type holds itself, and a version that writes out what is shared would never end.")
            }
        }
    }
}

impl std::error::Error for Refusal {}

/// The canonical form: two spaces a level, one member a line, a newline at the end, and only the escapes JSON
/// demands, bar U+2028 and U+2029, which PHP escapes as well. Members keep the order they are in.
pub fn write(value: &Value) -> Result<String, Refusal> {
    let mut out = String::new();
    pretty(value, 0, &mut out)?;
    out.push('\n');
    Ok(out)
}

fn pretty(value: &Value, depth: usize, out: &mut String) -> Result<(), Refusal> {
    let nests = !matches!(value, Value::Null | Value::Bool(_) | Value::Int(_) | Value::Float(_) | Value::Text(_));
    if nests && depth >= MAX_DEPTH {
        return Err(Refusal::TooDeep);
    }
    match value {
        Value::Float(number) if !number.is_finite() => return Err(Refusal::NotFinite),
        Value::Text(text) => string(text, false, out),
        Value::List(items) if items.is_empty() => out.push_str("[]"),
        Value::Map(map) | Value::Object(map) if map.is_empty() => out.push_str("{}"),
        Value::List(items) => {
            for (index, item) in items.iter().enumerate() {
                out.push_str(if index == 0 { "[" } else { "," });
                line(depth + 1, out);
                pretty(item, depth + 1, out)?;
            }
            line(depth, out);
            out.push(']');
        }
        Value::Map(map) | Value::Object(map) => {
            for (index, (key, member)) in map.iter().enumerate() {
                out.push_str(if index == 0 { "{" } else { "," });
                line(depth + 1, out);
                string(key, false, out);
                out.push_str(": ");
                pretty(member, depth + 1, out)?;
            }
            line(depth, out);
            out.push('}');
        }
        other => scalar(other, out),
    }
    Ok(())
}

fn line(depth: usize, out: &mut String) {
    out.push('\n');
    for _ in 0..depth {
        out.push_str("  ");
    }
}

/// PHP's plain `json_encode`: no space, and everything but ASCII escaped, `/` too. Nothing for a value it refuses,
/// which is one that is not finite or nests past 512.
pub fn compact(value: &Value) -> Option<String> {
    let mut out = String::new();
    compact_into(value, 512, &mut out)?;
    Some(out)
}

fn compact_into(value: &Value, depth: usize, out: &mut String) -> Option<()> {
    match value {
        Value::Float(number) if !number.is_finite() => return None,
        Value::Text(text) => string(text, true, out),
        Value::List(items) => {
            let depth = depth.checked_sub(1)?;
            out.push('[');
            for (index, item) in items.iter().enumerate() {
                if index > 0 {
                    out.push(',');
                }
                compact_into(item, depth, out)?;
            }
            out.push(']');
        }
        Value::Map(map) | Value::Object(map) => {
            let depth = depth.checked_sub(1)?;
            out.push('{');
            for (index, (key, member)) in map.iter().enumerate() {
                if index > 0 {
                    out.push(',');
                }
                string(key, true, out);
                out.push(':');
                compact_into(member, depth, out)?;
            }
            out.push('}');
        }
        other => scalar(other, out),
    }
    Some(())
}

/// The compact form with every map's keys in order, so two values that say the same have the same bytes. The
/// order is PHP's own of array keys, whole numbers among text, and is only ever compared with itself.
pub fn stable(value: &Value) -> String {
    compact(&ordered(value, 0)).unwrap_or_default()
}

fn ordered(value: &Value, depth: usize) -> Value {
    match value {
        Value::List(_) | Value::Map(_) | Value::Object(_) if depth >= MAX_DEPTH => "@docuccino:depth".into(),
        Value::List(items) => Value::List(items.iter().map(|item| ordered(item, depth + 1)).collect()),
        Value::Map(map) | Value::Object(map) => {
            let members = php::sort_by(map.iter().collect(), |a, b| php::compare_keys(a.0, b.0));
            let sorted: Map = members.into_iter().map(|(key, member)| (key.clone(), ordered(member, depth + 1))).collect();
            if matches!(value, Value::Object(_)) { Value::Object(sorted) } else { Value::from(sorted) }
        }
        Value::Float(number) if number.is_nan() => "NAN".into(),
        Value::Float(number) if number.is_infinite() => if *number > 0.0 { "INF" } else { "-INF" }.into(),
        other => other.clone(),
    }
}

fn scalar(value: &Value, out: &mut String) {
    match value {
        Value::Bool(true) => out.push_str("true"),
        Value::Bool(false) => out.push_str("false"),
        Value::Int(number) => out.push_str(&number.to_string()),
        Value::Float(number) => out.push_str(&php::json_float(*number)),
        _ => out.push_str("null"),
    }
}

fn string(text: &str, ascii: bool, out: &mut String) {
    out.push('"');
    let mut plain = 0;
    for (at, character) in text.char_indices() {
        let short = match character {
            '"' => "\\\"",
            '\\' => "\\\\",
            '\u{8}' => "\\b",
            '\u{c}' => "\\f",
            '\n' => "\\n",
            '\r' => "\\r",
            '\t' => "\\t",
            '/' if ascii => "\\/",
            '\0'..='\u{1f}' | '\u{2028}' | '\u{2029}' => "",
            '\u{80}'.. if ascii => "",
            _ => continue,
        };
        out.push_str(text.get(plain..at).unwrap_or_default());
        plain = at + character.len_utf8();
        if short.is_empty() {
            for unit in character.encode_utf16(&mut [0; 2]) {
                out.push_str(&format!("\\u{unit:04x}"));
            }
        } else {
            out.push_str(short);
        }
    }
    out.push_str(text.get(plain..).unwrap_or_default());
    out.push('"');
}

#[cfg(test)]
mod tests {
    use super::{compact, stable, write};
    use crate::json::read;

    fn value(json: &str) -> crate::Value {
        read(json.as_bytes()).expect("the test's JSON is read")
    }

    #[test]
    fn writes_the_canonical_form() {
        let json = r#"{"b":[1,2.0,{}],"a/":"\u2028é","c":[]}"#;
        assert_eq!(write(&value(json)).unwrap(), "{\n  \"b\": [\n    1,\n    2,\n    {}\n  ],\n  \"a/\": \"\\u2028é\",\n  \"c\": []\n}\n");
    }

    #[test]
    fn refuses_what_has_no_json_form() {
        assert_eq!(write(&value("[1e400]")).unwrap_err().to_string(), "Non-finite floats cannot be serialised to JSON.");
        let deep = format!("{}{}", "[".repeat(129), "]".repeat(129));
        assert_eq!(write(&value(&deep)).unwrap_err().to_string(), "Value nests more than 128 levels deep.");
        assert_eq!(compact(&value("[1e400]")), None);
    }

    #[test]
    fn writes_equal_values_alike() {
        assert_eq!(stable(&value(r#"{"b":1,"10":2,"9":"/é😀"}"#)), r#"{"9":"\/\u00e9\ud83d\ude00","10":2,"b":1}"#);
    }
}
