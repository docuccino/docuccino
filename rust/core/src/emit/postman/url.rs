//! The URL of a request, its parameters and headers, and the variables of the collection.

use super::headers::Headers;
use super::{Collection, as_text, body, description, set_text, statuses};
use crate::diagnostic::Diagnostic;
use crate::emit::example::illustration;
use crate::emit::server_variables;
use crate::map::Map;
use crate::value::Value;
use std::ops::Range;

const BASE: &str = "baseUrl";

impl Collection<'_> {
    /// The path item's parameters with the operation's own over them, by place and name.
    pub fn parameters<'v>(&self, written: impl Iterator<Item = &'v Value>) -> Vec<Map> {
        let mut merged = Map::new();
        for parameter in written.filter(|parameter| parameter.is_array()) {
            let parameter = self.follow(parameter.clone().into_array().unwrap_or_default());
            if parameter.dangling.is_some() {
                continue;
            }
            if let (Some(name), Some(place)) = (parameter.node.text("name"), parameter.node.text("in")) {
                merged.set(format!("{place}:{name}"), parameter.node.clone());
            }
        }
        merged.into_iter().filter_map(|(_, parameter)| parameter.into_array()).collect()
    }

    pub fn url(&mut self, template: &str, parameters: &[Map], signature: &str) -> Value {
        let path = self.path(template, signature);
        let mut query: Vec<&Map> = placed(parameters, "query").collect();
        query.sort_by_key(|parameter| name_of(parameter));
        let query: Vec<Map> = query.into_iter().flat_map(|parameter| self.query(parameter)).collect();
        let variables = self.path_variables(template, parameters);

        let sent = query.iter().filter(|entry| !entry.has("disabled"));
        let sent = sent.map(|entry| format!("{}={}", entry.text("key").unwrap_or_default(), entry.text("value").unwrap_or_default()));
        let sent = sent.collect::<Vec<_>>().join("&");
        let mark = if sent.is_empty() { "" } else { "?" };

        let mut url = Map::new().with("raw", format!("{{{{{BASE}}}}}/{}{mark}{sent}", path.join("/")));
        url.set("host", vec![format!("{{{{{BASE}}}}}").into()]);
        url.set("path", Value::List(path.into_iter().map(Value::Text).collect()));
        for (key, entries) in [("query", query), ("variable", variables)] {
            if !entries.is_empty() {
                url.set(key, Value::List(entries.into_iter().map(Value::from).collect()));
            }
        }
        url.into()
    }

    /// `/a/{b}` as `a` and `:b`.
    fn path(&mut self, template: &str, signature: &str) -> Vec<String> {
        let mut out = Vec::new();
        for segment in template.split('/').filter(|segment| !segment.is_empty()) {
            // PHP's `$` lets one newline follow.
            let whole = segment.strip_suffix('\n').unwrap_or(segment);
            let name = placeholders(whole).next().filter(|name| name.start == 1 && name.end + 1 == whole.len());
            if let Some(name) = name.and_then(|name| whole.get(name)) {
                out.push(format!(":{name}"));
                continue;
            }
            if segment.contains('{') {
                self.diagnostics.push(Diagnostic::warning("postman.path-template-partial", format!("The `{segment}` segment templates only part of itself, and a Postman path variable stands for a whole segment — it is left literal, so the URL needs editing before the request will run.")).route(Some(signature.to_owned())));
            }
            out.push(segment.to_owned());
        }
        out
    }

    /// In the order the path has them, and after them any it does not have.
    fn path_variables(&self, template: &str, parameters: &[Map]) -> Vec<Map> {
        let mut declared: Map =
            placed(parameters, "path").map(|parameter| (name_of(parameter).to_owned(), parameter.clone().into())).collect();
        let mut ordered: Vec<Value> = placeholders(template).filter_map(|name| declared.take(template.get(name)?)).collect();
        declared.sort_keys();
        ordered.extend(declared.into_iter().map(|(_, parameter)| parameter));
        let written = ordered.into_iter().filter_map(Value::into_array).map(|parameter| {
            let mut entry = Map::new().with("key", name_of(&parameter)).with("value", self.sample(&parameter));
            set_text(&mut entry, "description", describe(&parameter));
            entry
        });
        written.collect()
    }

    /// One entry, or one for each property of a parameter in the `deepObject` style.
    fn query(&self, parameter: &Map) -> Vec<Map> {
        let name = name_of(parameter);
        if self.examples.of(parameter.raw("schema")).is_none() {
            return Vec::new();
        }
        if parameter.text("style") != Some("deepObject") {
            return vec![query_entry(name.to_owned(), self.sample(parameter), is_required(parameter), describe(parameter))];
        }
        let mut properties = parameter.array("schema").array("properties").into_owned();
        if properties.is_empty() {
            let description = format!("Repeat with each filterable field name, e.g. `{name}[status]=draft`.");
            return vec![query_entry(format!("{name}[key]"), String::new(), false, description)];
        }
        properties.sort_keys();
        let entries = properties.iter().filter_map(|(key, schema)| {
            let value = self.examples.of(Some(schema))?;
            let property = properties.array(key);
            let description = description::parameter(description::text(&property, "description"), &property);
            Some(query_entry(format!("{name}[{key}]"), as_text(&value), false, description))
        });
        entries.collect()
    }

    pub fn headers(&self, parameters: &[Map], operation: &Map, content_type: Option<&str>) -> Value {
        let mut headers = Headers::default();
        if let Some(content_type) = content_type {
            headers.derived("Content-Type", content_type, true);
        }
        if let Some(accept) = self.accept(operation) {
            headers.derived("Accept", &accept, true);
        }
        let named = |place: &str| {
            let mut named: Vec<_> = placed(parameters, place).collect();
            named.sort_by_key(|parameter| name_of(parameter));
            named
        };
        for parameter in named("header") {
            let name = name_of(parameter);
            // OpenAPI has these three stated elsewhere, and says to ignore them as parameters.
            if !["accept", "authorization", "content-type"].iter().any(|ignored| name.eq_ignore_ascii_case(ignored)) {
                headers.declared(name, self.sample(parameter), is_required(parameter), describe(parameter));
            }
        }
        let cookies = named("cookie");
        if !cookies.is_empty() {
            let pairs: Vec<String> = cookies.iter().map(|cookie| format!("{}={}", name_of(cookie), self.sample(cookie))).collect();
            headers.derived("Cookie", &pairs.join("; "), cookies.iter().any(|cookie| is_required(cookie)));
        }
        headers.into_value()
    }

    /// The media type of the first success that has one.
    fn accept(&self, operation: &Map) -> Option<String> {
        let responses = operation.array("responses");
        statuses(&responses).into_iter().filter(|code| code.starts_with('2')).find_map(|code| {
            let response = self.follow(responses.array(code).into_owned());
            let content = response.node.array("content");
            let found = response.dangling.is_none() && !content.is_empty();
            found.then(|| body::preferred(&content, &["application/json"]).to_owned())
        })
    }

    /// The base URL, the variables of the first server, and one for each credential.
    pub fn variables(&mut self, server: Option<&Value>) -> Vec<Value> {
        let Some(server) = server.filter(|server| server.is_array()).and_then(|server| server.clone().into_array()) else {
            self.diagnostics.push(Diagnostic::warning(
                "postman.no-server",
                "The document declares no servers, so `baseUrl` is empty — every request needs a host filling in before it will run.",
            ));
            return vec![variable(BASE, "").with("description", "The API base URL.").into()];
        };
        let mut variables = vec![variable(BASE, &doubled(server.text("url").unwrap_or_default())).into()];
        self.server_variables(&server, &mut variables);

        let mut schemes = self.components.array("securitySchemes").into_owned();
        schemes.sort_keys();
        for key in schemes.keys() {
            for (name, what) in description::credentials(key, &schemes.array(key)) {
                variables.push(variable(&name, "").with("description", what).into());
            }
        }
        variables
    }

    fn server_variables(&mut self, server: &Map, out: &mut Vec<Value>) {
        let mut declared = server.array("variables").into_owned();
        declared.sort_keys();
        for name in declared.keys() {
            if name == BASE {
                self.diagnostics.push(Diagnostic::warning("postman.variable-name-collision", format!("A server variable is named `{BASE}`, which the collection already uses for the base URL; it is not published as a variable of its own.")));
                continue;
            }
            let stated = declared.array(name);
            let first = server_variables::first_of_enum(&stated);
            let default = stated.text("default").filter(|default| !default.is_empty());
            if default.is_none() {
                self.diagnostics.push(server_variables::no_default(
                    name,
                    first,
                    "it declares no `enum` to take one from either, so the collection publishes it blank for you to fill in.",
                ));
            }
            let mut entry = variable(name, default.or(first).unwrap_or_default());
            set_text(&mut entry, "description", stated.text("description").unwrap_or_default().to_owned());
            out.push(entry.into());
        }
    }

    fn sample(&self, parameter: &Map) -> String {
        let made = || {
            let schema = Value::from(parameter.array("schema").into_owned());
            self.examples.of(Some(&schema)).unwrap_or_default()
        };
        as_text(&illustration(parameter).unwrap_or_else(made))
    }
}

fn variable(key: &str, value: &str) -> Map {
    Map::new().with("key", key).with("value", value).with("type", "string")
}

fn query_entry(key: String, value: String, required: bool, description: String) -> Map {
    let mut entry = Map::new().with("key", key).with("value", value);
    if !required {
        entry.set("disabled", true);
    }
    set_text(&mut entry, "description", description);
    entry
}

fn placed<'a>(parameters: &'a [Map], place: &str) -> impl Iterator<Item = &'a Map> {
    parameters.iter().filter(move |parameter| parameter.text("in") == Some(place))
}

fn name_of(parameter: &Map) -> &str {
    parameter.text("name").unwrap_or_default()
}

fn is_required(parameter: &Map) -> bool {
    matches!(parameter.raw("required"), Some(Value::Bool(true)))
}

fn describe(parameter: &Map) -> String {
    description::parameter(description::text(parameter, "description"), &parameter.array("schema"))
}

/// Where the names in braces are, as `b` in `/a/{b}`.
fn placeholders(text: &str) -> impl Iterator<Item = Range<usize>> {
    let mut open = None;
    text.char_indices().filter_map(move |(at, character)| match character {
        '{' => {
            open = Some(at + 1);
            None
        }
        '}' => open.take().filter(|start| *start < at).map(|start| start..at),
        _ => None,
    })
}

/// `{name}` as `{{name}}`, which is how Postman writes a variable.
fn doubled(url: &str) -> String {
    let mut out = String::new();
    let mut from = 0;
    for name in placeholders(url) {
        out.push_str(url.get(from..name.start).unwrap_or_default());
        out.push('{');
        out.push_str(url.get(name.clone()).unwrap_or_default());
        out.push_str("}}");
        from = name.end + 1;
    }
    out + url.get(from..).unwrap_or_default()
}
