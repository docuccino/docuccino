//! A Reference Object may carry nothing beside its `$ref` but what its version allows, and the published schema
//! does not refuse the rest. So every place that can hold one is walked.

use super::meta_schema::MetaSchema;
use super::operations::members;
use super::{Finding, sorted};
use crate::document::METHODS;
use crate::keywords::{Position, position_of};
use crate::map::Map;
use crate::pointer::child;
use crate::value::Value;

#[derive(Clone, Copy)]
enum Kind {
    Response,
    /// A parameter or a header.
    Parameter,
    RequestBody,
    MediaType,
    Callback,
    Leaf,
}

const BUCKETS: [(&str, Kind); 9] = [
    ("responses", Kind::Response),
    ("parameters", Kind::Parameter),
    ("examples", Kind::Leaf),
    ("requestBodies", Kind::RequestBody),
    ("headers", Kind::Parameter),
    ("securitySchemes", Kind::Leaf),
    ("links", Kind::Leaf),
    ("callbacks", Kind::Callback),
    ("mediaTypes", Kind::MediaType),
];

pub fn findings(schema: &MetaSchema, document: &Map) -> Vec<String> {
    let mut walk = Walk { schema, findings: Vec::new() };
    walk.document(document);
    sorted(walk.findings)
}

struct Walk<'a> {
    schema: &'a MetaSchema,
    findings: Vec<Finding>,
}

impl Walk<'_> {
    /// Whether the node is a Reference Object, having looked at what stands beside its `$ref`.
    fn is_reference(&mut self, node: &Map, at: &str) -> bool {
        if node.text("$ref").is_none() {
            return false;
        }
        for member in node.keys().filter(|member| !self.schema.beside_reference(member)) {
            let message = format!("a Reference Object cannot carry \"{member}\" beside its $ref");
            self.findings.push(Finding { at: child(at, member), keyword: None, message, rule: None });
        }
        true
    }

    fn document(&mut self, document: &Map) {
        let may_refer = self.schema.path_items_may_refer;
        for (name, item) in members(document.raw("paths")) {
            self.path_item(item, &child("/paths", name), false);
        }
        for (name, item) in members(document.raw("webhooks")) {
            self.path_item(item, &child("/webhooks", name), may_refer);
        }
        let Some(components) = document.raw("components").and_then(Value::json_object) else { return };
        for (bucket, kind) in BUCKETS {
            self.map(components.raw(bucket), &format!("/components/{bucket}"), kind);
        }
        for (name, item) in members(components.raw("pathItems")) {
            self.path_item(item, &child("/components/pathItems", name), may_refer);
        }
        for (name, schema) in members(components.raw("schemas")) {
            self.schema(Some(schema), &child("/components/schemas", name));
        }
    }

    fn path_item(&mut self, item: &Value, at: &str, may_refer: bool) {
        let Some(item) = item.json_object() else { return };
        if may_refer && self.is_reference(item, at) {
            return;
        }
        self.parameters(item, at);
        for method in METHODS {
            self.operation(item.raw(method), &format!("{at}/{method}"));
        }
        for (method, operation) in members(item.raw("additionalOperations")) {
            self.operation(Some(operation), &child(&format!("{at}/additionalOperations"), method));
        }
    }

    fn parameters(&mut self, node: &Map, at: &str) {
        if let Some(Value::List(parameters)) = node.raw("parameters") {
            for (index, parameter) in parameters.iter().enumerate() {
                self.slot(parameter, &format!("{at}/parameters/{index}"), Kind::Parameter);
            }
        }
    }

    fn operation(&mut self, operation: Option<&Value>, at: &str) {
        let Some(operation) = operation.and_then(Value::json_object) else { return };
        self.parameters(operation, at);
        if let Some(body) = operation.raw("requestBody") {
            self.slot(body, &format!("{at}/requestBody"), Kind::RequestBody);
        }
        for (status, response) in members(operation.raw("responses")).filter(|(status, _)| !status.starts_with("x-")) {
            self.slot(response, &child(&format!("{at}/responses"), status), Kind::Response);
        }
        self.map(operation.raw("callbacks"), &format!("{at}/callbacks"), Kind::Callback);
    }

    fn map(&mut self, map: Option<&Value>, at: &str, kind: Kind) {
        for (name, node) in members(map) {
            self.slot(node, &child(at, name), kind);
        }
    }

    fn slot(&mut self, node: &Value, at: &str, kind: Kind) {
        let Some(node) = node.json_object() else { return };
        if self.is_reference(node, at) {
            return;
        }
        let content = |walk: &mut Self| walk.map(node.raw("content"), &format!("{at}/content"), Kind::MediaType);
        match kind {
            Kind::Response => {
                self.map(node.raw("headers"), &format!("{at}/headers"), Kind::Parameter);
                self.map(node.raw("links"), &format!("{at}/links"), Kind::Leaf);
                content(self);
            }
            Kind::Parameter => {
                self.schema(node.raw("schema"), &format!("{at}/schema"));
                self.map(node.raw("examples"), &format!("{at}/examples"), Kind::Leaf);
                content(self);
            }
            Kind::RequestBody => content(self),
            Kind::MediaType => {
                self.schema(node.raw("schema"), &format!("{at}/schema"));
                self.schema(node.raw("itemSchema"), &format!("{at}/itemSchema"));
                self.map(node.raw("examples"), &format!("{at}/examples"), Kind::Leaf);
                self.encodings(node, at);
            }
            Kind::Callback => {
                for (expression, item) in node.iter().filter(|(expression, _)| !expression.starts_with("x-")) {
                    self.path_item(item, &child(at, expression), self.schema.path_items_may_refer);
                }
            }
            Kind::Leaf => {}
        }
    }

    /// An encoding has headers, and since 3.2 encodings of its own.
    fn encodings(&mut self, node: &Map, at: &str) {
        for (name, encoding) in members(node.raw("encoding")) {
            self.encoding(encoding, &child(&format!("{at}/encoding"), name));
        }
        if let Some(Value::List(encodings)) = node.raw("prefixEncoding") {
            for (index, encoding) in encodings.iter().enumerate() {
                self.encoding(encoding, &format!("{at}/prefixEncoding/{index}"));
            }
        }
        if let Some(encoding) = node.raw("itemEncoding") {
            self.encoding(encoding, &format!("{at}/itemEncoding"));
        }
    }

    fn encoding(&mut self, encoding: &Value, at: &str) {
        if let Some(encoding) = encoding.json_object() {
            self.map(encoding.raw("headers"), &format!("{at}/headers"), Kind::Parameter);
            self.encodings(encoding, at);
        }
    }

    /// In 3.0 a schema that is a `$ref` is a Reference Object. Later it is a schema with a keyword.
    fn schema(&mut self, schema: Option<&Value>, at: &str) {
        if !self.schema.is_30 {
            return;
        }
        let Some(schema) = schema.and_then(Value::json_object) else { return };
        if self.is_reference(schema, at) {
            return;
        }
        for (keyword, value) in schema.iter() {
            let Some(position) = position_of(keyword) else { continue };
            let at = child(at, keyword);
            match (position, value) {
                (Position::Schema, _) => self.schema(Some(value), &at),
                (Position::SchemaList, Value::List(branches)) => {
                    for (index, branch) in branches.iter().enumerate() {
                        self.schema(Some(branch), &format!("{at}/{index}"));
                    }
                }
                (Position::SchemaMap, _) => {
                    for (name, member) in members(Some(value)) {
                        self.schema(Some(member), &child(&at, name));
                    }
                }
                _ => {}
            }
        }
    }
}
