//! JSON in and out.

mod read;
mod write;

pub use read::{ReadError, read};
pub use write::{MAX_DEPTH, Refusal, compact, stable, write};
