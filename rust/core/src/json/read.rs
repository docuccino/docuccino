//! Reads JSON into the values PHP would have of it.
//!
//! Written out and not `serde_json`, which cannot say `-0` (a whole number to PHP) from `-0.0`, and refuses
//! `1e400` (infinity to PHP, which a writer then refuses with a reason).

use crate::map::Map;
use crate::value::Value;
use std::fmt;

/// How deep arrays and objects may nest. PHP's limit of 512 counts the value inside the innermost one.
const MAX_DEPTH: usize = 511;

/// Why the text is not JSON, in PHP's words.
#[derive(Clone, Copy, Debug, PartialEq, Eq)]
pub enum ReadError {
    Syntax,
    Depth,
    Utf8,
    Utf16,
    ControlCharacter,
    PropertyName,
    Mismatch,
}

impl fmt::Display for ReadError {
    fn fmt(&self, f: &mut fmt::Formatter<'_>) -> fmt::Result {
        f.write_str(match self {
            ReadError::Syntax => "Syntax error",
            ReadError::Depth => "Maximum stack depth exceeded",
            ReadError::Utf8 => "Malformed UTF-8 characters, possibly incorrectly encoded",
            ReadError::Utf16 => "Single unpaired UTF-16 surrogate in unicode escape",
            ReadError::ControlCharacter => "Control character error, possibly incorrectly encoded",
            ReadError::PropertyName => "The decoded property name is invalid",
            ReadError::Mismatch => "State mismatch (invalid or malformed JSON)",
        })
    }
}

impl std::error::Error for ReadError {}

/// Reads one JSON value.
pub fn read(json: &[u8]) -> Result<Value, ReadError> {
    let mut reader = Reader { text: json, at: 0, depth: 0 };
    let value = reader.value()?;
    reader.skip_space();
    if reader.at == json.len() { Ok(value) } else { Err(reader.unexpected()) }
}

struct Reader<'a> {
    text: &'a [u8],
    at: usize,
    depth: usize,
}

impl Reader<'_> {
    fn peek(&self) -> Option<u8> {
        self.text.get(self.at).copied()
    }

    fn skip_space(&mut self) {
        while matches!(self.peek(), Some(b' ' | b'\t' | b'\n' | b'\r')) {
            self.at += 1;
        }
    }

    /// Steps over the byte if it is the next one.
    fn accept(&mut self, byte: u8) -> bool {
        let found = self.peek() == Some(byte);
        self.at += usize::from(found);
        found
    }

    fn value(&mut self) -> Result<Value, ReadError> {
        self.skip_space();
        match self.peek() {
            Some(b'{') => self.nested(Self::object),
            Some(b'[') => self.nested(Self::list),
            Some(b'"') => Ok(Value::Text(self.string()?)),
            Some(b'-' | b'0'..=b'9') => self.number(),
            Some(b't') => self.word("true", Value::Bool(true)),
            Some(b'f') => self.word("false", Value::Bool(false)),
            Some(b'n') => self.word("null", Value::Null),
            _ => Err(self.unexpected()),
        }
    }

    /// What is wrong where something else belongs. PHP reads the whole of what is there before it says so, and what is
    /// wrong inside that comes first.
    fn unexpected(&mut self) -> ReadError {
        match self.peek() {
            Some(b'"') => self.string().err().unwrap_or(ReadError::Syntax),
            Some(0..=0x1f) => ReadError::ControlCharacter,
            Some(0x80..) => {
                let rest = self.text.get(self.at..).unwrap_or_default();
                let character = rest.get(..4).unwrap_or(rest);
                let readable = std::str::from_utf8(character).map_or_else(|error| error.valid_up_to() > 0, |_| true);
                if readable { ReadError::Syntax } else { ReadError::Utf8 }
            }
            _ => ReadError::Syntax,
        }
    }

    fn word(&mut self, word: &str, value: Value) -> Result<Value, ReadError> {
        let end = self.at + word.len();
        if self.text.get(self.at..end) == Some(word.as_bytes()) {
            self.at = end;
            Ok(value)
        } else {
            Err(ReadError::Syntax)
        }
    }

    fn nested(&mut self, read: fn(&mut Self) -> Result<Value, ReadError>) -> Result<Value, ReadError> {
        self.at += 1;
        self.depth += 1;
        if self.depth > MAX_DEPTH {
            return Err(ReadError::Depth);
        }
        let value = read(self)?;
        self.depth -= 1;
        Ok(value)
    }

    /// What is wrong where a comma or the end of an object or a list belongs, `other` being the end of the other one.
    fn unclosed(&mut self, other: u8) -> ReadError {
        if self.peek() == Some(other) { ReadError::Mismatch } else { self.unexpected() }
    }

    fn list(&mut self) -> Result<Value, ReadError> {
        let mut items = Vec::new();
        self.skip_space();
        if self.accept(b']') {
            return Ok(Value::List(items));
        }
        if self.peek() == Some(b'}') {
            return Err(ReadError::Mismatch);
        }
        loop {
            items.push(self.value()?);
            self.skip_space();
            if self.accept(b']') {
                return Ok(Value::List(items));
            }
            if !self.accept(b',') {
                return Err(self.unclosed(b'}'));
            }
        }
    }

    /// An object is kept as one where PHP's array would have made a list of it ([`Value`]). A repeated key keeps
    /// the place of its first and the value of its last.
    fn object(&mut self) -> Result<Value, ReadError> {
        let mut map = Map::new();
        self.skip_space();
        if self.accept(b'}') {
            return Ok(Value::Object(map));
        }
        if self.peek() == Some(b']') {
            return Err(ReadError::Mismatch);
        }
        loop {
            self.skip_space();
            if self.peek() != Some(b'"') {
                return Err(self.unexpected());
            }
            let key = self.string()?;
            self.skip_space();
            if !self.accept(b':') {
                return Err(self.unexpected());
            }
            let value = self.value()?;
            // PHP keeps these names for the private members of its objects, and says so once it has read the value.
            if key.starts_with('\0') {
                return Err(ReadError::PropertyName);
            }
            map.set(key, value);
            self.skip_space();
            if self.accept(b'}') {
                return Ok(if map.is_list_like() { Value::Object(map) } else { Value::Map(map) });
            }
            if !self.accept(b',') {
                return Err(self.unclosed(b']'));
            }
        }
    }

    fn number(&mut self) -> Result<Value, ReadError> {
        let start = self.at;
        self.accept(b'-');
        if !self.accept(b'0') && self.digits() == 0 {
            return Err(ReadError::Syntax);
        }
        // A point or an `e` with no digit after it is not part of the number.
        let whole = !self.more_digits(|reader| reader.accept(b'.'));
        let whole = !self.more_digits(|reader| {
            let found = reader.accept(b'e') || reader.accept(b'E');
            let _signed = found && (reader.accept(b'+') || reader.accept(b'-'));
            found
        }) && whole;
        let text = std::str::from_utf8(self.text.get(start..self.at).unwrap_or_default()).map_err(|_| ReadError::Syntax)?;
        // A whole number too large for 64 bits becomes a float, and a float too large for that is infinity.
        match text.parse::<i64>() {
            Ok(number) if whole => Ok(Value::Int(number)),
            _ => text.parse().map(Value::Float).map_err(|_| ReadError::Syntax),
        }
    }

    /// Steps over what `mark` does and the digits after it, or over nothing where there are none.
    fn more_digits(&mut self, mark: impl Fn(&mut Self) -> bool) -> bool {
        let start = self.at;
        let found = mark(self) && self.digits() > 0;
        if !found {
            self.at = start;
        }
        found
    }

    fn digits(&mut self) -> usize {
        let start = self.at;
        while matches!(self.peek(), Some(b'0'..=b'9')) {
            self.at += 1;
        }
        self.at - start
    }

    fn string(&mut self) -> Result<String, ReadError> {
        self.at += 1;
        let mut out = String::new();
        loop {
            let start = self.at;
            while !matches!(self.peek(), None | Some(b'"' | b'\\' | 0..=0x1f)) {
                self.at += 1;
            }
            out.push_str(std::str::from_utf8(self.text.get(start..self.at).unwrap_or_default()).map_err(|_| ReadError::Utf8)?);
            match self.peek() {
                Some(b'"') => {
                    self.at += 1;
                    return Ok(out);
                }
                Some(b'\\') => out.push(self.escape()?),
                _ => return Err(ReadError::ControlCharacter),
            }
        }
    }

    fn escape(&mut self) -> Result<char, ReadError> {
        self.at += 2;
        Ok(match self.text.get(self.at - 1) {
            Some(b'"') => '"',
            Some(b'\\') => '\\',
            Some(b'/') => '/',
            Some(b'b') => '\u{8}',
            Some(b'f') => '\u{c}',
            Some(b'n') => '\n',
            Some(b'r') => '\r',
            Some(b't') => '\t',
            Some(b'u') => return self.unicode(),
            _ => return Err(ReadError::Syntax),
        })
    }

    fn unicode(&mut self) -> Result<char, ReadError> {
        let first = self.hex()?;
        let code = match first {
            0xD800..=0xDBFF if self.accept(b'\\') && self.accept(b'u') => match self.hex() {
                Ok(second @ 0xDC00..=0xDFFF) => 0x10000 + ((first - 0xD800) << 10) + (second - 0xDC00),
                _ => return Err(ReadError::Utf16),
            },
            other => other,
        };
        char::from_u32(code).ok_or(ReadError::Utf16)
    }

    fn hex(&mut self) -> Result<u32, ReadError> {
        let digits = self.text.get(self.at..self.at + 4).ok_or(ReadError::Syntax)?;
        self.at += 4;
        digits.iter().try_fold(0, |code, digit| char::from(*digit).to_digit(16).map(|digit| code * 16 + digit).ok_or(ReadError::Syntax))
    }
}
