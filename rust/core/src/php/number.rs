//! How PHP writes a number.

use crate::value::Value;

/// As `json_encode` does: the shortest digits that read back as the same number, `1.0e+25` from 18 digits before
/// the point and `1.0e-5` from 4 zeros after it. A whole number has no `.0`, so `10.0` is written `10`.
pub fn json_float(number: f64) -> String {
    layout(&format!("{number:e}"), 17, 'e')
}

/// As `(string) $float` does, which is what the YAML writer uses: **14 digits**, so digits are lost, and `1.0E+15`.
/// The 14 is PHP's `precision` setting, which a server can change; this is its default.
pub fn text_of_float(number: f64) -> String {
    if number.is_infinite() {
        return if number > 0.0 { "INF" } else { "-INF" }.to_owned();
    }
    layout(&format!("{number:.13e}"), 14, 'E')
}

/// `(string) $value` for a value that is not an array or an object.
pub fn text_of(value: &Value) -> Option<String> {
    match value {
        Value::Bool(value) => Some(if *value { "1" } else { "" }.to_owned()),
        Value::Int(number) => Some(number.to_string()),
        Value::Float(number) => Some(text_of_float(*number)),
        Value::Text(text) => Some(text.clone()),
        _ => None,
    }
}

/// Lays `-1.25e3` out as PHP's `zend_gcvt` does.
fn layout(scientific: &str, most: i32, mark: char) -> String {
    let (sign, unsigned) = scientific.strip_prefix('-').map_or(("", scientific), |rest| ("-", rest));
    let (mantissa, exponent) = unsigned.split_once('e').unwrap_or((unsigned, "0"));
    let exponent: i32 = exponent.parse().unwrap_or_default();
    let mut digits = mantissa.replace('.', "");
    digits.truncate(digits.trim_end_matches('0').len().max(1));

    // Where the point goes, counted from the first digit.
    let point = exponent + 1;
    if point < -3 || point > most {
        let (first, rest) = digits.split_at(1);
        let rest = if rest.is_empty() { "0" } else { rest };
        let direction = if exponent < 0 { '-' } else { '+' };
        return format!("{sign}{first}.{rest}{mark}{direction}{}", exponent.abs());
    }
    if point <= 0 {
        return format!("{sign}0.{}{digits}", "0".repeat(point.unsigned_abs() as usize));
    }
    let point = point as usize;
    if digits.len() <= point {
        return format!("{sign}{digits}{}", "0".repeat(point - digits.len()));
    }
    let (before, after) = digits.split_at(point);
    format!("{sign}{before}.{after}")
}

/// PHP's `is_numeric` on text: a decimal number, space on either side allowed.
pub fn is_numeric(text: &str) -> bool {
    const SPACE: [char; 6] = [' ', '\t', '\n', '\r', '\u{b}', '\u{c}'];
    let text = text.trim_matches(SPACE);
    // All that Rust reads besides are `inf` and `nan`, signed or not.
    text.ends_with(|last: char| last.is_ascii_digit() || last == '.') && text.parse::<f64>().is_ok()
}

#[cfg(test)]
mod tests {
    use super::{is_numeric, json_float, text_of_float};

    #[test]
    fn writes_floats_as_json_encode_does() {
        for (number, text) in [
            (1.0, "1"),
            (-0.0, "-0"),
            (0.1, "0.1"),
            (1e17, "1.0e+17"),
            (1e16, "10000000000000000"),
            (1e-4, "0.0001"),
            (1e-5, "1.0e-5"),
            (1.5e300, "1.5e+300"),
            (5e-324, "5.0e-324"),
            (0.30000000000000004, "0.30000000000000004"),
        ] {
            assert_eq!(json_float(number), text);
        }
    }

    #[test]
    fn writes_floats_as_a_string_cast_does() {
        for (number, text) in [
            (0.30000000000000004, "0.3"),
            (1e14, "1.0E+14"),
            (1e13, "10000000000000"),
            (1.2345678901234568e29, "1.2345678901235E+29"),
            (1e-7, "1.0E-7"),
            (f64::NEG_INFINITY, "-INF"),
        ] {
            assert_eq!(text_of_float(number), text);
        }
    }

    #[test]
    fn knows_a_number_when_it_sees_one() {
        assert!(["5.", ".5", "+1", " 1 ", "1e-3", "01", "1e400"].iter().all(|text| is_numeric(text)));
        assert!(["", " ", ".", "1e", "0x1F", "1_000", "1 2", "é", "inf", "-nan", "infinity"].iter().all(|text| !is_numeric(text)));
    }
}
