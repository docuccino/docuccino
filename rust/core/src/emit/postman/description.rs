//! The prose of a collection.

use super::SPACE;
use crate::map::Map;
use crate::php;
use crate::value::Value;

/// How a deprecation is marked in a description that has already been given one.
const DEPRECATED: &str = "**Deprecated:**";

pub fn collection(info: &Map, servers: &[&Value], variables: &[Value]) -> String {
    let mut sections = vec![first_said(info, ["description", "summary"])];
    let others = lines(servers.iter().skip(1).filter_map(|server| listed(server.as_map()?, "url")));
    if !others.is_empty() {
        sections.push(format!("## Servers\n\nThis collection targets the first server. The API is also served at:\n\n{others}"));
    }
    let blank = variables.iter().filter_map(Value::as_map).filter(|variable| variable.text("value").is_none_or(str::is_empty));
    let blank = lines(blank.filter_map(|variable| listed(variable, "key")));
    if !blank.is_empty() {
        sections.push(format!("## Variables\n\nSet these collection variables before sending a request:\n\n{blank}"));
    }
    let about = about(info);
    if !about.is_empty() {
        sections.push(format!("## About\n\n{about}"));
    }
    sections.retain(|section| !section.is_empty());
    sections.join("\n\n")
}

/// `` - `name` — description ``
fn listed(node: &Map, name: &str) -> Option<String> {
    let name = text(node, name);
    let description = text(node, "description");
    match (name, description) {
        ("", _) => None,
        (name, "") => Some(format!("- `{name}`")),
        (name, description) => Some(format!("- `{name}` — {description}")),
    }
}

fn lines(lines: impl Iterator<Item = String>) -> String {
    lines.collect::<Vec<_>>().join("\n")
}

fn about(info: &Map) -> String {
    let mut out = Vec::new();
    let contact = info.array("contact");
    let link = |url: &str| if url.is_empty() { String::new() } else { format!("<{url}>") };
    let mut parts = vec![text(&contact, "name").to_owned(), link(text(&contact, "email")), link(text(&contact, "url"))];
    parts.retain(|part| !part.is_empty());
    if !parts.is_empty() {
        out.push(format!("- Contact: {}", parts.join(" ")));
    }
    let license = info.array("license");
    match (text(&license, "name"), text(&license, "url")) {
        ("", _) => {}
        (name, "") => out.push(format!("- Licence: {name}")),
        (name, url) => out.push(format!("- Licence: [{name}]({url})")),
    }
    let terms = text(info, "termsOfService");
    if !terms.is_empty() {
        out.push(format!("- Terms of service: {terms}"));
    }
    out.join("\n")
}

pub fn folder(tag: &Map) -> String {
    first_said(tag, ["description", "summary"])
}

pub fn request(operation: &Map) -> String {
    let mut sections = Vec::new();
    let description = text(operation, "description");
    if matches!(operation.raw("deprecated"), Some(Value::Bool(true))) && !description.contains(DEPRECATED) {
        sections.push("> **Deprecated.** This endpoint may be removed in a future version of the API.".to_owned());
    }
    if !description.is_empty() {
        sections.push(description.to_owned());
    }
    let docs = operation.array("externalDocs");
    let url = text(&docs, "url");
    if !url.is_empty() {
        let label = Some(text(&docs, "description")).filter(|label| is_said(label)).unwrap_or("Further reading");
        sections.push(format!("[{label}]({url})"));
    }
    sections.join("\n\n")
}

/// Its own words, and the values it may have.
pub fn parameter(description: &str, schema: &Map) -> String {
    let values = schema.list("enum").into_iter().filter_map(php::text_of).filter(|value| !value.is_empty());
    let values = values.collect::<Vec<_>>().join(", ");
    match (description, values.as_str()) {
        (description, "") => description.to_owned(),
        ("", values) => format!("One of: {values}."),
        (description, values) => format!("{}. One of: {values}.", description.trim_end_matches('.')),
    }
}

/// The variables that hold a scheme's credentials, and what each is for.
pub fn credentials(key: &str, scheme: &Map) -> Vec<(String, String)> {
    let all = |list: &[(&str, &str)]| list.iter().map(|(name, what)| (format!("{key}{name}"), (*what).to_owned())).collect();
    match (text(scheme, "type"), text(scheme, "scheme").to_ascii_lowercase().as_str()) {
        ("http", "bearer") => all(&[("", "The bearer token sent in the `Authorization` header.")]),
        ("http", "basic" | "digest") => {
            all(&[("Username", "The username to authenticate with."), ("Password", "The password to authenticate with.")])
        }
        ("apiKey", _) => {
            let place = Some(text(scheme, "in")).filter(|place| is_said(place)).unwrap_or("header");
            match text(scheme, "name") {
                "" => all(&[("", "The API key.")]),
                name => vec![(key.to_owned(), format!("The API key, sent as the `{name}` {place}."))],
            }
        }
        ("oauth2", _) => all(&[("ClientId", "The OAuth client id."), ("ClientSecret", "The OAuth client secret.")]),
        _ => Vec::new(),
    }
}

/// The member where it is text, without the space around it.
pub fn text<'a>(node: &'a Map, key: &str) -> &'a str {
    node.text(key).unwrap_or_default().trim_matches(SPACE)
}

fn first_said(node: &Map, keys: [&str; 2]) -> String {
    let [first, second] = keys.map(|key| text(node, key));
    if is_said(first) { first } else { second }.to_owned()
}

/// PHP takes `0` for nothing where it asks whether there is any text, so a tag called `0` is no tag.
pub fn is_said(text: &str) -> bool {
    !matches!(text, "" | "0")
}
