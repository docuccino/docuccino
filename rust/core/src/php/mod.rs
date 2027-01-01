//! What PHP does that Rust has no reason to: how it spells numbers, compares text and sorts. Each is here because
//! some byte of a published document depends on it.

mod arithmetic;
mod compare;
mod number;
mod sort;

pub use arithmetic::Number;
pub use compare::{compare_keys, compare_text, is_numeric};
pub use number::{json_float, text_of, text_of_float};
pub use sort::sort_by;

/// Whether PHP turns this key into a whole number when it is put in an array: `9` and `-9`, not `09`, `-0`, `+9`
/// or one too large for 64 bits.
pub fn is_int_key(key: &str) -> bool {
    let digits = key.strip_prefix('-').unwrap_or(key);
    let canonical = match digits.as_bytes() {
        [b'0'] => digits.len() == key.len(),
        [b'1'..=b'9', rest @ ..] => rest.iter().all(u8::is_ascii_digit),
        _ => false,
    };
    // PHP leaves the lowest 64-bit number as text too.
    canonical && key.parse::<i64>().is_ok_and(|number| number != i64::MIN)
}

/// Whether the key is this index, without making text of the index.
pub fn is_index(key: &str, index: usize) -> bool {
    match key.as_bytes() {
        [b'0'] => index == 0,
        [b'1'..=b'9', ..] => key.parse() == Ok(index),
        _ => false,
    }
}
