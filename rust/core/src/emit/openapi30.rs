//! OpenAPI 3.0: 3.1 with JSON Schema 2020-12 said in the older dialect, and what cannot be said left out.

use super::copies::{Copies, Part, Use};
use super::{Options, openapi31};
use crate::check;
use crate::diagnostic::Diagnostic;
use crate::document::{drop_stranded, reached};
use crate::json::Refusal;
use crate::keywords::{Position, position_of, types_of};
use crate::map::Map;
use crate::pointer::{child, unescape};
use crate::value::Value;
use std::collections::HashMap;

/// Keywords of 2020-12 that 3.0 lacks, in the order their loss is reported.
const UNSUPPORTED: [&str; 21] = [
    "$anchor",
    "$defs",
    "$id",
    "$schema",
    "additionalItems",
    "contains",
    "contentMediaType",
    "contentSchema",
    "definitions",
    "dependentRequired",
    "dependentSchemas",
    "else",
    "if",
    "maxContains",
    "minContains",
    "patternProperties",
    "prefixItems",
    "propertyNames",
    "then",
    "unevaluatedItems",
    "unevaluatedProperties",
];

const KEEP_NEWER: &str = "Keep the 3.1 or 3.2 artifact for consumers that validate against the full constraint.";

/// What the keys of a node are, and so how to read what is under them.
#[derive(Clone, Copy, PartialEq, Eq)]
enum Kind {
    Fields,
    PathItem,
    Names,
    ExtensibleNames,
    PathItems,
    Callbacks,
    Links,
    Link,
    Schema,
    SchemaMap,
}

pub fn make(document: Map, options: &Options, diagnostics: &mut Vec<Diagnostic>) -> Result<Map, Refusal> {
    let mut document = openapi31::make(document, options, true, diagnostics)?;
    document.set("openapi", "3.0.4");
    document.take("jsonSchemaDialect");
    info(&mut document, diagnostics);
    let mut document = without_webhooks(document, diagnostics);

    let mut downlevel = Downlevel {
        path_items: Map::new(),
        copies: Copies::new(HashMap::new(), true),
        schemes: Vec::new(),
        inlining: Vec::new(),
        diagnostics,
    };
    downlevel.components(&mut document);
    let made = downlevel.walk(document.into(), "#", Kind::Fields).into_array().unwrap_or_default();
    downlevel.copies.result(made)
}

fn info(document: &mut Map, diagnostics: &mut Vec<Diagnostic>) {
    document.change_array("info", |info| {
        let mut info = info.into_array().unwrap_or_default();
        if info.get("summary").is_some() {
            info.take("summary");
            diagnostics.push(
                Diagnostic::warning("downlevel.info-summary", "Dropped `info.summary` (#/info/summary), which OpenAPI 3.0 does not define.")
                    .help("Lead `info.description` with the same sentence if 3.0 consumers need it."),
            );
        }
        info.change_array("license", |license| {
            let mut license = license.into_array().unwrap_or_default();
            if let Some(identifier) = license.text("identifier").map(str::to_owned) {
                license.take("identifier");
                diagnostics.push(if license.get("url").is_some() {
                    Diagnostic::warning("downlevel.license-identifier", format!("Dropped the SPDX `info.license.identifier` \"{identifier}\"; OpenAPI 3.0 keeps only the existing `url`."))
                } else {
                    license.set("url", format!("https://spdx.org/licenses/{identifier}"));
                    Diagnostic::info("downlevel.license-identifier", format!("Rewrote the SPDX `info.license.identifier` \"{identifier}\" as `info.license.url`, which is how OpenAPI 3.0 names a license."))
                });
            }
            license.into()
        });
        info.into()
    });
}

fn without_webhooks(mut document: Map, diagnostics: &mut Vec<Diagnostic>) -> Map {
    if document.get("webhooks").is_none() {
        return document;
    }
    let before = reached(&document);
    let mut webhooks = document.take("webhooks").and_then(Value::into_array).unwrap_or_default();
    webhooks.sort_keys();
    let names: Vec<&str> = webhooks.keys().map(String::as_str).collect();
    let named = if names.is_empty() { String::new() } else { format!(": {}", names.join(", ")) };
    diagnostics.push(
        Diagnostic::warning("downlevel.webhooks", format!("Dropped `webhooks` (#/webhooks), which OpenAPI 3.0 does not define{named}."))
            .help("Keep the 3.1 or 3.2 artifact for consumers that need the webhook contract."),
    );
    drop_stranded(&before, document)
}

struct Downlevel<'a> {
    /// `components.pathItems`, which 3.0 lacks. Each is written out where a `$ref` names it.
    path_items: Map,
    copies: Copies,
    /// Security schemes 3.0 lacks. A requirement naming one goes with it.
    schemes: Vec<String>,
    /// The shared path items being written out now, so one that holds itself is not written for ever.
    inlining: Vec<String>,
    diagnostics: &'a mut Vec<Diagnostic>,
}

/// Where a `$ref` to a shared path item leads.
enum Inlined {
    Item(Map),
    Missing,
    Cycle,
}

impl Downlevel<'_> {
    fn components(&mut self, document: &mut Map) {
        document.change_array("components", |components| {
            let mut components = components.into_array().unwrap_or_default();
            if components.get("pathItems").is_some() {
                self.path_items = components.take("pathItems").and_then(Value::into_array).unwrap_or_default();
                self.copies = Copies::new(self.path_items.iter().filter_map(|(name, item)| Some((name.clone(), part(item)?))).collect(), true);
                self.diagnostics.push(Diagnostic::info(
                    "downlevel.component-path-items",
                    "Dropped `components.pathItems` (#/components/pathItems), which OpenAPI 3.0 does not define; each path item a `$ref` names is inlined where it stands.",
                ));
            }
            components.change_array("securitySchemes", |schemes| {
                let mut schemes = schemes.into_array().unwrap_or_default();
                schemes.retain(|name, scheme| {
                    let dropped = scheme.as_map().is_some_and(|scheme| scheme.text("type") == Some("mutualTLS"));
                    if dropped {
                        self.schemes.push(name.clone());
                        self.diagnostics.push(
                            Diagnostic::warning("downlevel.mutual-tls", format!("Dropped the `mutualTLS` security scheme \"{name}\" (#/components/securitySchemes/{name}), which OpenAPI 3.0 does not define, along with every requirement naming it."))
                                .help("Document mutual TLS in prose for 3.0 consumers, or keep the 3.1 artifact."),
                        );
                    }
                    !dropped
                });
                schemes.into()
            });
            components.into()
        });
    }

    fn walk(&mut self, node: Value, at: &str, kind: Kind) -> Value {
        let mut map = match node {
            Value::Map(map) => map,
            Value::List(items) => return self.walk_list(items, at),
            other => return other,
        };
        match kind {
            Kind::PathItems => return self.path_items(map, at),
            Kind::PathItem => self.complete_responses(&mut map, at),
            _ if map.text("$ref").is_some() => self.drop_reference_prose(&mut map, at),
            _ => {}
        }
        let mut out = Map::new();
        for (key, value) in map {
            if kind == Kind::Fields && key == "security" && value.is_array() {
                self.security(value, &mut out);
                continue;
            }
            let value = match member_kind(kind, &key, at) {
                None => value,
                Some(Kind::Schema) => self.subschema(value, &child(at, &key)),
                Some(Kind::SchemaMap) => self.schema_map(value, &child(at, &key)),
                Some(kind) => self.walk(value, &child(at, &key), kind),
            };
            out.set(key, value);
        }
        out.into()
    }

    fn walk_list(&mut self, items: Vec<Value>, at: &str) -> Value {
        let items = items.into_iter().enumerate().map(|(index, item)| self.walk(item, &child(at, &index.to_string()), Kind::Fields));
        Value::List(items.collect())
    }

    /// The requirements with the dropped schemes taken out. One that named nothing else is gone, and so is the
    /// member where none is left: an empty list would say that no credentials are needed.
    fn security(&self, requirements: Value, out: &mut Map) {
        let mut requirements = requirements.into_items();
        if !self.schemes.is_empty() {
            for requirement in requirements.iter_mut().filter(|requirement| requirement.is_array()) {
                let mut schemes = std::mem::take(requirement).into_array().unwrap_or_default();
                schemes.retain(|name, _| !self.schemes.contains(name));
                *requirement = schemes.into();
            }
            requirements.retain(|requirement| !requirement.is_empty_array());
            if requirements.is_empty() {
                return;
            }
        }
        out.set("security", requirements);
    }

    fn path_items(&mut self, items: Map, at: &str) -> Value {
        let mut out = Map::new();
        for (key, item) in items {
            if key.starts_with("x-") || !item.is_array() {
                out.set(key, item);
                continue;
            }
            let at = child(at, &key);
            let item = item.into_array().unwrap_or_default();
            if shared_path_item(&item).is_none() {
                out.set(key, self.walk_path_item(item, &at));
                continue;
            }

            let mut names = Vec::new();
            let inlined = self.inline(item, &at, &mut names);
            let chain = format!("`{}`", names.join("` → `"));
            match inlined {
                Inlined::Item(item) => {
                    self.diagnostics.push(Diagnostic::info(
                        "downlevel.path-item-ref",
                        format!("Inlined the shared path item {chain} at {at}; OpenAPI 3.0 has no `components.pathItems` for a path item to reference."),
                    ));
                    let before = self.inlining.len();
                    self.inlining.extend(names);
                    out.set(key, self.walk_path_item(item, &at));
                    self.inlining.truncate(before);
                }
                Inlined::Cycle => {
                    let last = names.last().map(String::as_str).unwrap_or_default();
                    self.diagnostics.push(
                        Diagnostic::warning("downlevel.path-item-unresolved", format!("Dropped the path item at {at}, whose `$ref` chain {chain} returns to `{last}` and so reaches no path item: OpenAPI 3.0 has no `components.pathItems`, and there was nothing to inline in its place."))
                            .help("Break the cycle: one of those shared path items has to describe the path rather than point at another, so 3.0 consumers keep the endpoint."),
                    );
                }
                Inlined::Missing => self.diagnostics.push(
                    Diagnostic::warning("downlevel.path-item-unresolved", format!("Dropped the path item at {at}, whose `$ref` chain {chain} ends at a shared path item this document does not define: OpenAPI 3.0 has no `components.pathItems`, and there was nothing to inline in its place."))
                        .help("Define the shared path item, or write the path out where it is used, so 3.0 consumers keep the endpoint."),
                ),
            }
        }
        out.into()
    }

    fn walk_path_item(&mut self, item: Map, at: &str) -> Value {
        self.walk(item.into(), at, Kind::PathItem)
    }

    /// Follows the `$ref`s, each item's own members going before those of the one it names. `names` is the way taken.
    fn inline(&mut self, mut item: Map, at: &str, names: &mut Vec<String>) -> Inlined {
        while let Some(name) = shared_path_item(&item) {
            let been = names.contains(&name) || self.inlining.contains(&name);
            // What is inside another was counted with it.
            let inside = !names.is_empty() || !self.inlining.is_empty();
            let target = self.path_items.raw(&name).filter(|target| target.is_array() && !been);
            let target = target.filter(|_| inside || self.copies.allows(&name, at)).cloned();
            names.push(name);
            match target {
                _ if been => return Inlined::Cycle,
                None => return Inlined::Missing,
                Some(target) => {
                    item.take("$ref");
                    item.fill_from(target.into_array().unwrap_or_default());
                }
            }
        }
        Inlined::Item(item)
    }

    fn drop_reference_prose(&mut self, node: &mut Map, at: &str) {
        let dropped: Vec<String> = node.keys().filter(|key| matches!(key.as_str(), "summary" | "description")).cloned().collect();
        if !dropped.is_empty() {
            dropped.iter().for_each(|key| drop(node.take(key)));
            self.diagnostics.push(Diagnostic::info(
                "downlevel.ref-siblings",
                format!("Dropped `{}` from the reference at {at}; OpenAPI 3.0 ignores a `$ref` sibling, so the referenced component's own wording is what a 3.0 reader sees.", dropped.join("` and `")),
            ));
        }
    }

    /// 3.0 requires an operation to have a response.
    fn complete_responses(&mut self, item: &mut Map, at: &str) {
        for method in ["get", "put", "post", "delete", "options", "head", "patch", "trace"] {
            item.change_array(method, |operation| {
                let mut operation = operation.into_array().unwrap_or_default();
                if operation.raw("responses").is_none_or(Value::is_empty_array) {
                    let placeholder = Map::new().with("description", "This operation's responses are not described, so no status code or body is guaranteed.");
                    operation.set("responses", Map::new().with("default", placeholder));
                    let route = match at.split('/').collect::<Vec<_>>()[..] {
                        [_, "paths", path] => Some(format!("{} {}", method.to_uppercase(), unescape(path))),
                        _ => None,
                    };
                    let message = format!("Added a placeholder `default` response to the operation at {at}/{method}, which documents none; OpenAPI 3.0 requires every operation to declare at least one.");
                    self.diagnostics.push(Diagnostic::info("downlevel.empty-responses", message).route(route).help(
                        "Name what the endpoint returns — a #[Response] attribute, a return docblock, or an overlay — so the artifact carries the real shape rather than a placeholder.",
                    ));
                }
                operation.into()
            });
        }
    }

    fn schema_map(&mut self, map: Value, at: &str) -> Value {
        if !map.is_array() {
            return map;
        }
        let mut map = map.into_array().unwrap_or_default();
        for (name, schema) in map.iter_mut() {
            *schema = self.subschema(std::mem::take(schema), &child(at, name));
        }
        map.into()
    }

    fn subschema(&mut self, value: Value, at: &str) -> Value {
        match value {
            Value::Bool(allows) => {
                let (flag, written) = if allows { ("true", "{}") } else { ("false", "{\"not\": {}}") };
                self.diagnostics.push(Diagnostic::info(
                    "downlevel.boolean-subschema",
                    format!("Rewrote the boolean schema `{flag}` at {at} as `{written}`, which is how OpenAPI 3.0 says the same thing."),
                ));
                let empty = Map::new();
                if allows { empty.into() } else { empty.with("not", Map::new()).into() }
            }
            Value::List(_) | Value::Map(_) => self.schema(value.into_array().unwrap_or_default(), at).into(),
            other => other,
        }
    }

    fn schema(&mut self, schema: Map, at: &str) -> Map {
        let schema = self.hoist_reference(schema, at);
        let schema = self.types(schema, at);
        let schema = self.null_branches(schema, at);
        let mut schema = self.keywords(schema, at);

        for (keyword, value) in schema.iter_mut() {
            // The one place 3.0 takes a boolean schema.
            if keyword == "additionalProperties" && matches!(value, Value::Bool(_)) {
                continue;
            }
            let Some(position) = position_of(keyword) else { continue };
            let at = format!("{at}/{keyword}");
            let inner = std::mem::take(value);
            *value = match position {
                Position::Schema => self.subschema(inner, &at),
                Position::SchemaMap => self.schema_map(inner, &at),
                Position::SchemaList if inner.is_array() => {
                    let branches = inner.into_items().into_iter().enumerate();
                    Value::List(branches.map(|(index, branch)| self.subschema(branch, &format!("{at}/{index}"))).collect())
                }
                _ => inner,
            };
        }
        schema
    }

    /// 3.0 ignores what stands beside a `$ref`, so the `$ref` goes into an `allOf` and the rest stays.
    fn hoist_reference(&mut self, mut schema: Map, at: &str) -> Map {
        let Some(reference) = schema.text("$ref").map(str::to_owned) else { return schema };
        if schema.len() == 1 || (schema.len() == 2 && schema.has("x-docuccino-id")) {
            return Map::new().with("$ref", reference);
        }
        schema.take("$ref");
        put_in_all_of(&mut schema, reference);
        self.diagnostics.push(Diagnostic::info(
            "downlevel.ref-siblings",
            format!("Hoisted the members beside `$ref` at {at} into an `allOf` wrapper; OpenAPI 3.0 ignores a `$ref` sibling."),
        ));
        schema
    }

    fn types(&mut self, mut schema: Map, at: &str) -> Map {
        let Some(stated) = schema.get("type") else { return schema };
        let only_null = |value: &Value| value.as_str() == Some("null");
        if only_null(stated) || matches!(stated, Value::List(types) if matches!(&types[..], [only] if only_null(only))) {
            let mut null = null_schema();
            if schema.has("enum") || schema.has("const") {
                null.take("enum");
            }
            self.diagnostics.push(Diagnostic::info(
                "downlevel.null-type",
                format!("Rewrote the null-only type at {at} as `{{type: object, nullable: true, enum: [null]}}`; OpenAPI 3.0 has no `null` type."),
            ));
            return Map::overlaid([schema, null]);
        }
        if !stated.is_array() {
            return schema;
        }

        let stated = schema.take("type").unwrap_or_default().into_items();
        let all = stated.len();
        let mut types: Vec<Value> = stated.into_iter().filter(|name| !only_null(name)).collect();
        let nullable = types.len() != all;
        if types.len() > 1 {
            return self.several_types(schema, types, nullable, at);
        }
        if let Some(only) = types.pop() {
            schema.set("type", only);
            if nullable {
                schema.set("nullable", true);
            }
        }
        schema
    }

    fn several_types(&mut self, mut schema: Map, types: Vec<Value>, nullable: bool, at: &str) -> Map {
        if schema.get("anyOf").is_some() || schema.get("oneOf").is_some() {
            self.diagnostics.push(Diagnostic::warning(
                "downlevel.multi-type",
                format!("Dropped the multi-type `type` at {at}; OpenAPI 3.0 allows one type and the schema already composes."),
            ));
            return schema;
        }
        let mut branches: Vec<Map> = types.into_iter().map(|name| Map::new().with("type", name)).collect();
        for keyword in schema.keys().cloned().collect::<Vec<_>>() {
            // Each branch has the keywords that speak of its type.
            let Some(speaks_of) = types_of(&keyword) else { continue };
            let value = schema.take(&keyword).unwrap_or_default();
            for branch in branches.iter_mut().filter(|branch| branch.text("type").is_some_and(|name| speaks_of.contains(&name))) {
                branch.set(keyword.as_str(), value.clone());
            }
        }
        if nullable {
            branches.push(null_schema());
        }
        schema.set("anyOf", branches.into_iter().map(Value::from).collect::<Vec<_>>());
        self.diagnostics.push(Diagnostic::info(
            "downlevel.multi-type",
            format!("Rewrote the multi-type `type` at {at} as an `anyOf` of single-type branches; OpenAPI 3.0 allows one type."),
        ));
        schema
    }

    /// `anyOf: [A, {type: null}]`, which 3.0 says as `nullable: true`.
    fn null_branches(&mut self, mut schema: Map, at: &str) -> Map {
        for keyword in ["anyOf", "oneOf"] {
            let Some(branches) = schema.raw(keyword).filter(|branches| branches.is_array()) else { continue };
            let is_null = |branch: &&Value| branch.is_only("type", "null");
            let kept: Vec<&Value> = branches.items().filter(|branch| !is_null(branch)).collect();
            if kept.len() == branches.len() {
                continue;
            }

            if let [only] = kept[..] {
                let only = if only.is_array() { only.clone().into_array().unwrap_or_default() } else { Map::new() };
                let mut rest = schema.clone();
                rest.take(keyword);
                let apart = !only.keys().any(|key| rest.has(key));
                let nullable = || Map::new().with("nullable", true);

                if apart && only.text("type").is_some() && !only.has("$ref") {
                    schema = admit_null(Map::overlaid([rest, only, nullable()]));
                    continue;
                }
                let discriminated = only.get("discriminator").is_some() && (only.get("oneOf").is_some() || only.get("anyOf").is_some());
                let folded = match only.text("$ref") {
                    Some(reference) if only.len() == 1 => {
                        let mut all_of = rest.clone();
                        put_in_all_of(&mut all_of, reference.to_owned());
                        let all_of = Map::new().with("allOf", all_of.take("allOf").unwrap_or_default());
                        Some(Map::overlaid([rest, all_of, nullable()]))
                    }
                    _ if discriminated && apart => Some(Map::overlaid([rest, only, nullable()])),
                    _ => None,
                };
                if let Some(folded) = folded {
                    schema = folded;
                    self.diagnostics.push(Diagnostic::info(
                        "downlevel.nullable-composition",
                        format!("Moved the `{{type: null}}` branch at {at}/{keyword} onto the parent as `nullable: true`, the spelling OpenAPI 3.0 code generators read as nullable; a strict 3.0.3 validator, which honours `nullable` only beside a `type`, refuses null there."),
                    ));
                    continue;
                }
            }

            if let Some(branches) = schema.raw_mut(keyword) {
                for branch in branches.items_mut().filter(|branch| branch.is_only("type", "null")) {
                    *branch = null_schema().into();
                }
            }
            self.diagnostics.push(Diagnostic::info(
                "downlevel.nullable-composition",
                format!("Rewrote the `{{type: null}}` branch at {at}/{keyword} as `{{type: object, nullable: true, enum: [null]}}`; OpenAPI 3.0 has no `null` type, and its `nullable` takes effect only beside one."),
            ));
        }
        schema
    }

    fn keywords(&mut self, mut schema: Map, at: &str) -> Map {
        if let Some(value) = schema.take("const") {
            if !schema.has("enum") {
                schema.set("enum", vec![value]);
            }
            self.diagnostics.push(Diagnostic::info(
                "downlevel.const",
                format!("Rewrote `const` at {at} as a single-value `enum`, which is how OpenAPI 3.0 pins a value."),
            ));
        }
        self.examples(&mut schema, at);
        self.exclusive_bounds(&mut schema, at);
        self.content_encoding(&mut schema, at);
        for keyword in UNSUPPORTED {
            if schema.take(keyword).is_some() {
                self.report_unsupported(keyword, at);
            }
        }
        schema.take("$comment");

        let defined = check::schema_members_30();
        let unknown = |key: &&String| *key != "$ref" && !key.starts_with("x-") && !defined.has(key);
        for keyword in schema.keys().filter(unknown).cloned().collect::<Vec<_>>() {
            schema.take(&keyword);
            self.report_unsupported(&keyword, at);
        }
        schema
    }

    fn report_unsupported(&mut self, keyword: &str, at: &str) {
        let message = format!("Dropped the schema keyword `{keyword}` at {at}, which OpenAPI 3.0 does not define.");
        self.diagnostics.push(Diagnostic::warning("downlevel.unsupported-keyword", message).help(KEEP_NEWER));
    }

    fn examples(&mut self, schema: &mut Map, at: &str) {
        if !schema.raw("examples").is_some_and(Value::is_array) {
            return;
        }
        let first = match schema.take("examples") {
            Some(Value::List(examples)) if !schema.has("example") => examples.into_iter().next(),
            _ => None,
        };
        self.diagnostics.push(match first {
            Some(first) => {
                schema.set("example", first);
                Diagnostic::info(
                    "downlevel.schema-examples",
                    format!("Kept the first of the schema `examples` at {at} as `example`; OpenAPI 3.0 carries a single one."),
                )
            }
            None => Diagnostic::warning(
                "downlevel.schema-examples",
                format!("Dropped the schema `examples` at {at}, which OpenAPI 3.0 does not define."),
            ),
        });
    }

    fn exclusive_bounds(&mut self, schema: &mut Map, at: &str) {
        for (exclusive, bound) in [("exclusiveMinimum", "minimum"), ("exclusiveMaximum", "maximum")] {
            let Some(value) = schema.raw(exclusive).filter(|value| value.is_number()).cloned() else { continue };
            if schema.has(bound) {
                schema.take(exclusive);
                self.diagnostics.push(Diagnostic::warning(
                    "downlevel.exclusive-bound",
                    format!("Dropped the numeric `{exclusive}` at {at}; OpenAPI 3.0 spells it as a boolean on `{bound}`, which is already taken."),
                ));
            } else {
                schema.set(bound, value);
                schema.set(exclusive, true);
            }
        }
    }

    fn content_encoding(&mut self, schema: &mut Map, at: &str) {
        if schema.get("contentEncoding").is_none() {
            return;
        }
        let encoding = schema.take("contentEncoding");
        let base64 = encoding.as_ref().and_then(Value::as_str) == Some("base64");
        self.diagnostics.push(if base64 && !schema.has("format") {
            schema.set("format", "byte");
            Diagnostic::info(
                "downlevel.content-encoding",
                format!("Rewrote `contentEncoding: base64` at {at} as `format: byte`, which is how OpenAPI 3.0 spells it."),
            )
        } else {
            Diagnostic::warning(
                "downlevel.content-encoding",
                format!("Dropped `contentEncoding` at {at}, which OpenAPI 3.0 does not define."),
            )
        });
    }
}

/// How a member is read, or nothing where it is data or an extension.
fn member_kind(kind: Kind, key: &str, at: &str) -> Option<Kind> {
    if key.starts_with("x-") && matches!(kind, Kind::Fields | Kind::PathItem | Kind::Link | Kind::ExtensibleNames) {
        return None;
    }
    match kind {
        Kind::PathItems => Some(Kind::PathItem),
        Kind::Callbacks => Some(Kind::PathItems),
        Kind::Links => Some(Kind::Link),
        Kind::Link if matches!(key, "parameters" | "requestBody") => None,
        Kind::Link | Kind::Fields | Kind::PathItem => field_kind(key, at),
        _ => Some(Kind::Fields),
    }
}

fn field_kind(key: &str, at: &str) -> Option<Kind> {
    if at == "#/components" {
        return Some(match key {
            "schemas" => Kind::SchemaMap,
            "callbacks" => Kind::Callbacks,
            "links" => Kind::Links,
            _ => Kind::Names,
        });
    }
    Some(match key {
        "example" | "value" => return None,
        "schema" => Kind::Schema,
        "paths" => Kind::PathItems,
        "callbacks" => Kind::Callbacks,
        "links" => Kind::Links,
        "responses" => Kind::ExtensibleNames,
        "content" | "encoding" | "examples" | "headers" | "scopes" | "variables" => Kind::Names,
        _ => Kind::Fields,
    })
}

/// The name of the shared path item this one is a `$ref` to.
fn shared_path_item(item: &Map) -> Option<String> {
    let name = item.text("$ref")?.strip_prefix("#/components/pathItems/")?;
    (!name.is_empty() && !name.contains('/')).then(|| unescape(name))
}

/// A shared path item as what it takes to write it out.
fn part(item: &Value) -> Option<Part> {
    if !item.is_array() {
        return None;
    }
    let mut uses = Vec::new();
    path_items_in(Kind::PathItem, item, 0, &mut uses);
    Some(Part { bytes: item.bytes(), next: item.as_map().and_then(shared_path_item), uses })
}

/// Every place in a part of a path item where [`Downlevel::path_items`] writes a shared one out. It goes where
/// [`Downlevel::walk`] does.
fn path_items_in(kind: Kind, node: &Value, level: usize, uses: &mut Vec<Use>) {
    let level = level + 1;
    let map = match node {
        Value::Map(map) => map,
        Value::List(items) => return items.iter().for_each(|item| path_items_in(Kind::Fields, item, level, uses)),
        _ => return,
    };
    for (key, value) in map.iter() {
        let shared = value.as_map().and_then(shared_path_item).filter(|_| kind == Kind::PathItems && !key.starts_with("x-"));
        match member_kind(kind, key, "") {
            _ if shared.is_some() => uses.extend(shared.map(|name| Use { name, level })),
            None | Some(Kind::Schema | Kind::SchemaMap) => {}
            Some(kind) => path_items_in(kind, value, level, uses),
        }
    }
}

/// 3.0's way to say "null and nothing else".
fn null_schema() -> Map {
    Map::new().with("type", "object").with("nullable", true).with("enum", vec![Value::Null])
}

/// Puts a `$ref` first in the schema's `allOf`.
fn put_in_all_of(schema: &mut Map, reference: String) {
    let existing = schema.raw("allOf").filter(|all| all.is_array()).cloned().unwrap_or_default().into_items();
    let reference = Map::new().with("$ref", reference).into();
    schema.set("allOf", [vec![reference], existing].concat());
}

/// A schema made nullable has to list null where it lists its values.
fn admit_null(mut schema: Map) -> Map {
    if schema.has("const") && !schema.has("enum") {
        let value = schema.take("const").unwrap_or_default();
        schema.set("enum", vec![value]);
    }
    if let Some(values) = schema.raw_mut("enum").filter(|values| values.is_array())
        && !values.items().any(|value| matches!(value, Value::Null))
    {
        let mut listed = std::mem::take(values).into_items();
        listed.push(Value::Null);
        *values = listed.into();
    }
    schema
}
