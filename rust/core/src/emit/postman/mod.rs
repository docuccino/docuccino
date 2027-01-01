//! A Postman collection (v2.1.0): a folder for each tag, a request for each operation, and the documented responses as
//! saved examples. It has no ids, so that the same document always makes the same collection.

mod auth;
mod body;
mod description;
mod folders;
mod headers;
mod saved_example;
mod url;

use super::example::Examples;
use super::{Options, openapi32};
use crate::diagnostic::Diagnostic;
use crate::document::METHODS;
use crate::json::Refusal;
use crate::map::Map;
use crate::php;
use crate::refs::{Followed, follow};
use crate::value::Value;
use folders::Operation;

const SCHEMA_URL: &str = "https://schema.getpostman.com/json/collection/v2.1.0/collection.json";

/// Enough for the statuses an operation usually has; with more of them a collection is hard to find a way through.
const MOST_EXAMPLES: usize = 6;

const BODY_TYPES: [&str; 3] = ["application/json", "application/x-www-form-urlencoded", "multipart/form-data"];

/// PHP's `trim`, which takes off less than Rust's.
const SPACE: [char; 6] = [' ', '\t', '\n', '\r', '\0', '\u{b}'];

pub fn make(document: Map, options: &Options, diagnostics: &mut Vec<Diagnostic>) -> Result<Map, Refusal> {
    if options.yaml {
        diagnostics.push(Diagnostic::warning("postman.yaml-ignored", "A Postman collection has no YAML form; wrote JSON."));
    }
    let document = openapi32::make(document, &Options::default(), false, diagnostics);
    let components = document.array("components").into_owned();
    let only_components = Map::new().with("components", components.clone()).into();
    let mut collection = Collection {
        components: &components,
        only_components: &only_components,
        examples: Examples::new(&components, &options.format_samples),
        diagnostics,
        truncated: Vec::new(),
    };
    let made = collection.make(document);
    collection.examples.result()?;
    made
}

struct Collection<'a> {
    components: &'a Map,
    /// The document as the parts of an operation may refer to it: its components and nothing else.
    only_components: &'a Value,
    examples: Examples<'a>,
    diagnostics: &'a mut Vec<Diagnostic>,
    /// The operations with more responses than are kept, and how many they have.
    truncated: Vec<String>,
}

impl Collection<'_> {
    fn make(&mut self, document: Map) -> Result<Map, Refusal> {
        let root = Value::Map(document.clone());
        let servers = document.list("servers");
        let variables = self.variables(servers.first().copied());
        let operations = self.operations(&document, &root)?;
        self.report_truncated();

        let info = document.array("info");
        let mut about = Map::new().with("name", info.text("title").unwrap_or("API"));
        set_text(&mut about, "description", description::collection(&info, &servers, &variables));
        about.set("schema", SCHEMA_URL);
        let mut collection = Map::new().with("info", about).with("item", folders::tree(&document.list("tags"), operations));
        let security = document.list("security");
        if !security.is_empty() {
            self.report_auth(&security, None);
            if let Some(auth) = self.auth(&security) {
                collection.set("auth", auth.into_value());
            }
        }
        collection.set("variable", variables);
        self.report_dropped(&document, &root);
        Ok(collection)
    }

    /// Follows a reference from within an operation.
    fn follow(&self, node: Map) -> Followed {
        follow(self.only_components, node)
    }

    fn operations(&mut self, document: &Map, root: &Value) -> Result<Vec<Operation>, Refusal> {
        let paths = document.array("paths");
        let mut templates: Vec<&String> = paths.keys().collect();
        templates.sort();

        let mut out = Vec::new();
        for template in templates {
            let item = follow(root, paths.array(template).into_owned());
            if item.dangling.is_some() {
                continue;
            }
            for method in METHODS {
                let Some(operation) = item.node.raw(method).filter(|operation| operation.is_array()) else { continue };
                let operation = operation.clone().into_array().unwrap_or_default();
                let tags = operation.list("tags").into_iter().filter_map(Value::as_str).filter(|tag| description::is_said(tag));
                out.push(Operation {
                    tags: tags.map(str::to_owned).collect(),
                    item: self.item(method, template, &operation, &item.node.list("parameters"), document)?.into(),
                });
            }
        }
        Ok(out)
    }

    fn item(&mut self, method: &str, template: &str, operation: &Map, shared: &[&Value], document: &Map) -> Result<Map, Refusal> {
        let method = method.to_uppercase();
        let signature = format!("{method} {template}");
        let parameters = self.parameters(shared.iter().copied().chain(operation.list("parameters")));
        let (content_type, body) = self.request_body(operation, &signature)?;

        let mut request = Map::new();
        if let Some(auth) = self.operation_auth(operation, document, &signature) {
            request.set("auth", auth);
        }
        request.set("method", method);
        request.set("header", self.headers(&parameters, operation, content_type.as_deref()));
        if let Some(body) = body {
            request.set("body", body);
        }
        request.set("url", self.url(template, &parameters, &signature));
        set_text(&mut request, "description", description::request(operation));

        let name = ["summary", "operationId"].into_iter().find_map(|key| operation.text(key).filter(|name| !name.is_empty()));
        let mut item = Map::new().with("name", name.unwrap_or(&signature)).with("request", request.clone());
        let responses = self.responses(operation, &request.into(), &signature)?;
        if !responses.is_empty() {
            item.set("response", responses);
        }
        Ok(item)
    }

    fn responses(&mut self, operation: &Map, request: &Value, signature: &str) -> Result<Vec<Value>, Refusal> {
        let responses = operation.array("responses");
        let codes = statuses(&responses);
        if codes.len() > MOST_EXAMPLES {
            self.truncated.push(format!("{signature} ({})", codes.len()));
        }
        codes.iter().take(MOST_EXAMPLES).map(|code| self.saved_example(code, responses.array(code).into_owned(), request)).collect()
    }

    fn report_truncated(&mut self) {
        let many = match self.truncated.len() {
            0 => return,
            1 => "One operation documents more responses than the collection saves, so it keeps".to_owned(),
            count => format!("{count} operations document more responses than the collection saves, so each keeps"),
        };
        self.diagnostics.push(Diagnostic::info(
            "postman.examples-truncated",
            format!("{many} the first {MOST_EXAMPLES} by status to stay navigable: {}.", self.truncated.join(", ")),
        ));
    }

    fn report_dropped(&mut self, document: &Map, root: &Value) {
        let webhooks = document.array("webhooks");
        if !webhooks.is_empty() {
            let mut names: Vec<&str> = webhooks.keys().map(String::as_str).collect();
            names.sort_unstable();
            self.diagnostics.push(Diagnostic::warning(
                "postman.webhooks-dropped",
                format!(
                    "A Postman collection describes requests you send, so it cannot carry the webhooks this API delivers ({}).",
                    names.join(", ")
                ),
            ));
        }

        let mut with_callbacks = Vec::new();
        for (template, item) in document.array("paths").iter().filter(|(_, item)| item.is_array()) {
            let item = follow(root, item.clone().into_array().unwrap_or_default()).node;
            let has = |method: &&str| !item.array(method).array("callbacks").is_empty();
            with_callbacks.extend(METHODS.iter().copied().filter(has).map(|method| format!("{} {template}", method.to_uppercase())));
        }
        with_callbacks.sort();
        self.diagnostics.extend(with_callbacks.into_iter().map(|signature| {
            Diagnostic::warning(
                "postman.callbacks-dropped",
                "The callbacks this operation declares have no Postman equivalent; they are not in the collection.",
            )
            .route(Some(signature))
        }));
    }
}

/// The responses that have a status of their own, in order; not `default` or `4XX`.
fn statuses(responses: &Map) -> Vec<&str> {
    let mut codes: Vec<&str> = responses.keys().map(String::as_str).filter(|code| is_digits(code)).collect();
    codes.sort_unstable();
    codes
}

fn is_digits(text: &str) -> bool {
    !text.is_empty() && text.bytes().all(|byte| byte.is_ascii_digit())
}

fn set_text(map: &mut Map, key: &str, text: String) {
    if !text.is_empty() {
        map.set(key, text);
    }
}

/// A value as one piece of text, as a query or a form field holds it. An object has no such form.
fn as_text(value: &Value) -> String {
    match value {
        Value::Bool(flag) => flag.to_string(),
        Value::Float(number) if !number.is_finite() => String::new(),
        Value::List(_) | Value::Map(_) => value.items().map(as_text).collect::<Vec<_>>().join(","),
        other => php::text_of(other).unwrap_or_default(),
    }
}
