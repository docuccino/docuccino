//! OpenAPI 3.2: the document with everything of Docuccino's own taken off.

use super::{Options, upgrade30};
use crate::diagnostic::Diagnostic;
use crate::document::{drop_stranded, reached};
use crate::keywords::{holds_data, name_map};
use crate::map::Map;
use crate::value::Value;

/// `for_30` says that a 3.0 output is being made, for which less of a 3.0 document need be restated.
pub fn make(document: Map, options: &Options, for_30: bool, diagnostics: &mut Vec<Diagnostic>) -> Map {
    let mut document = upgrade30::upgrade(document, for_30, diagnostics);
    // An artifact from before UIR 2.0 states both at its root, where OpenAPI has no place for either.
    document.take("$schema");
    document.take("uir");
    document.set("openapi", "3.2.0");

    let before = reached(&document);
    let stripped = strip(document.into(), options, None, false).into_array().unwrap_or_default();
    drop_stranded(&before, stripped)
}

/// Takes `x-docuccino` off every node. A node *named* `x-docuccino` in a map of names stays, as does data.
fn strip(node: Value, options: &Options, names: Option<&str>, in_schema: bool) -> Value {
    let mut map = match node {
        Value::Map(map) => map,
        Value::List(items) => return Value::List(items.into_iter().map(|item| strip(item, options, None, in_schema)).collect()),
        other => return other,
    };
    let extension = if names.is_none() { map.take("x-docuccino") } else { None };

    for (key, value) in map.iter_mut() {
        if !value.is_array() || holds_data(key, value, names) {
            continue;
        }
        let schema = match names {
            None => matches!(key.as_str(), "schema" | "itemSchema"),
            Some(names) => names == "schemas",
        };
        *value = strip(std::mem::take(value), options, name_map(key, names), in_schema || schema);
    }

    // A Reference Object may carry nothing beside its `$ref`; a schema may.
    if let Some(Value::Map(extension)) = extension
        && (in_schema || map.text("$ref").is_none())
    {
        if options.keep_ids
            && let Some(id) = extension.text("id")
        {
            map.set("x-docuccino-id", id);
        }
        if let Some(key) = &options.mock_faker_key
            && let Some(faker) = extension.raw("mock").and_then(Value::as_map).and_then(|mock| mock.text("faker"))
        {
            map.set(key.as_str(), faker);
        }
    }
    map.into()
}
