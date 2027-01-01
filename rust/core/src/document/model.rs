//! The members Docuccino knows, each kept only where it is of the right shape and in a fixed order; the rest of
//! an object follows as it was. The PHP core does this by filling its document classes and writing them out again.

use super::{METHODS, use_sites};
use crate::diagnostic;
use crate::map::Map;
use crate::php;
use crate::value::Value;

/// A document as the outputs start from it.
pub fn read(document: Map) -> Map {
    let mut from = Fields::of(use_sites::lower(document));
    from.text_or_empty("openapi");
    from.text("jsonSchemaDialect");
    from.array("info");
    from.convert("servers", list_of_maps);
    from.convert("security", security_requirements);
    from.convert("tags", list_of_maps);
    from.convert("paths", |paths| map_of(paths, path_item));
    from.convert("webhooks", |webhooks| map_of(webhooks, path_item));
    from.object("components", components);
    from.object("x-docuccino", document_extension);
    from.with_rest()
}

/// Moves members from an object being read to one being written.
struct Fields {
    from: Map,
    out: Map,
}

impl Fields {
    fn of(from: Map) -> Self {
        Self { from, out: Map::new() }
    }

    /// Takes a member out, `null` standing for one that is absent.
    fn take(&mut self, key: &str) -> Value {
        self.from.take(key).unwrap_or_default()
    }

    /// Keeps the member if it answers to `right`.
    fn keep(&mut self, key: &str, right: fn(&Value) -> bool) {
        let value = self.take(key);
        if right(&value) {
            self.out.set(key, value);
        }
    }

    fn text(&mut self, key: &str) {
        self.keep(key, |value| matches!(value, Value::Text(_)));
    }

    fn texts(&mut self, keys: &[&str]) {
        keys.iter().for_each(|key| self.text(key));
    }

    fn flag(&mut self, key: &str) {
        self.keep(key, |value| matches!(value, Value::Bool(_)));
    }

    fn int(&mut self, key: &str) {
        self.keep(key, |value| matches!(value, Value::Int(_)));
    }

    fn array(&mut self, key: &str) {
        self.keep(key, Value::is_array);
    }

    fn text_or_empty(&mut self, key: &str) {
        let value = self.take(key);
        self.out.set(key, if value.as_str().is_some() { value } else { "".into() });
    }

    /// Text, a number or a flag, written as text as a PHP cast would.
    fn cast_to_text(&mut self, key: &str) {
        let value = self.take(key);
        self.out.set(key, php::text_of(&value).unwrap_or_default());
    }

    /// An array member as `read` makes it, dropped where it is not an array.
    fn convert(&mut self, key: &str, read: impl Fn(Value) -> Value) {
        let value = self.take(key);
        if value.is_array() {
            self.out.set(key, read(value));
        }
    }

    /// As [`Fields::convert`], dropped also where nothing is left of it.
    fn convert_some(&mut self, key: &str, read: impl Fn(Value) -> Value) {
        let read = read(self.take(key));
        if !read.is_empty() {
            self.out.set(key, read);
        }
    }

    fn object(&mut self, key: &str, read: impl Fn(Map) -> Map) {
        if let Some(map) = self.take(key).into_array() {
            self.out.set(key, read(map));
        }
    }

    /// A schema slot: a flag stays one, and anything that is neither a flag nor a map becomes an empty schema.
    fn schema(&mut self, key: &str) {
        match self.take(key) {
            Value::Null => {}
            value => self.out.set(key, schema(value)),
        }
    }

    fn extension(&mut self) {
        if let Some(map) = self.take("x-docuccino").into_array() {
            let extension = node_extension(map);
            if !extension.is_empty() {
                self.out.set("x-docuccino", extension);
            }
        }
    }

    /// What was written, then every member not taken.
    fn with_rest(mut self) -> Map {
        self.out.fill_from(self.from);
        self.out
    }
}

/// Every item that is an array, read and in a list.
fn list_of(value: Value, read: impl Fn(Map) -> Map) -> Value {
    value.into_items().into_iter().filter_map(Value::into_array).map(|map| read(map).into()).collect::<Vec<_>>().into()
}

fn list_of_maps(value: Value) -> Value {
    Value::List(value.into_items().into_iter().filter(Value::is_array).collect())
}

/// Every member that is an array, read and under its own name.
fn map_of(value: Value, read: impl Fn(Map) -> Map) -> Value {
    let members = value.into_array().unwrap_or_default();
    members.into_iter().filter_map(|(key, member)| Some((key, read(member.into_array()?).into()))).collect::<Map>().into()
}

fn list_of_texts(value: Value) -> Value {
    Value::List(value.into_items().into_iter().filter(|item| item.as_str().is_some()).collect())
}

fn map_of_texts(value: Value) -> Value {
    let mut members = value.into_members().unwrap_or_default();
    members.retain(|_, member| member.as_str().is_some());
    members.into()
}

/// The requirements of a `security` list. One written as a bare map, `{"bearerAuth": []}` with no list round it,
/// is read as one requirement and put last.
fn security_requirements(value: Value) -> Value {
    let mut out = Vec::new();
    let mut bare = Map::new();
    for (key, item) in value.into_array().unwrap_or_default() {
        if !php::is_int_key(&key) {
            bare.set(key, item);
        } else if let Some(requirement) = item.into_members() {
            out.push(requirement.into());
        }
    }
    if !bare.is_empty() {
        out.push(bare.into());
    }
    out.into()
}

fn schema(value: Value) -> Value {
    match value {
        Value::Bool(_) => value,
        other => other.into_members().unwrap_or_default().into(),
    }
}

fn path_item(item: Map) -> Map {
    let mut from = Fields::of(item);
    let operations: Vec<_> = METHODS.iter().map(|method| (method, from.take(method))).collect();
    let parameters = list_of(from.take("parameters"), parameter);
    from.extension();

    let mut out = from.with_rest();
    if !parameters.is_empty() {
        out.set("parameters", parameters);
    }
    for (method, body) in operations {
        if let Some(body) = body.into_array() {
            out.set(*method, operation(body));
        }
    }
    out
}

fn operation(operation: Map) -> Map {
    let mut from = Fields::of(operation);
    from.extension();
    from.texts(&["operationId", "summary", "description"]);
    from.flag("deprecated");
    from.convert_some("tags", list_of_texts);
    from.convert("security", security_requirements);
    from.convert_some("parameters", |parameters| list_of(parameters, parameter));
    from.convert_some("responses", |responses| map_of(responses, response));
    from.with_rest()
}

fn parameter(parameter: Map) -> Map {
    let mut from = Fields::of(parameter);
    from.extension();
    from.texts(&["name", "in", "description"]);
    from.flag("required");
    from.flag("deprecated");
    from.schema("schema");
    from.with_rest()
}

fn response(response: Map) -> Map {
    let mut from = Fields::of(response);
    from.extension();
    from.texts(&["$ref", "description"]);
    from.array("headers");
    from.array("content");
    from.with_rest()
}

fn components(components: Map) -> Map {
    let mut from = Fields::of(components);
    from.convert_some("schemas", |schemas| {
        let members = schemas.into_array().unwrap_or_default();
        members.into_iter().map(|(name, member)| (name, schema(member))).collect::<Map>().into()
    });
    from.convert_some("responses", |responses| map_of(responses, response));
    from.convert_some("parameters", |parameters| map_of(parameters, parameter));
    from.with_rest()
}

/// The `x-docuccino` of a node: its id, where its members came from, and what to mock it with.
fn node_extension(extension: Map) -> Map {
    let mut from = Fields::of(extension);
    from.text("id");
    from.convert_some("provenance", |records| list_of(records, provenance_record));
    from.array("mock");
    from.with_rest()
}

fn provenance_record(record: Map) -> Map {
    let mut from = Fields::of(record);
    from.text_or_empty("producer");
    from.text_or_empty("layer");
    from.convert_some("fields", list_of_texts);
    from.object("source", source);
    match from.take("confidence") {
        Value::Int(number) => from.out.set("confidence", Value::Float(number as f64)),
        number @ Value::Float(_) => from.out.set("confidence", number),
        _ => {}
    }
    from.convert_some("overrode", |entries| {
        list_of(entries, |entry| {
            let mut from = Fields::of(entry);
            from.text_or_empty("field");
            from.keep("value", |value| !matches!(value, Value::Null));
            from.text("producer");
            from.out
        })
    });
    from.out
}

fn source(source: Map) -> Map {
    let mut from = Fields::of(source);
    from.text_or_empty("file");
    from.int("line");
    from.text("symbol");
    from.out
}

/// The `x-docuccino` of the document itself.
fn document_extension(extension: Map) -> Map {
    let mut from = Fields::of(extension);
    from.object("document", |document| {
        let mut from = Fields::of(document);
        from.text_or_empty("id");
        from.texts(&["configHash", "contentHash"]);
        from.out
    });
    from.object("generator", |generator| {
        let mut from = Fields::of(generator);
        ["name", "version", "specVersion"].iter().for_each(|key| from.text_or_empty(key));
        from.text("schema");
        from.out
    });
    from.object("content", |content| {
        let mut from = Fields::of(content);
        from.convert_some("pages", |pages| list_of(pages, page));
        from.convert_some("nav", |nav| list_of(nav, nav_node));
        from.out
    });
    from.convert_some("workflows", |workflows| list_of(workflows, workflow));
    from.convert_some("diagnostics", |diagnostics| list_of(diagnostics, reported));
    from.with_rest()
}

fn page(page: Map) -> Map {
    let mut from = Fields::of(page);
    from.cast_to_text("id");
    from.cast_to_text("slug");
    from.texts(&["title", "summary"]);
    from.int("order");
    from.convert_some("tags", list_of_texts);
    from.text("content");
    from.convert_some("provenance", |records| list_of(records, provenance_record));
    from.out
}

fn nav_node(node: Map) -> Map {
    let mut from = Fields::of(node);
    from.cast_to_text("type");
    from.texts(&["ref", "title"]);
    from.convert_some("children", |children| list_of(children, nav_node));
    from.out
}

/// A diagnostic the document carries, from the build that made it.
fn reported(diagnostic: Map) -> Map {
    let mut from = Fields::of(diagnostic);
    let severity = match from.take("severity").as_str() {
        Some(known @ ("error" | "warning" | "info" | "hint")) => known.into(),
        _ => Value::from("info"),
    };
    from.out.set("severity", severity);
    for key in ["code", "message"] {
        let text = diagnostic::plain(from.take(key).as_str().unwrap_or_default());
        from.out.set(key, text);
    }
    from.object("source", source);
    from.text("routeSignature");
    if let Some(help) = from.take("help").as_str() {
        from.out.set("help", diagnostic::plain_lines(help));
    }
    from.out
}

fn workflow(workflow: Map) -> Map {
    let mut from = Fields::of(workflow);
    from.cast_to_text("id");
    from.texts(&["summary", "description"]);
    from.keep("inputs", |inputs| inputs.is_array() && !inputs.is_empty());
    let steps = list_of(from.take("steps"), workflow_step);
    from.out.set("steps", steps);
    from.convert_some("outputs", map_of_texts);
    from.convert_some("dependsOn", list_of_texts);
    from.out
}

fn workflow_step(step: Map) -> Map {
    let mut from = Fields::of(step);
    from.cast_to_text("id");
    from.cast_to_text("operation");
    from.texts(&["operationId", "operationPath", "workflowId", "channelPath", "description"]);
    from.convert_some("parameters", |parameters| {
        list_of(parameters, |parameter| {
            let mut from = Fields::of(parameter);
            from.cast_to_text("name");
            from.cast_to_text("in");
            from.keep("value", |_| true);
            from.out
        })
    });
    from.object("body", |body| {
        let mut from = Fields::of(body);
        from.cast_to_text("contentType");
        from.keep("payload", |_| true);
        from.convert_some("replacements", list_of_maps);
        from.out
    });
    from.convert_some("outputs", map_of_texts);
    from.convert_some("successCriteria", |criteria| list_of(criteria, criterion));

    let outcomes = from.take("outcomes").into_items().into_iter().filter_map(Value::into_array).filter_map(step_outcome);
    let outcomes: Vec<Value> = outcomes.map(Value::from).collect();
    if !outcomes.is_empty() {
        from.out.set("outcomes", outcomes);
    }
    from.out
}

fn criterion(criterion: Map) -> Map {
    let mut from = Fields::of(criterion);
    from.cast_to_text("condition");
    from.text("context");
    // Arazzo states a type as a name, or as a map of a name and the version of that language.
    let stated = from.take("type");
    let typed = stated.as_map().cloned().unwrap_or_default();
    let name = typed.get("type").unwrap_or(&stated).as_str().unwrap_or("simple");
    from.out.set("type", name);
    let own = from.take("version");
    if let Some(version) = typed.get("version").unwrap_or(&own).as_str() {
        from.out.set("version", version);
    }
    from.out
}

fn step_outcome(outcome: Map) -> Option<Map> {
    let mut from = Fields::of(outcome);
    from.cast_to_text("on");
    from.cast_to_text("action");
    if !matches!(from.out.text("on"), Some("success" | "failure")) || !matches!(from.out.text("action"), Some("goto" | "end" | "retry")) {
        return None;
    }
    from.texts(&["name", "stepId", "workflowId"]);
    from.keep("retryAfter", Value::is_number);
    from.int("retryLimit");
    from.convert_some("criteria", |criteria| list_of(criteria, criterion));
    from.keep("default", |value| matches!(value, Value::Bool(true)));
    Some(from.out)
}
