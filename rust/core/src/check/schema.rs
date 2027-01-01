//! JSON Schema validation, as much of it as OpenAPI's published schemas use, with the findings, the wording and the
//! order of the validator the PHP core runs (`opis/json-schema`).
//!
//! A schema stops at the first of its keywords that fails, so the order of the keywords decides what is reported.
//! `format` and the two `unevaluated…` keywords are not run, there or here.

#![expect(clippy::indexing_slicing, reason = "every index is the `Id` of a schema, given when it was added")]

use super::Finding;
use super::meta_schema::regex;
use crate::map::Map;
use crate::php;
use crate::pointer::child;
use crate::value::Value;
use indexmap::IndexMap;
use regex::Regex;
use std::collections::{HashMap, HashSet};
use std::hash::{DefaultHasher, Hash, Hasher};

/// How many findings are reported.
const LIMIT: usize = 50;

pub struct Schema {
    nodes: Vec<Node>,
}

/// A schema's place in [`Schema::nodes`].
type Id = usize;

/// What stands where a schema can: a flag, or an object of keywords.
#[derive(Clone, Copy)]
enum Sub {
    Always,
    Never,
    Node(Id),
}

#[derive(Default)]
struct Node {
    /// Where in the published schema it stands.
    at: String,
    types: Vec<String>,
    constant: Option<Value>,
    values: Option<Vec<Value>>,
    pattern: Option<(String, Regex)>,
    minimum: Option<f64>,
    exclusive_minimum: Option<f64>,
    min_items: Option<usize>,
    unique_items: bool,
    contains: Option<Sub>,
    items: Option<Sub>,
    min_properties: Option<usize>,
    max_properties: Option<usize>,
    required: Vec<String>,
    dependent: Vec<(String, Sub)>,
    property_names: Option<Sub>,
    properties: Vec<(String, Sub)>,
    pattern_properties: Vec<(String, Regex, Sub)>,
    additional: Option<Sub>,
    /// The keywords about every type, in the order they run.
    after: Vec<Applied>,
}

enum Applied {
    If { condition: Sub, then: Sub, otherwise: Sub },
    AnyOf(Vec<Sub>),
    AllOf(Vec<Sub>),
    OneOf(Vec<Sub>),
    Not(Sub),
    Ref(Sub),
}

// ---- Reading a schema ----

struct Compiler<'a> {
    root: &'a Map,
    draft_07: bool,
    nodes: Vec<Node>,
    definitions: HashMap<String, Sub>,
}

impl Schema {
    /// `draft_07` is what 3.0's schema is read as. There a `$ref` replaces what stands beside it.
    pub fn compile(root: &Map, draft_07: bool) -> Self {
        let mut compiler = Compiler { root, draft_07, nodes: Vec::new(), definitions: HashMap::new() };
        compiler.node(root, String::new());
        Self { nodes: compiler.nodes }
    }
}

impl Compiler<'_> {
    fn sub(&mut self, schema: &Value, at: String) -> Sub {
        match schema {
            Value::Bool(false) => Sub::Never,
            Value::Map(map) => Sub::Node(self.node(map, at)),
            _ => Sub::Always,
        }
    }

    /// Reserves the place first, so that a schema can refer to one it is inside.
    fn node(&mut self, schema: &Map, at: String) -> Id {
        let id = self.nodes.len();
        self.nodes.push(Node::default());
        let node = self.read(schema, at);
        self.nodes[id] = node;
        id
    }

    #[expect(clippy::panic, reason = "only what is compiled in can cause it")]
    fn definition(&mut self, reference: &str) -> Sub {
        if let Some(known) = self.definitions.get(reference) {
            return *known;
        }
        let at = reference.trim_start_matches('#').to_owned();
        let found = at.split('/').skip(1).try_fold(self.root, |map, step| map.raw(step)?.json_object());
        let schema = found.unwrap_or_else(|| panic!("a published schema refers to {reference}, which it does not define")).clone();
        let id = self.nodes.len();
        self.nodes.push(Node::default());
        self.definitions.insert(reference.to_owned(), Sub::Node(id));
        self.nodes[id] = self.read(&schema, at);
        Sub::Node(id)
    }

    fn at_keyword(&mut self, schema: &Map, at: &str, keyword: &str) -> Option<Sub> {
        let value = schema.raw(keyword)?;
        Some(self.sub(value, child(at, keyword)))
    }

    fn map(&mut self, schema: &Map, at: &str, keyword: &str) -> Vec<(String, Sub)> {
        let Some(members) = schema.raw(keyword).and_then(Value::json_object) else { return Vec::new() };
        let at = child(at, keyword);
        members.iter().map(|(name, member)| (name.clone(), self.sub(member, child(&at, name)))).collect()
    }

    fn list(&mut self, schema: &Map, at: &str, keyword: &str) -> Option<Vec<Sub>> {
        let Some(Value::List(items)) = schema.raw(keyword) else { return None };
        let at = child(at, keyword);
        Some(items.iter().enumerate().map(|(index, item)| self.sub(item, format!("{at}/{index}"))).collect())
    }

    fn read(&mut self, schema: &Map, at: String) -> Node {
        let reference = schema.text("$ref").or_else(|| (schema.text("$dynamicRef") == Some("#meta")).then_some("#/$defs/schema"));
        let reference = reference.map(|reference| Applied::Ref(self.definition(reference)));
        if self.draft_07 && reference.is_some() {
            return Node { at, after: reference.into_iter().collect(), ..Node::default() };
        }

        let texts = |keyword: &str| match schema.raw(keyword) {
            Some(Value::Text(text)) => vec![text.clone()],
            Some(Value::List(items)) => items.iter().filter_map(Value::as_str).map(str::to_owned).collect(),
            _ => Vec::new(),
        };
        let count = |keyword: &str| match schema.raw(keyword) {
            Some(Value::Int(count)) => usize::try_from(*count).ok(),
            _ => None,
        };
        let minimum = schema.raw("minimum").and_then(number);
        // 3.0's schema is draft-04, where this is a flag on the bound beside it.
        let is_exclusive = matches!(schema.raw("exclusiveMinimum"), Some(Value::Bool(true)));
        // PHP's validator refuses `minContains: 0`, so the core leaves the keyword out for it.
        let contains = if count("minContains") == Some(0) { None } else { self.at_keyword(schema, &at, "contains") };

        let mut after = Vec::new();
        let conditional = self.at_keyword(schema, &at, "if").map(|condition| Applied::If {
            condition,
            then: self.at_keyword(schema, &at, "then").unwrap_or(Sub::Always),
            otherwise: self.at_keyword(schema, &at, "else").unwrap_or(Sub::Always),
        });
        let any_of = self.list(schema, &at, "anyOf").map(Applied::AnyOf);
        let all_of = self.list(schema, &at, "allOf").map(Applied::AllOf);
        let one_of = self.list(schema, &at, "oneOf").map(Applied::OneOf);
        let not = self.at_keyword(schema, &at, "not").map(Applied::Not);
        if self.draft_07 {
            after.extend([not, any_of, all_of, one_of, conditional].into_iter().flatten());
        } else {
            after.extend([conditional, any_of, all_of, one_of, not, reference].into_iter().flatten());
        }

        let pattern_properties = self.map(schema, &at, "patternProperties").into_iter();
        Node {
            types: texts("type"),
            constant: schema.raw("const").cloned(),
            values: schema.raw("enum").map(|values| values.items().cloned().collect()),
            pattern: schema.text("pattern").map(|pattern| (pattern.to_owned(), regex(pattern))),
            minimum: minimum.filter(|_| !is_exclusive),
            exclusive_minimum: minimum.filter(|_| is_exclusive),
            min_items: count("minItems"),
            unique_items: matches!(schema.raw("uniqueItems"), Some(Value::Bool(true))),
            contains,
            items: self.at_keyword(schema, &at, "items"),
            min_properties: count("minProperties"),
            max_properties: count("maxProperties"),
            required: texts("required"),
            dependent: self.map(schema, &at, "dependentSchemas"),
            property_names: self.at_keyword(schema, &at, "propertyNames"),
            properties: self.map(schema, &at, "properties"),
            pattern_properties: pattern_properties.map(|(pattern, sub)| (pattern.clone(), regex(&pattern), sub)).collect(),
            additional: self.at_keyword(schema, &at, "additionalProperties"),
            after,
            at,
        }
    }
}

fn number(value: &Value) -> Option<f64> {
    match value {
        Value::Int(number) => Some(*number as f64),
        Value::Float(number) => Some(*number),
        _ => None,
    }
}

// ---- Checking a value ----

/// Where a value stands in the document, as a way back to the root. It is written out only for a finding.
#[derive(Clone, Copy)]
struct Place<'a> {
    parent: Option<&'a Place<'a>>,
    step: Step<'a>,
}

#[derive(Clone, Copy)]
enum Step<'a> {
    Root,
    Name(&'a str),
    Index(usize),
}

impl Place<'_> {
    fn pointer(&self) -> String {
        fn write(place: &Place) -> String {
            let parent = place.parent.map(write).unwrap_or_default();
            match place.step {
                Step::Root => parent,
                Step::Name(name) => child(&parent, name),
                Step::Index(index) => format!("{parent}/{index}"),
            }
        }
        Some(write(self)).filter(|pointer| !pointer.is_empty()).unwrap_or_else(|| "/".to_owned())
    }
}

/// Where findings go, or nothing where only the answer is wanted.
type Report<'a> = Option<&'a mut Vec<Finding>>;

impl Schema {
    pub fn findings(&self, document: &Map) -> Vec<String> {
        let mut found = Vec::new();
        let root = Place { parent: None, step: Step::Root };
        // The document is an object however few members it has.
        let value = Value::Object(document.clone());
        self.check(0, &value, &root, &mut Some(&mut found));

        // By the place first met, each sentence once.
        let mut by_place: IndexMap<String, Vec<String>> = IndexMap::new();
        for finding in found {
            by_place.entry(finding.at.clone()).or_default().push(finding.to_string());
        }
        let mut seen = HashSet::new();
        let mut lines: Vec<String> = by_place.into_values().flatten().filter(|line| seen.insert(line.clone())).collect();
        if lines.len() > LIMIT {
            lines.truncate(LIMIT);
            lines.push(format!("/: more than {LIMIT} findings; the first {LIMIT} are shown"));
        }
        lines
    }

    fn accepts(&self, sub: Sub, value: &Value, place: &Place) -> bool {
        self.sub(sub, value, place, &mut None)
    }

    fn sub(&self, sub: Sub, value: &Value, place: &Place, report: &mut Report) -> bool {
        match sub {
            Sub::Always => true,
            Sub::Never => false,
            Sub::Node(id) => self.check(id, value, place, report),
        }
    }

    /// Whether the value answers to the schema, with every finding of the first keyword it fails.
    fn check(&self, id: Id, value: &Value, place: &Place, report: &mut Report) -> bool {
        let node = &self.nodes[id];
        let kind = kind(value);
        if !node.types.is_empty() && !node.types.iter().any(|name| name == kind || (kind == "integer" && name == "number")) {
            return fail(node, place, report, "type", || format!("The data ({kind}) must match the type: {}", node.types.join(", ")));
        }
        if node.constant.as_ref().is_some_and(|constant| !same(constant, value)) {
            return fail(node, place, report, "const", || "The data must match the const value".to_owned());
        }
        if node.values.as_ref().is_some_and(|values| !values.iter().any(|allowed| same(allowed, value))) {
            return fail(node, place, report, "enum", || "The data should match one item from enum".to_owned());
        }

        let answers = match value {
            Value::Text(text) => match &node.pattern {
                Some((pattern, regex)) if !regex.is_match(text) => {
                    return fail(node, place, report, "pattern", || format!("The string should match pattern: {pattern}"));
                }
                _ => true,
            },
            Value::Int(_) | Value::Float(_) => {
                let number = number(value).unwrap_or_default();
                if let Some(minimum) = node.minimum.filter(|minimum| number < *minimum) {
                    return fail(node, place, report, "minimum", || format!("Number must be greater than or equal to {minimum}"));
                }
                if let Some(minimum) = node.exclusive_minimum.filter(|minimum| number <= *minimum) {
                    return fail(node, place, report, "exclusiveMinimum", || format!("Number must be greater than {minimum}"));
                }
                true
            }
            Value::List(items) => self.check_list(node, items, place, report),
            Value::Map(members) | Value::Object(members) => self.check_object(node, value, members, place, report),
            _ => true,
        };
        answers && node.after.iter().all(|applied| self.check_applied(node, applied, value, place, report))
    }

    fn check_list(&self, node: &Node, items: &[Value], place: &Place, report: &mut Report) -> bool {
        if let Some(least) = node.min_items.filter(|least| items.len() < *least) {
            return fail(node, place, report, "minItems", || format!("Array should have at least {least} items, {} found", items.len()));
        }
        if node.unique_items && has_two_the_same(items) {
            return fail(node, place, report, "uniqueItems", || "Array must have unique items".to_owned());
        }
        let at = |index: usize| Place { parent: Some(place), step: Step::Index(index) };
        if let Some(contains) = node.contains
            && !items.iter().enumerate().any(|(index, item)| self.accepts(contains, item, &at(index)))
        {
            if items.is_empty() {
                return fail(node, place, report, "contains", || "At least one array item must match schema".to_owned());
            }
            for (index, item) in items.iter().enumerate() {
                self.sub(contains, item, &at(index), report);
            }
            return false;
        }
        match node.items {
            Some(schema) => self.each(items.iter().enumerate().map(|(index, item)| (schema, item, at(index))), report),
            None => true,
        }
    }

    fn check_object(&self, node: &Node, value: &Value, members: &Map, place: &Place, report: &mut Report) -> bool {
        let count = members.len();
        if let Some(least) = node.min_properties.filter(|least| count < *least) {
            return fail(node, place, report, "minProperties", || format!("Object must have at least {least} properties, {count} found"));
        }
        if let Some(most) = node.max_properties.filter(|most| count > *most) {
            return fail(node, place, report, "maxProperties", || format!("Object must have at most {most} properties, {count} found"));
        }
        let missing = || node.required.iter().filter(|name| !members.has(name)).take(LIMIT + 1).map(String::as_str);
        if missing().next().is_some() {
            return fail(node, place, report, "required", || {
                format!("The required properties ({}) are missing", missing().collect::<Vec<_>>().join(", "))
            });
        }
        for (name, schema) in &node.dependent {
            if members.has(name) && !self.sub(*schema, value, place, report) {
                return false;
            }
        }
        if let Some(schema) = node.property_names {
            for name in members.keys() {
                // PHP has a key that is a whole number as a number, and a pattern is about text only.
                let name = if php::is_int_key(name) { Value::Int(name.parse().unwrap_or_default()) } else { name.as_str().into() };
                if !self.sub(schema, &name, place, report) {
                    return false;
                }
            }
        }

        let at = |name| Place { parent: Some(place), step: Step::Name(name) };
        let present = || node.properties.iter().filter_map(|(name, schema)| Some((name, *schema, members.raw(name)?)));
        if let Some((name, ..)) = present().find(|(_, schema, _)| matches!(schema, Sub::Never)) {
            return fail(node, place, report, "properties", || format!("Property '{name}' is not allowed"));
        }
        if !self.each(present().map(|(name, schema, member)| (schema, member, at(name))), report) {
            return false;
        }
        for (pattern, regex, schema) in &node.pattern_properties {
            let mut matched = members.iter().filter(|(name, _)| regex.is_match(name)).peekable();
            if matched.peek().is_some() && matches!(schema, Sub::Never) {
                return fail(node, place, report, "patternProperties", || {
                    format!("Object properties that match pattern '{pattern}' are not allowed")
                });
            }
            if !self.each(matched.map(|(name, member)| (*schema, member, at(name))), report) {
                return false;
            }
        }
        let Some(additional) = node.additional else { return true };
        let others = || {
            members.iter().filter(|(name, _)| {
                !node.properties.iter().any(|(known, _)| known == *name)
                    && !node.pattern_properties.iter().any(|(_, regex, _)| regex.is_match(name))
            })
        };
        if matches!(additional, Sub::Never) && others().next().is_some() {
            return fail(node, place, report, "additionalProperties", || {
                format!(
                    "Additional object properties are not allowed: {}",
                    others().map(|(name, _)| name.as_str()).collect::<Vec<_>>().join(", ")
                )
            });
        }
        self.each(others().map(|(name, member)| (additional, member, at(name))), report)
    }

    /// Checks one value after another, up to one more that fails than are reported.
    fn each<'v>(&self, values: impl Iterator<Item = (Sub, &'v Value, Place<'v>)>, report: &mut Report) -> bool {
        let mut failed = 0;
        for (schema, value, place) in values {
            if !self.sub(schema, value, &place, report) {
                failed += 1;
                if report.is_none() || failed > LIMIT {
                    break;
                }
            }
        }
        failed == 0
    }

    fn check_applied(&self, node: &Node, applied: &Applied, value: &Value, place: &Place, report: &mut Report) -> bool {
        let report_all = |schemas: &[Sub], report: &mut Report| {
            if report.is_some() {
                for schema in schemas {
                    self.sub(*schema, value, place, report);
                }
            }
            false
        };
        match applied {
            Applied::Ref(schema) => self.sub(*schema, value, place, report),
            Applied::AllOf(schemas) => schemas.iter().all(|schema| self.sub(*schema, value, place, report)),
            Applied::If { condition, then, otherwise } => {
                let branch = if self.accepts(*condition, value, place) { then } else { otherwise };
                self.sub(*branch, value, place, report)
            }
            Applied::Not(schema) => {
                !self.accepts(*schema, value, place) || fail(node, place, report, "not", || "The data must not match schema".to_owned())
            }
            Applied::AnyOf(schemas) => schemas.iter().any(|schema| self.accepts(*schema, value, place)) || report_all(schemas, report),
            Applied::OneOf(schemas) => match schemas.iter().filter(|schema| self.accepts(**schema, value, place)).take(2).count() {
                0 => report_all(schemas, report),
                1 => true,
                _ => fail(node, place, report, "oneOf", || "The data should match exactly one schema".to_owned()),
            },
        }
    }
}

fn fail(node: &Node, place: &Place, report: &mut Report, keyword: &'static str, message: impl Fn() -> String) -> bool {
    if let Some(found) = report {
        let rule = if node.at.is_empty() { "/".to_owned() } else { node.at.clone() };
        found.push(Finding { at: place.pointer(), keyword: Some(keyword), message: message(), rule: Some(rule) });
    }
    false
}

/// The value's type. A float with nothing after the point is an integer.
fn kind(value: &Value) -> &'static str {
    match value {
        Value::Null => "null",
        Value::Bool(_) => "boolean",
        Value::Int(_) => "integer",
        Value::Float(number) if number.fract() == 0.0 => "integer",
        Value::Float(_) => "number",
        Value::Text(_) => "string",
        Value::List(_) => "array",
        Value::Map(_) | Value::Object(_) => "object",
    }
}

fn has_two_the_same(items: &[Value]) -> bool {
    let mut met: HashMap<u64, Vec<&Value>> = HashMap::new();
    items.iter().any(|item| {
        let alike = met.entry(digest(item)).or_default();
        let found = alike.iter().any(|other| same(item, other));
        alike.push(item);
        found
    })
}

/// A number that is one for any two values that are [`same`].
fn digest(value: &Value) -> u64 {
    let mut hasher = DefaultHasher::new();
    match value {
        Value::Null => {}
        Value::Bool(flag) => flag.hash(&mut hasher),
        Value::Text(text) => text.hash(&mut hasher),
        Value::List(items) => items.iter().for_each(|item| digest(item).hash(&mut hasher)),
        _ => match value.json_object() {
            // Members are the same in any order.
            Some(members) => {
                members.iter().fold(0, |sum: u64, (key, value)| sum.wrapping_add(digest_of_member(key, value))).hash(&mut hasher)
            }
            // `0.0` and `-0.0` are the same.
            None => (number(value).unwrap_or_default() + 0.0).to_bits().hash(&mut hasher),
        },
    }
    hasher.finish()
}

fn digest_of_member(key: &str, value: &Value) -> u64 {
    let mut hasher = DefaultHasher::new();
    (key, digest(value)).hash(&mut hasher);
    hasher.finish()
}

fn same(a: &Value, b: &Value) -> bool {
    match (a, b) {
        (Value::Null, Value::Null) => true,
        (Value::Bool(a), Value::Bool(b)) => a == b,
        (Value::Int(a), Value::Int(b)) => a == b,
        (Value::Text(a), Value::Text(b)) => a == b,
        (Value::List(a), Value::List(b)) => a.len() == b.len() && a.iter().zip(b).all(|(a, b)| same(a, b)),
        _ => match (a.json_object(), b.json_object()) {
            (Some(a), Some(b)) => a.len() == b.len() && a.iter().all(|(key, a)| b.raw(key).is_some_and(|b| same(a, b))),
            _ => number(a).is_some_and(|a| Some(a) == number(b)),
        },
    }
}
