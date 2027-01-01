//! How PHP orders two pieces of text.

use super::is_int_key;
use std::cmp::Ordering;

enum Number {
    Int(i64),
    /// `beyond` is the side a whole number fell off the 64-bit range on: 1, -1, or 0 for a number that did not.
    Float {
        value: f64,
        beyond: i8,
    },
}

const SPACE: [char; 6] = [' ', '\t', '\n', '\r', '\u{b}', '\u{c}'];

/// PHP's `$a <=> $b` on text. **Two texts that both read as numbers are compared as numbers**, so `9` is before
/// `10` and `1e1` ties with `10`; any other pair by its bytes. The two rules together are not an order: `9` < `10`,
/// `10` < `1a`, `1a` < `9`. That is why [`super::sort_by`] has to be PHP's own.
pub fn compare_text(a: &str, b: &str) -> Ordering {
    let (Some(x), Some(y)) = (number(a), number(b)) else {
        return a.cmp(b);
    };
    match (x, y) {
        (Number::Int(x), Number::Int(y)) => x.cmp(&y),
        (Number::Int(x), Number::Float { value, beyond }) => match beyond {
            0 => order(x as f64, value),
            side => 0.cmp(&side),
        },
        (Number::Float { value, beyond }, Number::Int(y)) => match beyond {
            0 => order(value, y as f64),
            side => side.cmp(&0),
        },
        (Number::Float { value: x, beyond: p }, Number::Float { value: y, beyond: q }) => {
            let too_close = p != 0 && p == q && x - y == 0.0;
            if too_close || (x == y && x.is_infinite()) { a.cmp(b) } else { order(x, y) }
        }
    }
}

/// PHP's `<=>` on two keys of an array, where `9` is a whole number and `09` is text.
pub fn compare_keys(a: &str, b: &str) -> Ordering {
    match (is_int_key(a), is_int_key(b)) {
        (false, true) => compare_keys(b, a).reverse(),
        (true, false) => match (a.parse::<i64>(), number(b)) {
            (Ok(x), Some(Number::Int(y))) => x.cmp(&y),
            (Ok(x), Some(Number::Float { value, .. })) => order(x as f64, value),
            _ => a.cmp(b),
        },
        _ => compare_text(a, b),
    }
}

/// PHP's `is_numeric` on text.
pub fn is_numeric(text: &str) -> bool {
    number(text).is_some()
}

fn order(a: f64, b: f64) -> Ordering {
    a.partial_cmp(&b).unwrap_or(Ordering::Greater)
}

/// The number PHP reads the whole of the text as, space on either side allowed.
fn number(text: &str) -> Option<Number> {
    let text = text.trim_start_matches(SPACE);
    // Hardly any text is a number, and the first character says so.
    if !text.starts_with(|first: char| first.is_ascii_digit() || matches!(first, '+' | '-' | '.')) {
        return None;
    }
    let text = text.trim_end_matches(SPACE);
    let unsigned = text.strip_prefix(['+', '-']).unwrap_or(text);
    let count_digits = |text: &str| text.len() - text.trim_start_matches(|c: char| c.is_ascii_digit()).len();

    let (whole, mut rest) = unsigned.split_at(count_digits(unsigned));
    if let Some(fraction) = rest.strip_prefix('.') {
        let (digits, more) = fraction.split_at(count_digits(fraction));
        if whole.is_empty() && digits.is_empty() {
            return None;
        }
        rest = more;
    } else if whole.is_empty() {
        return None;
    }
    if let Some(power) = rest.strip_prefix(['e', 'E']) {
        let power = power.strip_prefix(['+', '-']).unwrap_or(power);
        if power.is_empty() || count_digits(power) != power.len() {
            return None;
        }
    } else if !rest.is_empty() {
        return None;
    }

    if whole == unsigned
        && let Ok(number) = text.parse::<i64>()
    {
        return Some(Number::Int(number));
    }
    let too_long = whole.trim_start_matches('0').len() >= 20;
    let beyond = if whole != unsigned && !too_long {
        0
    } else if text.starts_with('-') {
        -1
    } else {
        1
    };
    Some(Number::Float { value: text.parse().ok()?, beyond })
}

#[cfg(test)]
mod tests {
    use super::{compare_text, is_numeric};
    use std::cmp::Ordering::{Equal, Greater, Less};

    #[test]
    fn orders_numbers_as_numbers_and_the_rest_by_bytes() {
        for (a, b, order) in [
            ("9", "10", Less),
            ("1e1", "10", Equal),
            ("10", "1a", Less),
            ("1a", "9", Less),
            (" 10", "10 ", Equal),
            ("B", "a", Less),
            ("9223372036854775808", "9223372036854775809", Less),
            ("9223372036854775807", "9223372036854775808", Less),
            ("1e400", "2e400", Less),
        ] {
            assert_eq!(compare_text(a, b), order, "{a} against {b}");
        }
        assert_eq!(compare_text("10", "9"), Greater);
    }

    #[test]
    fn knows_a_number_when_it_sees_one() {
        assert!(["5.", ".5", "+1", " 1 ", "1e-3", "01"].iter().all(|text| is_numeric(text)));
        assert!(["", " ", ".", "1e", "0x1F", "1_000", "1 2", "é"].iter().all(|text| !is_numeric(text)));
    }
}
