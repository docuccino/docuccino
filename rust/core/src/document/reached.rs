//! Components nothing refers to any more once an output has dropped the thing that did.

use crate::keywords::{holds_data, name_map};
use crate::map::Map;
use crate::pointer;
use crate::value::Value;
use std::collections::HashSet;

/// The components a document reaches from outside `components`, as section and name.
pub type Reached = HashSet<(String, String)>;

pub fn reached(document: &Map) -> Reached {
    let components = document.raw("components").and_then(Value::as_map);
    let mut pending = Vec::new();
    for (key, value) in document.iter().filter(|(key, _)| *key != "components") {
        member_references(key, value, None, None, &mut pending);
    }

    let mut reached = Reached::new();
    while let Some(reference) = pending.pop() {
        let Some(at) = component_at(reference) else { continue };
        if reached.contains(&at) {
            continue;
        }
        let body = components.and_then(|components| components.raw(&at.0)).and_then(|section| member(section, &at.1));
        reached.insert(at);
        if let Some(body) = body.filter(|body| body.is_array()) {
            references(body, None, None, &mut pending);
        }
    }
    reached
}

/// Takes out of `after` every component that was reached before a change and is not since. One that nothing
/// referred to before either is the author's to keep. A security scheme is used by its name and not by a `$ref`.
pub fn drop_stranded(before: &Reached, mut after: Map) -> Map {
    if !after.raw("components").is_some_and(|components| components.is_array() && !components.is_empty()) {
        return after;
    }
    let now = reached(&after);
    let components = after.raw_mut("components").map(std::mem::take).unwrap_or_default();
    let mut components = components.into_array().unwrap_or_default();

    let sections: Vec<String> = components.keys().filter(|section| *section != "securitySchemes").cloned().collect();
    for section in sections {
        let Some(bucket) = components.raw_mut(&section).filter(|bucket| bucket.is_array() && !bucket.is_empty()) else { continue };
        let mut kept = std::mem::take(bucket).into_array().unwrap_or_default();
        kept.retain(|name, _| {
            let at = (section.clone(), name.clone());
            !before.contains(&at) || now.contains(&at)
        });
        if kept.is_empty() {
            components.take(&section);
        } else {
            components.set(section, kept);
        }
    }
    if components.is_empty() {
        after.take("components");
    } else {
        after.set("components", components);
    }
    after
}

fn component_at(reference: &str) -> Option<(String, String)> {
    let mut steps = reference.strip_prefix("#/components/")?.splitn(3, '/');
    let (section, name) = (steps.next()?, steps.next()?);
    (!section.is_empty() && !name.is_empty()).then(|| (pointer::unescape(section), pointer::unescape(name)))
}

fn member<'a>(section: &'a Value, name: &str) -> Option<&'a Value> {
    match section {
        Value::Map(map) => map.raw(name),
        Value::List(items) => items.iter().enumerate().find(|(index, _)| crate::php::is_index(name, *index)).map(|(_, item)| item),
        _ => None,
    }
}

/// Every `$ref` in a node, and every one an extension of ours holds. `names` is the map of names the node is, if
/// it is one; `extension` is the member the node is inside an `x-` member as, if it is.
fn references<'a>(node: &'a Value, names: Option<&str>, extension: Option<&Value>, out: &mut Vec<&'a str>) {
    match node {
        Value::List(items) => {
            for (index, item) in items.iter().enumerate() {
                member_references(&index.to_string(), item, names, extension.map(|_| node), out);
            }
        }
        Value::Map(map) | Value::Object(map) => {
            for (key, value) in map.iter() {
                member_references(key, value, names, extension.map(|_| node), out);
            }
        }
        _ => {}
    }
}

fn member_references<'a>(key: &str, value: &'a Value, names: Option<&str>, within: Option<&Value>, out: &mut Vec<&'a str>) {
    if let Value::Text(text) = value {
        // An overridden `$ref` in a provenance record: `{"field": "$ref", "value": "#/…"}`.
        let overridden = || {
            let record = within.and_then(Value::json_object);
            key == "value" && record.is_some_and(|record| record.text("field") == Some("$ref"))
        };
        if (names.is_none() && key == "$ref") || overridden() {
            out.push(text);
        }
        return;
    }
    if !value.is_array() && value.json_object().is_none() {
        return;
    }
    if within.is_none() && holds_data(key, value, names) {
        if key.starts_with("x-") {
            references(value, None, Some(value), out);
        }
        return;
    }
    if names.is_none()
        && key == "discriminator"
        && let Some(mapping) = value.json_object().and_then(|discriminator| discriminator.raw("mapping"))
    {
        let targets: Box<dyn Iterator<Item = &Value>> = match mapping {
            Value::Object(map) => Box::new(map.values()),
            other => other.items(),
        };
        out.extend(targets.filter_map(Value::as_str));
    }
    let names = if within.is_some() { None } else { name_map(key, names) };
    references(value, names, within.map(|_| value), out);
}
