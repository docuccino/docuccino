//! Makes up a value a schema allows, for a request someone can send and a response they can read.

mod bounded_number;

use crate::json::Refusal;
use crate::keywords::is_annotation;
use crate::map::Map;
use crate::pointer;
use crate::value::Value;
use std::cell::Cell;
use std::collections::HashMap;

/// How many objects, lists and references deep a made up value goes.
const MOST_LEVELS: usize = 8;

/// How many schemas may be read in all. Schemas that refer to each other are read again at every level, so a small
/// document can ask for more than anyone will wait for. An API of 500 operations needs some six thousand.
const MOST_SCHEMAS: usize = 1_000_000;

/// The value to show for each `format` of text.
fn sample(format: &str) -> Option<&'static str> {
    Some(match format {
        "date-time" => "2024-01-01T00:00:00Z",
        "date" => "2024-01-01",
        "time" => "00:00:00",
        "duration" => "P1D",
        "email" | "idn-email" => "user@example.com",
        "uuid" => "3fa85f64-5717-4562-b3fc-2c963f66afa6",
        "ulid" => "01ARZ3NDEKTSV4RRFFQ69G5FAV",
        "uri" | "url" => "https://example.com",
        "uri-reference" => "/example",
        "hostname" => "example.com",
        "ip" | "ipv4" => "192.0.2.1",
        "ipv6" => "2001:db8::1",
        "byte" => "ZXhhbXBsZQ==",
        "binary" => "",
        "password" => "secret",
        _ => return None,
    })
}

/// Makes the values for one document. Everywhere here nothing means that **no value is allowed**, which is not the
/// same as a value of null.
pub struct Examples<'a> {
    components: &'a Map,
    /// The application's own samples, by format.
    samples: &'a HashMap<String, String>,
    read: Cell<usize>,
}

impl<'a> Examples<'a> {
    pub fn new(components: &'a Map, samples: &'a HashMap<String, String>) -> Self {
        Self { components, samples, read: Cell::new(0) }
    }

    /// Whether every value was made, or reading was given up part way.
    pub fn result(&self) -> Result<(), Refusal> {
        if self.read.get() > MOST_SCHEMAS { Err(Refusal::TooLarge) } else { Ok(()) }
    }

    pub fn of(&self, schema: Option<&Value>) -> Option<Value> {
        self.subschema(schema, 0, &mut Vec::new())
    }

    fn subschema(&self, schema: Option<&Value>, level: usize, within: &mut Vec<String>) -> Option<Value> {
        self.read.set(self.read.get() + 1);
        if matches!(schema, Some(Value::Bool(false))) || self.read.get() > MOST_SCHEMAS {
            return None;
        }
        let nothing = Map::new();
        let schema = schema.and_then(Value::as_map).unwrap_or(&nothing);
        let made = self.unconstrained(schema, level, within)?;
        let refused = schema.raw("not").is_some_and(|not| admits(Some(not), &made) != Some(false));
        (!refused).then_some(made)
    }

    fn unconstrained(&self, schema: &Map, level: usize, within: &mut Vec<String>) -> Option<Value> {
        if level > MOST_LEVELS {
            return Some(empty(schema));
        }
        if let Some(reference) = schema.text("$ref") {
            return self.referred(reference, level, within);
        }
        if let Some(stated) = stated(schema) {
            return Some(stated);
        }
        if let Some(composed) = self.composed(schema, level, within) {
            return composed;
        }
        match type_of(schema) {
            Some("object") => self.object(schema, level, within),
            Some("array") => self.list(schema, level, within),
            Some("string") => Some(self.text(schema).into()),
            Some(kind @ ("integer" | "number")) => bounded_number::nearest_to_zero(schema, kind == "integer"),
            Some("boolean") => Some(true.into()),
            _ => Some(Value::Null),
        }
    }

    /// A schema inside itself is cut short with an empty object.
    fn referred(&self, reference: &str, level: usize, within: &mut Vec<String>) -> Option<Value> {
        if within.iter().any(|outer| outer == reference) {
            return Some(Value::empty_object());
        }
        let Some(path) = reference.strip_prefix("#/components/") else { return Some(Value::empty_object()) };
        let mut steps = path.split('/').map(pointer::unescape);
        let first = steps.next().and_then(|step| self.components.raw(&step));
        let Some(schema) = first.and_then(|first| steps.try_fold(first, |value, step| value.member(&step))) else {
            return Some(Value::empty_object());
        };
        within.push(reference.to_owned());
        let made = self.subschema(Some(schema), level + 1, within);
        within.pop();
        made
    }

    /// What `allOf`, `oneOf` or `anyOf` makes, or nothing where the schema has none of them to go by.
    fn composed(&self, schema: &Map, level: usize, within: &mut Vec<String>) -> Option<Option<Value>> {
        if let Some(branches) = schema.raw("allOf").filter(|branches| branches.is_array()) {
            let mut merged = Map::new();
            let mut scalar = None;
            for branch in branches.items() {
                match self.subschema(Some(branch), level, within) {
                    None => return Some(None),
                    Some(Value::Null) => {}
                    Some(value) if value.is_array() || value.json_object().is_some() => {
                        merged = Map::overlaid([merged, value.into_members().unwrap_or_default()]);
                    }
                    Some(value) => scalar = scalar.or(Some(value)),
                }
            }
            return Some(scalar.or_else(|| Some(object_of(merged))));
        }
        for keyword in ["oneOf", "anyOf"] {
            let Some(branches) = schema.raw(keyword).filter(|branches| branches.is_array() && !branches.is_empty()) else { continue };
            match branches.items().find(|branch| !matches!(branch, Value::Bool(false))) {
                None => return Some(None),
                Some(branch) if branch.is_array() || matches!(branch, Value::Bool(true)) => {
                    return Some(self.subschema(Some(branch), level, within));
                }
                Some(_) => {}
            }
        }
        None
    }

    fn object(&self, schema: &Map, level: usize, within: &mut Vec<String>) -> Option<Value> {
        let properties = schema.array("properties");
        let mut names: Vec<&String> = properties.keys().collect();
        names.sort();
        let mut out = Map::new();
        for name in names {
            match self.subschema(properties.raw(name), level + 1, within) {
                Some(value) => out.set(name.as_str(), value),
                None if schema.list("required").iter().any(|required| required.as_str() == Some(name)) => return None,
                None => {}
            }
        }
        Some(object_of(out))
    }

    fn list(&self, schema: &Map, level: usize, within: &mut Vec<String>) -> Option<Value> {
        let item = if schema.has("items") { self.subschema(schema.raw("items"), level + 1, within) } else { None };
        let bound = |name: &str| match schema.raw(name) {
            Some(Value::Int(bound)) => Some(*bound),
            _ => None,
        };
        let (least, most) = (bound("minContains").unwrap_or(1), bound("maxContains"));
        if !schema.has("contains") || (least < 1 && most.is_none()) {
            return Some(Value::List(item.into_iter().collect()));
        }

        // The list has one item, which has to be the one `contains` asks for.
        if least > 1 || most.is_some_and(|most| most < 1) {
            return None;
        }
        let contains = schema.get("contains");
        if let Some(item) = item
            && admits(contains, &item) == Some(true)
        {
            return Some(Value::List(vec![item]));
        }
        let wanted = self.subschema(contains, level + 1, within)?;
        let fits = admits(contains, &wanted) == Some(true) && (!schema.has("items") || admits(schema.raw("items"), &wanted) == Some(true));
        fits.then(|| Value::List(vec![wanted]))
    }

    fn text(&self, schema: &Map) -> &str {
        let of = |format: &str| self.samples.get(format).map(String::as_str).or_else(|| sample(format));
        schema.text("format").and_then(of).unwrap_or("string")
    }
}

/// The `example` of a node, or the first of its `examples`.
pub fn illustration(node: &Map) -> Option<Value> {
    if let Some(example) = node.raw("example") {
        return Some(example.clone());
    }
    let examples = node.raw("examples").filter(|examples| examples.is_array() && !examples.is_empty())?;
    let first = match examples {
        // The order of the names is nobody's choice, so it is the lowest name.
        Value::Map(named) => named.iter().min_by_key(|(name, _)| *name).map(|(_, example)| example),
        listed => listed.items().next(),
    };
    Some(first.map(|first| first.as_map().and_then(|first| first.raw("value")).unwrap_or(first).clone()).unwrap_or_default())
}

fn stated(schema: &Map) -> Option<Value> {
    let first = |values: &Value| values.items().next().cloned();
    schema
        .raw("const")
        .cloned()
        .or_else(|| illustration(schema))
        .or_else(|| schema.raw("default").cloned())
        .or_else(|| schema.raw("enum").and_then(first))
}

fn object_of(members: Map) -> Value {
    if members.is_empty() { Value::empty_object() } else { members.into() }
}

fn type_of(schema: &Map) -> Option<&str> {
    match schema.raw("type") {
        Some(types) if types.is_array() => {
            return Some(types.items().filter_map(Value::as_str).find(|name| *name != "null").unwrap_or("null"));
        }
        Some(Value::Text(name)) => return Some(name),
        _ => {}
    }
    if ["properties", "required", "additionalProperties"].iter().any(|keyword| schema.get(keyword).is_some()) {
        return Some("object");
    }
    schema.get("items").map(|_| "array")
}

fn empty(schema: &Map) -> Value {
    match type_of(schema) {
        Some("array") => Value::List(Vec::new()),
        Some("string") => "".into(),
        Some("integer" | "number") => Value::Int(0),
        Some("boolean") => false.into(),
        _ => Value::empty_object(),
    }
}

/// Whether a schema allows a value, or nothing where it has a keyword that is not understood here.
fn admits(schema: Option<&Value>, value: &Value) -> Option<bool> {
    let schema = match schema {
        Some(Value::Bool(allows)) => return Some(*allows),
        Some(Value::Map(schema)) => schema,
        Some(Value::List(items)) if !items.is_empty() => return None,
        _ => return Some(true),
    };
    all(schema.iter().map(|(keyword, constraint)| match keyword.as_str() {
        "type" => is_of_type(constraint, value),
        "const" => equal(constraint, value),
        "enum" => is_listed(constraint, value),
        keyword => is_annotation(keyword).then_some(true),
    }))
}

/// False as soon as one is, true where all are, and otherwise nothing.
fn all(answers: impl Iterator<Item = Option<bool>>) -> Option<bool> {
    let mut all = Some(true);
    for answer in answers {
        match answer {
            Some(false) => return Some(false),
            Some(true) => {}
            None => all = None,
        }
    }
    all
}

fn is_listed(constraint: &Value, value: &Value) -> Option<bool> {
    if !constraint.is_array() || constraint.is_empty() {
        return None;
    }
    all(constraint.items().map(|member| equal(member, value).map(|same| !same))).map(|none| !none)
}

fn is_of_type(constraint: &Value, value: &Value) -> Option<bool> {
    let named: Vec<&str> = match constraint {
        Value::Text(name) => vec![name],
        other => other.items().filter_map(Value::as_str).collect(),
    };
    if named.is_empty() {
        return None;
    }
    let is: &[&str] = match value {
        Value::Null => &["null"],
        Value::Bool(_) => &["boolean"],
        Value::Int(_) => &["integer", "number"],
        Value::Float(number) if number.is_finite() && number.fract() == 0.0 => &["integer", "number"],
        Value::Float(_) => &["number"],
        Value::Text(_) => &["string"],
        Value::List(_) => &["array"],
        Value::Map(_) | Value::Object(_) => &["object"],
    };
    Some(is.iter().any(|name| named.contains(name)))
}

/// Two lists or objects are not compared.
fn equal(a: &Value, b: &Value) -> Option<bool> {
    let holds = |value: &Value| matches!(value, Value::List(_) | Value::Map(_) | Value::Object(_));
    Some(match (a, b) {
        (a, b) if holds(a) && holds(b) => return None,
        (Value::Null, Value::Null) => true,
        (Value::Bool(a), Value::Bool(b)) => a == b,
        (Value::Text(a), Value::Text(b)) => a == b,
        (Value::Int(a), Value::Int(b)) => *a as f64 == *b as f64,
        (Value::Int(a), Value::Float(b)) | (Value::Float(b), Value::Int(a)) => *a as f64 == *b,
        (Value::Float(a), Value::Float(b)) => a == b,
        _ => false,
    })
}
