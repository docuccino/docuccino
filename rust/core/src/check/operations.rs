//! Every operation of a document, wherever one can be.

use super::{Finding, sorted};
use crate::document::METHODS;
use crate::map::Map;
use crate::pointer::child;
use crate::value::Value;
use std::collections::BTreeMap;

/// The members of a value that is an object, and none of any other.
pub fn members(value: Option<&Value>) -> impl Iterator<Item = (&String, &Value)> {
    value.and_then(Value::json_object).into_iter().flat_map(Map::iter)
}

/// Each operation with its pointer: those of the paths, the webhooks and the shared path items, then those in the
/// callbacks of the ones found, a level at a time.
pub fn operations(document: &Map) -> Vec<(String, &Map)> {
    let components = document.raw("components").and_then(Value::json_object);
    let mut containers: Vec<(String, &Value)> = [
        ("/paths", document.raw("paths")),
        ("/webhooks", document.raw("webhooks")),
        ("/components/pathItems", components.and_then(|components| components.raw("pathItems"))),
    ]
    .into_iter()
    .filter_map(|(at, container)| Some((at.to_owned(), container?)))
    .collect();

    let mut found = Vec::new();
    while !containers.is_empty() {
        let mut callbacks = Vec::new();
        for (at, container) in &containers {
            for (name, item) in members(Some(container)) {
                let Some(item) = item.json_object() else { continue };
                let at = child(at, name);
                for method in METHODS {
                    let Some(operation) = item.raw(method).and_then(Value::json_object) else { continue };
                    let at = format!("{at}/{method}");
                    let inner = members(operation.raw("callbacks")).filter(|(_, callback)| callback.json_object().is_some());
                    callbacks.extend(inner.map(|(name, callback)| (child(&format!("{at}/callbacks"), name), callback)));
                    found.push((at, operation));
                }
                for (method, operation) in members(item.raw("additionalOperations")) {
                    if let Some(operation) = operation.json_object() {
                        found.push((child(&format!("{at}/additionalOperations"), method), operation));
                    }
                }
            }
        }
        containers = callbacks;
    }
    found
}

pub fn duplicate_ids(document: &Map) -> Vec<String> {
    let mut seen: BTreeMap<&str, Vec<String>> = BTreeMap::new();
    for (at, operation) in operations(document) {
        if let Some(id) = operation.text("operationId") {
            seen.entry(id).or_default().push(at);
        }
    }
    let duplicates = seen.into_iter().filter(|(_, places)| places.len() > 1).map(|(id, mut places)| {
        places.sort();
        Finding {
            at: places.first().cloned().unwrap_or_default(),
            keyword: Some("operationId"),
            message: format!("\"{id}\" is used by {}", places.join(", ")),
            rule: None,
        }
    });
    sorted(duplicates.collect())
}
