//! Restates a document read at OpenAPI 3.0 in the meaning of 3.2, where `nullable`, a true `exclusiveMinimum` and
//! a member beside a `$ref` say something else or nothing.

use crate::diagnostic::Diagnostic;
use crate::document::METHODS;
use crate::json;
use crate::keywords::{Position, is_annotation, position_of};
use crate::map::Map;
use crate::pointer::child;
use crate::value::Value;
use std::collections::HashMap;

#[derive(Clone, Copy, PartialEq, Eq)]
enum Kind {
    Document,
    Components,
    PathItem,
    Operation,
    Parameter,
    Header,
    RequestBody,
    Response,
    MediaType,
    Encoding,
    Callback,
    Schema,
    /// An example, a link or a security scheme: nothing below it holds a schema.
    Leaf,
}

#[derive(Clone, Copy)]
enum Shape {
    One,
    List,
    Map,
    /// A map whose `x-` members are extensions and not names.
    ExtensibleMap,
}

fn children(kind: Kind) -> &'static [(&'static str, Shape, Kind)] {
    use Shape::{ExtensibleMap, List, Map, One};
    match kind {
        Kind::Document => {
            &[("paths", ExtensibleMap, Kind::PathItem), ("webhooks", Map, Kind::PathItem), ("components", One, Kind::Components)]
        }
        Kind::Components => &[
            ("schemas", Map, Kind::Schema),
            ("responses", Map, Kind::Response),
            ("parameters", Map, Kind::Parameter),
            ("examples", Map, Kind::Leaf),
            ("requestBodies", Map, Kind::RequestBody),
            ("headers", Map, Kind::Header),
            ("securitySchemes", Map, Kind::Leaf),
            ("links", Map, Kind::Leaf),
            ("callbacks", Map, Kind::Callback),
            ("pathItems", Map, Kind::PathItem),
        ],
        Kind::PathItem => &[("parameters", List, Kind::Parameter)],
        Kind::Operation => &[
            ("parameters", List, Kind::Parameter),
            ("requestBody", One, Kind::RequestBody),
            ("responses", ExtensibleMap, Kind::Response),
            ("callbacks", Map, Kind::Callback),
        ],
        Kind::RequestBody => &[("content", Map, Kind::MediaType)],
        Kind::Response => &[("headers", Map, Kind::Header), ("content", Map, Kind::MediaType), ("links", Map, Kind::Leaf)],
        Kind::Parameter | Kind::Header => {
            &[("schema", One, Kind::Schema), ("content", Map, Kind::MediaType), ("examples", Map, Kind::Leaf)]
        }
        Kind::MediaType => &[("schema", One, Kind::Schema), ("encoding", Map, Kind::Encoding), ("examples", Map, Kind::Leaf)],
        Kind::Encoding => &[("headers", Map, Kind::Header)],
        Kind::Callback | Kind::Schema | Kind::Leaf => &[],
    }
}

pub fn upgrade(document: Map, for_30: bool, diagnostics: &mut Vec<Diagnostic>) -> Map {
    // `3.0`, `3.0.3`, and PHP's `$` also lets one newline follow.
    let is_30 = document
        .text("openapi")
        .and_then(|version| version.strip_prefix("3.0"))
        .is_some_and(|rest| rest.is_empty() || rest == "\n" || rest.starts_with('.'));
    if is_30 { Upgrade { for_30, diagnostics }.object(Kind::Document, document, "#") } else { document }
}

struct Upgrade<'a> {
    for_30: bool,
    diagnostics: &'a mut Vec<Diagnostic>,
}

/// How many levels lie under each member of a schema, since wrapping one may nest it too deep to write.
type Heights = HashMap<String, usize>;

impl Upgrade<'_> {
    fn object(&mut self, kind: Kind, mut node: Map, at: &str) -> Map {
        if kind == Kind::Schema {
            return self.schema(node, at).0;
        }
        let may_refer =
            !matches!(kind, Kind::Document | Kind::Components | Kind::PathItem | Kind::Operation | Kind::MediaType | Kind::Encoding);
        if may_refer && node.text("$ref").is_some() {
            return self.reference(node, at);
        }
        if kind == Kind::Callback {
            return self.map(Kind::PathItem, node, at, true);
        }
        for (member, shape, kind) in children(kind) {
            node.change_array(member, |value| self.child(*shape, *kind, value, &child(at, member)));
        }
        if kind == Kind::PathItem {
            for method in METHODS {
                node.change_array(method, |value| self.child(Shape::One, Kind::Operation, value, &child(at, method)));
            }
        }
        node
    }

    fn child(&mut self, shape: Shape, kind: Kind, value: Value, at: &str) -> Value {
        if let Shape::List = shape {
            let items = value.into_items().into_iter().enumerate().map(|(index, item)| match item.is_array() {
                true => self.object(kind, item.into_array().unwrap_or_default(), &child(at, &index.to_string())).into(),
                false => item,
            });
            return Value::List(items.collect());
        }
        let map = value.into_array().unwrap_or_default();
        match shape {
            Shape::One => self.object(kind, map, at),
            Shape::ExtensibleMap => self.map(kind, map, at, true),
            _ => self.map(kind, map, at, false),
        }
        .into()
    }

    fn map(&mut self, kind: Kind, mut map: Map, at: &str, extensible: bool) -> Map {
        for (name, member) in map.iter_mut() {
            if !(extensible && name.starts_with("x-")) && member.is_array() {
                let node = std::mem::take(member).into_array().unwrap_or_default();
                *member = self.object(kind, node, &child(at, name)).into();
            }
        }
        map
    }

    fn reference(&mut self, mut node: Map, at: &str) -> Map {
        let dropped: Vec<String> = node.keys().filter(|key| matches!(key.as_str(), "summary" | "description")).cloned().collect();
        if !dropped.is_empty() {
            dropped.iter().for_each(|key| drop(node.take(key)));
            self.diagnostics.push(Diagnostic::info(
                "upgrade.ref-siblings",
                format!("Dropped `{}` beside the reference at {at}: the document is OpenAPI 3.0, which ignores a `$ref` sibling, so the referenced component's own wording is what it says.", dropped.join("` and `")),
            ));
        }
        node
    }

    /// The schema restated, and its height.
    fn schema(&mut self, mut schema: Map, at: &str) -> (Map, usize) {
        if schema.text("$ref").is_some() {
            let schema = self.schema_reference(schema, at);
            let height = height_of(&schema);
            return (schema, height);
        }
        let mut heights = Heights::new();
        for (keyword, value) in schema.iter_mut() {
            let position = if value.is_array() { position_of(keyword) } else { None };
            let below = match position {
                Some(Position::Schema) => {
                    let (inner, height) = self.schema(std::mem::take(value).into_array().unwrap_or_default(), &child(at, keyword));
                    *value = inner.into();
                    height
                }
                Some(Position::SchemaMap | Position::SchemaList) => {
                    if position == Some(Position::SchemaList) {
                        *value = Value::List(std::mem::take(value).into_items());
                    }
                    let mut deepest = 0;
                    let mut members = std::mem::take(value).into_array().unwrap_or_default();
                    for (name, member) in members.iter_mut().filter(|(_, member)| member.is_array()) {
                        let inner = std::mem::take(member).into_array().unwrap_or_default();
                        let (inner, height) = self.schema(inner, &child(&child(at, keyword), name));
                        *member = inner.into();
                        deepest = deepest.max(height);
                    }
                    *value = members.into();
                    deepest + 1
                }
                _ => height(value),
            };
            heights.insert(keyword.clone(), below);
        }
        self.nullable(exclusive_bounds(schema), heights, at)
    }

    fn schema_reference(&mut self, mut schema: Map, at: &str) -> Map {
        let dropped: Vec<String> = schema.keys().filter(|key| *key != "$ref" && !key.starts_with("x-")).cloned().collect();
        if !dropped.is_empty() {
            dropped.iter().for_each(|key| drop(schema.take(key)));
            self.diagnostics.push(Diagnostic::info(
                "upgrade.ref-siblings",
                format!("Dropped `{}` beside the `$ref` at {at}: the document is OpenAPI 3.0, which ignores a `$ref` sibling, so the schema it references is all it says there.", dropped.join("`, `")),
            ));
        }
        schema
    }

    fn nullable(&mut self, mut schema: Map, mut heights: Heights, at: &str) -> (Map, usize) {
        let nullable = matches!(schema.raw("nullable"), Some(Value::Bool(true)));
        if matches!(schema.raw("nullable"), Some(Value::Bool(_))) {
            schema.take("nullable");
        }
        if !nullable {
            return measured(schema, &heights);
        }
        if !schema.has("type") {
            if self.for_30 {
                return measured(Map::overlaid([schema, Map::new().with("nullable", true)]), &heights);
            }
            return self.untyped_nullable(schema, heights, at);
        }
        let with_null = |types: Vec<Value>| Value::List(types.into_iter().chain([Value::from("null")]).collect());
        match schema.raw("type").cloned() {
            Some(Value::Text(name)) if name != "null" => {
                schema.set("type", with_null(vec![name.into()]));
                heights.insert("type".to_owned(), 1);
            }
            Some(types) if types.is_array() && !types.items().any(|name| name.as_str() == Some("null")) => {
                schema.set("type", with_null(types.into_items()));
            }
            _ => {}
        }
        measured(schema, &heights)
    }

    /// `nullable: true` with no type beside it, which 3.0's text gives no effect and its code generators do.
    fn untyped_nullable(&mut self, schema: Map, heights: Heights, at: &str) -> (Map, usize) {
        let (mut whole, mut branch) = (Map::new(), Map::new());
        for (keyword, value) in schema {
            let part = if keyword.starts_with("x-") || is_annotation(&keyword) { &mut whole } else { &mut branch };
            part.set(keyword, value);
        }
        if branch.is_empty() {
            return measured(whole, &heights);
        }

        let only = branch.raw("allOf").filter(|all| branch.len() == 1 && all.is_array() && all.len() == 1);
        let only = only.and_then(|all| all.items().next()).filter(|only| only.is_array()).cloned();
        let wrapper = match only {
            Some(_) => heights.get("allOf").copied().unwrap_or(0),
            None => 2 + deepest(&branch, &heights),
        };
        if at.matches('/').count() + 1 + wrapper.max(2) > json::MAX_DEPTH {
            self.diagnostics.push(Diagnostic::warning(
                "upgrade.nullable-too-deep",
                format!("Read the schema at {at}, which has `nullable: true` and no `type`, as admitting any value: admitting null beside what it asserts would nest the document more than {} levels deep, past what can be written out.", json::MAX_DEPTH),
            ));
            return measured(whole, &heights);
        }
        self.diagnostics.push(Diagnostic::info(
            "upgrade.nullable-without-type",
            format!("Read `nullable: true` at {at}, which stands beside no `type`, as admitting null: the document is OpenAPI 3.0, whose text from 3.0.3 gives it no effect there while 3.0 code generators read it as nullable, so the wider reading is the one published."),
        ));
        let height = 1 + deepest(&whole, &heights).max(wrapper.max(2));
        let null = Map::new().with("type", "null").into();
        let any_of = vec![only.unwrap_or_else(|| branch.into()), null];
        (Map::overlaid([whole, Map::new().with("anyOf", any_of)]), height)
    }
}

/// 3.0 qualifies a bound with a flag beside it; 3.1 and later state the exclusive bound itself.
fn exclusive_bounds(mut schema: Map) -> Map {
    for (exclusive, bound) in [("exclusiveMinimum", "minimum"), ("exclusiveMaximum", "maximum")] {
        let Some(Value::Bool(qualifies)) = schema.raw(exclusive) else { continue };
        let qualifies = *qualifies;
        schema.take(exclusive);
        if qualifies && schema.raw(bound).is_some_and(Value::is_number) {
            let value = schema.take(bound).unwrap_or_default();
            schema.set(exclusive, value);
        }
    }
    schema
}

fn deepest(schema: &Map, heights: &Heights) -> usize {
    schema.keys().filter_map(|keyword| heights.get(keyword)).copied().max().unwrap_or(0)
}

fn measured(schema: Map, heights: &Heights) -> (Map, usize) {
    let height = 1 + deepest(&schema, heights);
    (schema, height)
}

fn height(value: &Value) -> usize {
    match value {
        Value::List(items) => 1 + items.iter().map(height).max().unwrap_or(0),
        Value::Map(map) | Value::Object(map) => height_of(map),
        _ => 0,
    }
}

fn height_of(map: &Map) -> usize {
    1 + map.values().map(height).max().unwrap_or(0)
}
