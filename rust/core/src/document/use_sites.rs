//! Where a use of a shared component keeps its `x-docuccino`.
//!
//! A `$ref` to a shared response or parameter may have no member beside it, so a published document keeps what is
//! known of each use on its operation, under `x-docuccino.uses`. The outputs want it back beside the `$ref`.

use super::METHODS;
use crate::map::Map;
use crate::pointer;
use crate::value::Value;
use std::collections::HashMap;

const KEY: &str = "uses";

/// How many `$ref`s in a row are followed.
const MAX_HOPS: usize = 8;

/// From beside each `$ref` to the operation, as a document is published.
pub fn lift(document: Map) -> Map {
    let targets = Targets::of(&document);
    each_operation(document, |operation| lift_operation(operation, &targets))
}

/// From the operation to beside each `$ref`.
pub fn lower(document: Map) -> Map {
    let targets = Targets::of(&document);
    each_operation(document, |operation| lower_operation(operation, &targets))
}

/// The location and name of every parameter an operation refers to, by the `$ref`. Read before the document is
/// changed, so that it need not be copied.
struct Targets(HashMap<String, Option<(String, String)>>);

impl Targets {
    fn of(document: &Map) -> Self {
        let mut found = HashMap::new();
        visit_operations(document, &mut |operation| {
            for parameter in operation.raw("parameters").into_iter().flat_map(Value::items) {
                let reference = parameter.as_map().and_then(|parameter| parameter.text("$ref"));
                if let Some(reference) = reference.filter(|reference| reference.starts_with("#/"))
                    && !found.contains_key(reference)
                {
                    found.insert(reference.to_owned(), follow(document, reference).and_then(location_and_name));
                }
            }
        });
        Self(found)
    }

    /// Of a parameter that is a `$ref`. One pointing outside the document is asked for its own location and name.
    fn of_use(&self, parameter: &Map) -> Option<(String, String)> {
        let reference = parameter.text("$ref")?;
        if reference.starts_with("#/") { self.0.get(reference).cloned().flatten() } else { location_and_name(parameter) }
    }
}

fn location_and_name(parameter: &Map) -> Option<(String, String)> {
    Some((parameter.text("in")?.to_owned(), parameter.text("name")?.to_owned()))
}

/// What a `$ref` lands on, following the ones it finds there. Nothing where the chain is broken or too long.
fn follow<'a>(document: &'a Map, reference: &str) -> Option<&'a Map> {
    let mut path = reference.strip_prefix("#/")?;
    for _ in 0..MAX_HOPS {
        let mut steps = path.split('/').map(pointer::unescape);
        let mut node = document.raw(&steps.next()?)?;
        for step in steps {
            node = match node {
                Value::Map(map) => map.raw(&step)?,
                Value::List(items) => items.iter().enumerate().find(|(index, _)| crate::php::is_index(&step, *index))?.1,
                _ => return None,
            };
        }
        // A list is found too, and has no name for a parameter to give.
        let node = node.as_map()?;
        match node.text("$ref").and_then(|next| next.strip_prefix("#/")) {
            Some(next) => path = next,
            None => return Some(node),
        }
    }
    None
}

fn visit_operations<'a>(document: &'a Map, visit: &mut impl FnMut(&'a Map)) {
    fn path_items<'a>(items: &'a Value, visit: &mut impl FnMut(&'a Map)) {
        for item in items.items().filter_map(Value::as_map) {
            let more = item.raw("additionalOperations").into_iter().flat_map(Value::items);
            for operation in METHODS.iter().filter_map(|method| item.raw(method)).chain(more).filter_map(Value::as_map) {
                for callback in operation.raw("callbacks").into_iter().flat_map(Value::items) {
                    path_items(callback, visit);
                }
                visit(operation);
            }
        }
    }
    let shared = document.raw("components").and_then(Value::as_map).and_then(|components| components.raw("pathItems"));
    for items in [document.raw("paths"), document.raw("webhooks"), shared].into_iter().flatten() {
        path_items(items, visit);
    }
}

fn each_operation(mut document: Map, change: impl Fn(&mut Map)) -> Map {
    fn path_items(items: &mut Value, change: &impl Fn(&mut Map)) {
        for item in items.items_mut() {
            let Value::Map(item) = item else { continue };
            for method in METHODS {
                if let Some(Value::Map(body)) = item.raw_mut(method) {
                    operation(body, change);
                }
            }
            for body in item.raw_mut("additionalOperations").into_iter().flat_map(Value::items_mut) {
                if let Value::Map(body) = body {
                    operation(body, change);
                }
            }
        }
    }
    fn operation(operation: &mut Map, change: &impl Fn(&mut Map)) {
        for callback in operation.raw_mut("callbacks").into_iter().flat_map(Value::items_mut) {
            path_items(callback, change);
        }
        change(operation);
    }
    for section in ["paths", "webhooks"] {
        if let Some(items) = document.raw_mut(section) {
            path_items(items, &change);
        }
    }
    if let Some(Value::Map(components)) = document.raw_mut("components")
        && let Some(items) = components.raw_mut("pathItems")
    {
        path_items(items, &change);
    }
    document
}

/// The array under a key as a map; empty where there is none.
fn array_at(from: &Map, key: &str) -> Map {
    from.raw(key).filter(|value| value.is_array()).cloned().and_then(Value::into_array).unwrap_or_default()
}

fn is_use(node: &Value) -> bool {
    node.as_map().is_some_and(|node| node.text("$ref").is_some() && node.has("x-docuccino"))
}

fn lift_operation(operation: &mut Map, targets: &Targets) {
    let uses_here = |key: &str| operation.raw(key).into_iter().flat_map(Value::items).any(is_use);
    if !uses_here("responses") && !uses_here("parameters") {
        return;
    }

    let mut extension = array_at(operation, "x-docuccino");
    let uses = array_at(&extension, KEY);
    let mut used_responses = array_at(&uses, "responses");
    let mut used_parameters = array_at(&uses, "parameters");
    let mut moved = false;

    let mut responses = array_at(operation, "responses");
    let statuses: Vec<String> = responses.keys().cloned().collect();
    for status in statuses {
        if let Some(response) = responses.raw_mut(&status).filter(|response| is_use(response))
            && let Value::Map(response) = response
        {
            used_responses.set(status, response.take("x-docuccino").unwrap_or_default());
            moved = true;
        }
    }

    let mut parameters = operation.raw("parameters").cloned().unwrap_or_default();
    for parameter in parameters.items_mut().filter(|parameter| is_use(parameter)) {
        let Value::Map(parameter) = parameter else { continue };
        let Some((location, name)) = targets.of_use(parameter) else { continue };
        let mut named = array_at(&used_parameters, &location);
        // Two uses of one parameter cannot both have its name; the second keeps its own beside it.
        if !named.has(&name) {
            named.set(name, parameter.take("x-docuccino").unwrap_or_default());
            used_parameters.set(location, named);
            moved = true;
        }
    }
    if !moved {
        return;
    }

    operation.set("responses", responses);
    if parameters.is_array() && !parameters.is_empty() {
        operation.set("parameters", parameters);
    }
    let mut lifted = Map::new();
    for (key, used) in [("responses", used_responses), ("parameters", used_parameters)] {
        if !used.is_empty() {
            lifted.set(key, used);
        }
    }
    lifted.fill_from(uses);
    extension.set(KEY, lifted);
    operation.set("x-docuccino", extension);
}

fn lower_operation(operation: &mut Map, targets: &Targets) {
    let mut extension = array_at(operation, "x-docuccino");
    if !extension.raw(KEY).is_some_and(Value::is_array) {
        return;
    }
    let uses = array_at(&extension, KEY);

    let published = array_at(&uses, "responses");
    let mut left_responses = Map::new();
    let mut responses = array_at(operation, "responses");
    for (status, member) in published {
        match responses.raw_mut(&status) {
            Some(Value::Map(response)) if response.text("$ref").is_some() => put_first(response, member),
            _ => left_responses.set(status, member),
        }
    }

    let mut by_location = array_at(&uses, "parameters");
    let mut parameters = operation.raw("parameters").cloned().unwrap_or_default();
    for parameter in parameters.items_mut() {
        let Value::Map(parameter) = parameter else { continue };
        let Some((location, name)) = targets.of_use(parameter) else { continue };
        let mut named = array_at(&by_location, &location);
        if let Some(member) = named.take(&name) {
            put_first(parameter, member);
            by_location.set(location, named);
        }
    }

    if !responses.is_empty() {
        operation.set("responses", responses);
    }
    if parameters.is_array() && !parameters.is_empty() {
        operation.set("parameters", parameters);
    }

    // What found no `$ref` to stand beside stays where it was published.
    by_location.retain(|_, names| names.is_array() && !names.is_empty());
    let mut left = Map::new();
    for (key, uses) in [("responses", left_responses), ("parameters", by_location)] {
        if !uses.is_empty() {
            left.set(key, uses);
        }
    }
    if left.is_empty() {
        extension.take(KEY);
    } else {
        extension.set(KEY, left);
    }
    if extension.is_empty() {
        operation.take("x-docuccino");
    } else {
        operation.set("x-docuccino", extension);
    }
}

/// `['x-docuccino' => $member] + $node`.
fn put_first(node: &mut Map, member: Value) {
    let mut out = Map::new().with("x-docuccino", member);
    out.fill_from(std::mem::take(node));
    *node = out;
}
