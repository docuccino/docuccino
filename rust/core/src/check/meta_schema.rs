//! OpenAPI's published schemas, compiled once each.

use super::schema::Schema;
use crate::emit::Format;
use crate::json;
use crate::map::Map;
use crate::value::Value;
use regex::Regex;
use std::sync::LazyLock;

static OPENAPI_32: LazyLock<MetaSchema> =
    LazyLock::new(|| MetaSchema::compile(include_str!("../../../../php/core/resources/openapi/openapi-v3.2.schema.json"), false));
static OPENAPI_31: LazyLock<MetaSchema> =
    LazyLock::new(|| MetaSchema::compile(include_str!("../../../../php/core/resources/openapi/openapi-v3.1.schema.json"), false));
static OPENAPI_30: LazyLock<MetaSchema> =
    LazyLock::new(|| MetaSchema::compile(include_str!("../../../../php/core/resources/openapi/openapi-v3.0.schema.json"), true));

pub struct MetaSchema {
    pub is_30: bool,
    /// Whether the version lets a path item be a Reference Object where it is not in `paths`.
    pub path_items_may_refer: bool,
    /// The names some maps are limited to. 3.0 says this in a way the schema check covers.
    pub gates: Option<Gates>,
    /// The members of a Reference Object.
    reference: Gate,
    /// The members of a Schema Object, which only 3.0 lists.
    schema_members: Map,
    pub schema: Schema,
}

pub struct Gates {
    pub document: Gate,
    pub paths: Gate,
    pub components: Gate,
    pub responses: Gate,
}

/// Keys allowed by name or by pattern. `patterns` is how the schema writes them.
pub struct Gate {
    pub patterns: Vec<String>,
    allowed: Vec<Regex>,
}

impl Gate {
    fn of(patterns: Vec<String>) -> Self {
        // PHP's `$` also matches before a newline at the very end, so `200\n` is let through as `200` is.
        let loose = |pattern: &String| match pattern.strip_suffix('$') {
            Some(start) => format!("{start}\\n?$"),
            None => pattern.clone(),
        };
        let allowed = patterns.iter().map(|pattern| regex(&loose(pattern))).collect();
        Self { patterns, allowed }
    }

    pub fn allows(&self, key: &str) -> bool {
        self.allowed.iter().any(|pattern| pattern.is_match(key))
    }
}

/// A pattern of a published schema, never of a document. They are compiled into this program, so a bad one is a bug and a test finds it.
#[expect(clippy::panic, reason = "only what is compiled in can cause it")]
pub fn regex(pattern: &str) -> Regex {
    Regex::new(pattern).unwrap_or_else(|error| panic!("a published schema has a pattern this cannot read: {error}"))
}

pub fn schema_members_30() -> &'static Map {
    &OPENAPI_30.schema_members
}

impl MetaSchema {
    pub fn of(format: Format) -> Option<&'static Self> {
        match format {
            Format::Full | Format::Postman | Format::Arazzo => None,
            Format::OpenApi32 => Some(&OPENAPI_32),
            Format::OpenApi31 => Some(&OPENAPI_31),
            Format::OpenApi30 => Some(&OPENAPI_30),
        }
    }

    pub fn beside_reference(&self, member: &str) -> bool {
        self.reference.allows(member)
    }

    fn compile(source: &str, is_30: bool) -> Self {
        let source = json::read(source.as_bytes()).unwrap_or_default();
        let root = source.json_object().cloned().unwrap_or_default();
        let definitions = object_at(&root, if is_30 { "definitions" } else { "$defs" });

        let names = |of: &Map, member: &str| object_at(of, member).keys().cloned().collect::<Vec<_>>();
        let literals = |of: &Map| names(of, "properties").iter().map(|name| format!("^{}$", regex::escape(name))).collect();
        let extensions = names(&object_at(&definitions, "specification-extensions"), "patternProperties");
        let gate = |of: &Map| Gate::of([names(of, "patternProperties"), literals(of), extensions.clone()].concat());
        let gate_of = |name: &str| gate(&object_at(&definitions, name));

        let reference = object_at(&definitions, if is_30 { "Reference" } else { "reference" });
        Self {
            is_30,
            path_items_may_refer: definitions.has("path-item-or-reference"),
            gates: (!is_30).then(|| Gates {
                document: gate(&root),
                paths: gate_of("paths"),
                components: gate_of("components"),
                responses: gate_of("responses"),
            }),
            reference: Gate::of([literals(&reference), names(&reference, "patternProperties")].concat()),
            schema_members: object_at(&object_at(&definitions, "Schema"), "properties"),
            schema: Schema::compile(&root, is_30),
        }
    }
}

fn object_at(map: &Map, member: &str) -> Map {
    map.raw(member).and_then(Value::json_object).cloned().unwrap_or_default()
}
