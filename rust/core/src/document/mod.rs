//! Reading a document: what is kept of it, and in what order, before any output is made.

mod model;
mod reached;
mod use_sites;

pub use model::read;
pub use reached::{drop_stranded, reached};
pub use use_sites::lift;

/// The operations a path item can have, in the order they are published.
pub const METHODS: [&str; 9] = ["get", "put", "post", "delete", "options", "head", "patch", "trace", "query"];
