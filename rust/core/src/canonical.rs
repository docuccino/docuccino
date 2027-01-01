//! The canonical form: each kind of object has its members in a fixed order, and any other map has its keys
//! sorted by code point. Lists of names lose their repeats. A value of the wrong shape passes through or becomes an
//! empty object, and never stops the build.

use crate::json;
use crate::keywords::{Position, position_of};
use crate::map::Map;
use crate::php;
use crate::value::Value;
use std::collections::HashSet;

type Read = fn(Value) -> Value;

/// The members an object of one kind can have, in their order, and how each is read.
type Members = &'static [(&'static str, Read)];

pub fn canonicalize(document: Map) -> Map {
    const DOCUMENT: Members = &[
        ("openapi", keep),
        ("jsonSchemaDialect", keep),
        ("info", info),
        ("servers", servers),
        ("security", security),
        ("tags", |tags| list(tags, tag)),
        ("paths", |paths| sorted(paths, path_item)),
        ("webhooks", |webhooks| sorted(webhooks, path_item)),
        ("components", components),
        ("x-docuccino", docuccino),
    ];
    members(document, DOCUMENT, |_, value| data(value))
}

fn keep(value: Value) -> Value {
    value
}

/// The known members in their order, then the rest by key. An `x-` member is somebody else's vocabulary and stays
/// as written; `other` reads the ones left.
fn members(mut node: Map, known: Members, other: fn(&str, Value) -> Value) -> Map {
    let mut out = Map::new();
    for (key, read) in known {
        if let Some(value) = node.take_unordered(key) {
            out.set(*key, read(value));
        }
    }
    node.sort_keys();
    for (key, value) in node {
        let value = if key.starts_with("x-") { value } else { other(&key, value) };
        out.set(key, value);
    }
    out
}

fn object(node: Value, known: Members) -> Value {
    object_or(node, known, |_, value| data(value))
}

fn object_or(node: Value, known: Members, other: fn(&str, Value) -> Value) -> Value {
    if let Value::Object(_) = node {
        return node;
    }
    let out = members(node.into_array().unwrap_or_default(), known, other);
    if out.is_empty() { Value::empty_object() } else { out.into() }
}

fn list(node: Value, item: Read) -> Value {
    Value::List(node.into_items().into_iter().map(item).collect())
}

/// A map whose keys are names. It is written as an object even where the names are `0`, `1`, ….
fn sorted(node: Value, member: Read) -> Value {
    let mut node = node.into_array().unwrap_or_default();
    node.sort_keys();
    let out: Map = node.into_iter().map(|(key, value)| (key, member(value))).collect();
    if out.is_list_like() { Value::Object(out) } else { Value::Map(out) }
}

/// Data nothing here knows the shape of: every map in it sorted by key.
fn data(node: Value) -> Value {
    match node {
        Value::List(items) => Value::List(items.into_iter().map(data).collect()),
        Value::Map(mut map) => {
            map.sort_keys();
            let members = map.into_iter().map(|(key, value)| {
                let value = if key.starts_with("x-") { value } else { data(value) };
                (key, value)
            });
            members.collect::<Map>().into()
        }
        other => other,
    }
}

/// A list of names, each once.
fn texts(node: Value) -> Value {
    let mut seen = HashSet::new();
    let mut items = node.into_items();
    items.retain(|item| item.as_str().is_some_and(|text| seen.insert(text.to_owned())));
    items.into()
}

/// An enum, each value once. Two are the same if PHP's `json_encode` writes them alike: `1.0` and `1` are.
fn values(node: Value) -> Value {
    let mut seen = HashSet::new();
    let mut items = node.into_items();
    items.retain(|item| seen.insert(json::compact(item).unwrap_or_default()));
    list(items.into(), data)
}

/// Security requirements, each once. The empty one says that no credentials are needed.
fn security(node: Value) -> Value {
    let mut seen = HashSet::new();
    let mut out = Vec::new();
    for mut requirement in node.into_items().into_iter().filter_map(Value::into_members) {
        requirement.sort_keys();
        let requirement = Value::from(requirement);
        if seen.insert(json::compact(&requirement).unwrap_or_default()) {
            out.push(if requirement.is_empty() { Value::empty_object() } else { requirement });
        }
    }
    out.into()
}

fn info(node: Value) -> Value {
    object(
        node,
        &[
            ("title", keep),
            ("summary", keep),
            ("description", keep),
            ("termsOfService", keep),
            ("contact", |contact| object(contact, &[("name", keep), ("url", keep), ("email", keep)])),
            ("license", |license| object(license, &[("name", keep), ("identifier", keep), ("url", keep)])),
            ("version", keep),
            ("x-docuccino", docuccino),
        ],
    )
}

fn servers(node: Value) -> Value {
    list(node, |server| {
        object(
            server,
            &[
                ("url", keep),
                ("description", keep),
                ("name", keep),
                ("variables", |variables| {
                    sorted(variables, |variable| object(variable, &[("enum", texts), ("default", keep), ("description", keep)]))
                }),
                ("x-docuccino", docuccino),
            ],
        )
    })
}

fn tag(node: Value) -> Value {
    object(
        node,
        &[
            ("name", keep),
            ("summary", keep),
            ("description", keep),
            ("externalDocs", external_docs),
            ("parent", keep),
            ("kind", keep),
            ("x-docuccino", docuccino),
        ],
    )
}

fn external_docs(node: Value) -> Value {
    object(node, &[("description", keep), ("url", keep)])
}

fn path_item(node: Value) -> Value {
    object(
        node,
        &[
            ("x-docuccino", docuccino),
            ("$ref", keep),
            ("summary", keep),
            ("description", keep),
            ("servers", servers),
            ("parameters", parameters),
            ("get", operation),
            ("put", operation),
            ("post", operation),
            ("delete", operation),
            ("options", operation),
            ("head", operation),
            ("patch", operation),
            ("trace", operation),
            ("query", operation),
        ],
    )
}

/// A callback is a map of expressions to path items, or a `$ref` to one.
fn callback(node: Value) -> Value {
    if node.as_map().is_some_and(|node| node.text("$ref").is_some()) { data(node) } else { sorted(node, path_item) }
}

fn operation(node: Value) -> Value {
    object(
        node,
        &[
            ("x-docuccino", docuccino),
            ("operationId", keep),
            ("summary", keep),
            ("description", keep),
            ("externalDocs", external_docs),
            ("deprecated", keep),
            ("tags", texts),
            ("security", security),
            ("servers", servers),
            ("parameters", parameters),
            ("requestBody", request_body),
            ("responses", |responses| sorted(responses, response)),
            ("callbacks", |callbacks| sorted(callbacks, callback)),
        ],
    )
}

/// Parameters by where they go, then by name, then by their bytes. Names are compared as PHP compares text, so
/// `9` comes before `10`.
fn parameters(node: Value) -> Value {
    let place = |parameter: &Value| match parameter.as_map().and_then(|parameter| parameter.text("in")) {
        Some("path") => 0,
        Some("query") => 1,
        Some("header") => 2,
        Some("cookie") => 3,
        Some(_) => 4,
        None => 5,
    };
    let name = |parameter: &Value| parameter.as_map().and_then(|parameter| parameter.text("name")).unwrap_or_default().to_owned();

    let keyed: Vec<_> = node.into_items().into_iter().map(parameter).map(|node| (place(&node), name(&node), node)).collect();
    let keyed = php::sort_by(keyed, |a, b| {
        a.0.cmp(&b.0).then_with(|| php::compare_text(&a.1, &b.1)).then_with(|| json::stable(&a.2).cmp(&json::stable(&b.2)))
    });
    Value::List(keyed.into_iter().map(|(_, _, parameter)| parameter).collect())
}

fn parameter(node: Value) -> Value {
    object(
        node,
        &[
            ("x-docuccino", docuccino),
            ("$ref", keep),
            ("name", keep),
            ("in", keep),
            ("description", keep),
            ("required", keep),
            ("deprecated", keep),
            ("allowEmptyValue", keep),
            ("style", keep),
            ("explode", keep),
            ("allowReserved", keep),
            ("schema", schema),
            ("example", keep),
            ("examples", examples),
            ("content", content),
        ],
    )
}

fn request_body(node: Value) -> Value {
    object(node, &[("x-docuccino", docuccino), ("$ref", keep), ("description", keep), ("required", keep), ("content", content)])
}

fn response(node: Value) -> Value {
    object(
        node,
        &[
            ("x-docuccino", docuccino),
            ("$ref", keep),
            ("summary", keep),
            ("description", keep),
            ("headers", |headers| sorted(headers, header)),
            ("content", content),
            ("links", |links| sorted(links, data)),
        ],
    )
}

fn header(node: Value) -> Value {
    object(
        node,
        &[
            ("x-docuccino", docuccino),
            ("$ref", keep),
            ("description", keep),
            ("required", keep),
            ("deprecated", keep),
            ("style", keep),
            ("explode", keep),
            ("schema", schema),
            ("example", keep),
            ("examples", examples),
            ("content", content),
        ],
    )
}

fn content(node: Value) -> Value {
    sorted(node, media_type)
}

fn media_type(node: Value) -> Value {
    object(
        node,
        &[
            ("x-docuccino", docuccino),
            ("description", keep),
            ("schema", schema),
            ("itemSchema", schema),
            ("example", keep),
            ("examples", examples),
            ("encoding", |encodings| sorted(encodings, data)),
            ("prefixEncoding", |encodings| list(encodings, data)),
            ("itemEncoding", data),
        ],
    )
}

fn examples(node: Value) -> Value {
    sorted(node, example)
}

fn example(node: Value) -> Value {
    object(
        node,
        &[
            ("x-docuccino", docuccino),
            ("summary", keep),
            ("description", keep),
            ("dataValue", data),
            ("serializedValue", keep),
            ("value", data),
            ("externalValue", keep),
        ],
    )
}

fn components(node: Value) -> Value {
    object(
        node,
        &[
            ("schemas", |schemas| sorted(schemas, schema)),
            ("responses", |responses| sorted(responses, response)),
            ("parameters", |parameters| sorted(parameters, parameter)),
            ("examples", examples),
            ("requestBodies", |bodies| sorted(bodies, request_body)),
            ("headers", |headers| sorted(headers, header)),
            ("mediaTypes", content),
            ("securitySchemes", |schemes| sorted(schemes, data)),
            ("links", |links| sorted(links, data)),
            ("callbacks", |callbacks| sorted(callbacks, callback)),
            ("pathItems", |items| sorted(items, path_item)),
            ("x-docuccino", docuccino),
        ],
    )
}

/// One schema, wherever it sits. A flag is a schema too and stays; what is neither becomes `{}`.
fn schema(node: Value) -> Value {
    match node {
        Value::Bool(_) => node,
        other => object_or(other, SCHEMA, subschemas),
    }
}

/// A keyword's value, read by where its subschemas are. A keyword no order names is read the same way.
fn subschemas(keyword: &str, value: Value) -> Value {
    match position_of(keyword) {
        Some(Position::Schema) => schema(value),
        Some(Position::SchemaMap) => sorted(value, schema),
        Some(Position::SchemaList) => list(value, schema),
        Some(Position::StringListMap) => sorted(value, texts),
        None => data(value),
    }
}

fn schema_map(value: Value) -> Value {
    sorted(value, schema)
}

fn schema_list(value: Value) -> Value {
    list(value, schema)
}

const SCHEMA: Members = &[
    ("x-docuccino", docuccino),
    ("$ref", keep),
    ("$id", keep),
    ("$anchor", keep),
    ("$defs", schema_map),
    ("definitions", schema_map),
    ("title", keep),
    ("description", keep),
    ("type", keep),
    ("format", keep),
    ("enum", values),
    ("const", data),
    ("default", data),
    ("multipleOf", keep),
    ("maximum", keep),
    ("exclusiveMaximum", keep),
    ("minimum", keep),
    ("exclusiveMinimum", keep),
    ("maxLength", keep),
    ("minLength", keep),
    ("pattern", keep),
    ("contentEncoding", keep),
    ("contentMediaType", keep),
    ("contentSchema", schema),
    ("items", schema),
    ("prefixItems", schema_list),
    ("additionalItems", schema),
    ("contains", schema),
    ("unevaluatedItems", schema),
    ("maxItems", keep),
    ("minItems", keep),
    ("uniqueItems", keep),
    ("properties", schema_map),
    ("required", texts),
    ("additionalProperties", schema),
    ("patternProperties", schema_map),
    ("propertyNames", schema),
    ("unevaluatedProperties", schema),
    ("maxProperties", keep),
    ("minProperties", keep),
    ("dependentRequired", |names| sorted(names, texts)),
    ("dependentSchemas", schema_map),
    ("allOf", schema_list),
    ("anyOf", schema_list),
    ("oneOf", schema_list),
    ("not", schema),
    ("if", schema),
    ("then", schema),
    ("else", schema),
    ("discriminator", data),
    ("externalDocs", external_docs),
    ("example", data),
    ("examples", data),
    ("readOnly", keep),
    ("writeOnly", keep),
    ("deprecated", keep),
    ("nullable", keep),
];

/// The `x-docuccino` member, on a node or on the document.
fn docuccino(node: Value) -> Value {
    object(
        node,
        &[
            ("id", keep),
            ("provenance", provenance),
            ("mock", |mock| object(mock, &[("faker", keep), ("seedGroup", keep)])),
            ("uses", |uses| {
                object(
                    uses,
                    &[
                        ("responses", |responses| sorted(responses, docuccino)),
                        ("parameters", |parameters| sorted(parameters, |names| sorted(names, docuccino))),
                    ],
                )
            }),
            ("document", |document| object(document, &[("id", keep), ("configHash", keep), ("contentHash", keep)])),
            ("generator", |generator| object(generator, &[("name", keep), ("version", keep), ("specVersion", keep), ("schema", keep)])),
            ("content", |content| object(content, &[("pages", |pages| list(pages, page)), ("nav", |nav| list(nav, nav_node))])),
            ("workflows", |workflows| list(workflows, workflow)),
            ("diagnostics", |diagnostics| {
                list(diagnostics, |diagnostic| {
                    object(
                        diagnostic,
                        &[
                            ("severity", keep),
                            ("code", keep),
                            ("message", keep),
                            ("source", source),
                            ("routeSignature", keep),
                            ("help", keep),
                        ],
                    )
                })
            }),
        ],
    )
}

fn provenance(node: Value) -> Value {
    list(node, |record| {
        object(
            record,
            &[
                ("producer", keep),
                ("layer", keep),
                ("fields", texts),
                ("source", source),
                ("confidence", keep),
                ("overrode", |entries| list(entries, |entry| object(entry, &[("field", keep), ("value", data), ("producer", keep)]))),
            ],
        )
    })
}

fn source(node: Value) -> Value {
    object(node, &[("file", keep), ("line", keep), ("symbol", keep)])
}

fn page(node: Value) -> Value {
    object(
        node,
        &[
            ("id", keep),
            ("slug", keep),
            ("title", keep),
            ("summary", keep),
            ("order", keep),
            ("tags", texts),
            ("content", keep),
            ("provenance", provenance),
        ],
    )
}

fn nav_node(node: Value) -> Value {
    object(node, &[("type", keep), ("ref", keep), ("title", keep), ("children", |children| list(children, nav_node))])
}

fn workflow(node: Value) -> Value {
    object(
        node,
        &[
            ("id", keep),
            ("summary", keep),
            ("description", keep),
            ("inputs", schema),
            ("steps", |steps| list(steps, workflow_step)),
            ("outputs", |outputs| sorted(outputs, keep)),
        ],
    )
}

fn workflow_step(node: Value) -> Value {
    object(
        node,
        &[
            ("id", keep),
            ("operation", keep),
            ("description", keep),
            ("parameters", |parameters| list(parameters, |parameter| object(parameter, &[("name", keep), ("in", keep), ("value", data)]))),
            ("body", |body| object(body, &[("contentType", keep), ("payload", data)])),
            ("outputs", |outputs| sorted(outputs, keep)),
        ],
    )
}
