//! The schema of a workflow's inputs, with its empty objects written as objects.

use crate::keywords::{Position, position_of};
use crate::map::Map;
use crate::value::Value;

/// What the members of a node are.
#[derive(Clone, Copy, PartialEq, Eq)]
enum Members {
    Keywords,
    /// Names, each with a schema.
    Names,
    Schemas,
}

/// An array with nothing in it says neither whether it is a list nor whether it is an object, but where it stands
/// does: `properties` is an object and `required` is a list.
pub fn with_empty_objects(schema: Map) -> Value {
    spelled(schema, Members::Keywords).into()
}

fn spelled(mut node: Map, members: Members) -> Map {
    for (key, value) in node.iter_mut() {
        let is_array = value.is_array();
        if !is_array && value.json_object().is_none() {
            continue;
        }
        let inner = std::mem::take(value).into_members().unwrap_or_default();
        let inner = match members {
            Members::Keywords => match members_of(key) {
                Some(members) => spelled(inner, members),
                None => inner,
            },
            _ => spelled(inner, Members::Keywords),
        };
        let position = if members == Members::Keywords { position_of(key) } else { None };
        let is_map =
            matches!(position, Some(Position::SchemaMap | Position::StringListMap)) || (members == Members::Keywords && key == "mapping");
        let is_object =
            is_map || (inner.is_empty() && (members != Members::Keywords || position.is_some_and(|at| at != Position::SchemaList)));
        *value = if is_object || !is_array { Value::Object(inner) } else { inner.into() };
    }
    node
}

/// What the value of a keyword holds, or nothing where it is data, and published as it stands.
fn members_of(keyword: &str) -> Option<Members> {
    if matches!(keyword, "const" | "default" | "enum" | "example" | "examples") || keyword.starts_with("x-") {
        return None;
    }
    match position_of(keyword) {
        Some(Position::SchemaMap) => Some(Members::Names),
        Some(Position::SchemaList) => Some(Members::Schemas),
        Some(Position::StringListMap) => None,
        _ if matches!(keyword, "dependencies" | "$slots" | "slots") => Some(Members::Names),
        _ => Some(Members::Keywords),
    }
}
