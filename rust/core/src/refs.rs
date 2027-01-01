//! Following a `$ref` to another place in the same document.

use crate::map::Map;
use crate::pointer;
use crate::value::Value;

/// A chain of references longer than this is followed no further.
const MOST_HOPS: usize = 8;

pub struct Followed {
    /// What is at the end, or the reference itself where it leads nowhere.
    pub node: Map,
    /// The pointer to it, where there was a reference to follow.
    pub at: Option<String>,
    /// The reference that leads nowhere.
    pub dangling: Option<String>,
}

pub fn follow(document: &Value, node: Map) -> Followed {
    let (mut node, mut at) = (node, None);
    for _ in 0..MOST_HOPS {
        let Some(reference) = node.text("$ref").filter(|reference| reference.starts_with("#/")).map(str::to_owned) else {
            return Followed { node, at, dangling: None };
        };
        let steps: Vec<String> = reference.split('/').skip(1).map(pointer::unescape).collect();
        let landing = steps.iter().try_fold(document, |value, step| value.member(step));
        let Some(landing) = landing.filter(|landing| landing.is_array()) else {
            return Followed { node, at, dangling: Some(reference) };
        };
        node = landing.clone().into_array().unwrap_or_default();
        at = Some(steps.iter().map(|step| pointer::escape(step)).collect::<Vec<_>>().join("/"));
    }
    let dangling = node.text("$ref").map(str::to_owned);
    Followed { node, at, dangling }
}
