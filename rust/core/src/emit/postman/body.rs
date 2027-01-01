//! The body of a request.

use super::{BODY_TYPES, Collection, SPACE, as_text, description, set_text};
use crate::diagnostic::{self, Diagnostic};
use crate::emit::example::illustration;
use crate::json::{self, Refusal};
use crate::map::Map;
use crate::value::Value;
use std::collections::HashSet;

/// How many `allOf`s inside each other are read for the fields of a form.
const MOST_LEVELS: usize = 8;

impl Collection<'_> {
    /// The media type of the body that is sent, and the body.
    pub fn request_body(&mut self, operation: &Map, signature: &str) -> Result<(Option<String>, Option<Value>), Refusal> {
        let written = self.follow(operation.array("requestBody").into_owned());
        let content = written.node.array("content");
        if written.dangling.is_some() || content.is_empty() {
            return Ok((None, None));
        }
        let media_type = preferred(&content, &BODY_TYPES);
        let body = self.body(media_type, &content.array(media_type), signature)?;
        Ok((Some(media_type.to_owned()), body))
    }

    fn body(&mut self, media_type: &str, media: &Map, signature: &str) -> Result<Option<Value>, Refusal> {
        let base = media_type.split(';').next().unwrap_or_default().trim_matches(SPACE).to_ascii_lowercase();
        let schema = self.follow(media.array("schema").into_owned());
        let schema = match schema.dangling {
            None => schema.node,
            Some(reference) => {
                self.report_once("postman.body-unresolved", &reference, Some(signature), format!("The {base} body is documented as `{reference}`, which the document does not define, so the request is sent with no body."));
                Map::new()
            }
        };

        if base == "application/json" || base.ends_with("+json") {
            return Ok(Some(raw(self.json(media, schema)?, "json")));
        }
        if matches!(base.as_str(), "application/x-www-form-urlencoded" | "multipart/form-data") {
            return Ok(self.form(&base, media, &schema, signature));
        }
        if base.starts_with("text/") {
            let value = illustration(media).or_else(|| if schema.is_empty() { None } else { self.examples.of(Some(&schema.into())) });
            return Ok(Some(raw(value.as_ref().and_then(Value::as_str).unwrap_or_default().to_owned(), "text")));
        }
        self.report_once(
            "postman.body-media-type",
            &base,
            None,
            format!("No example body can be built for `{base}`, so requests using it are sent empty."),
        );
        if base != "application/octet-stream" {
            return Ok(Some(raw(String::new(), "text")));
        }
        let file = Map::new().with("key", "file").with("type", "file").with("src", Value::Null);
        Ok(Some(Map::new().with("mode", "formdata").with("formdata", vec![file.into()]).into()))
    }

    /// The stated example of a JSON body or one made from its schema, as text.
    pub fn json(&self, media: &Map, schema: Map) -> Result<String, Refusal> {
        let value = match illustration(media) {
            Some(stated) => stated,
            None if schema.is_empty() => return Ok(String::new()),
            None => match self.examples.of(Some(&schema.into())) {
                Some(made) => made,
                None => return Ok(String::new()),
            },
        };
        let value = if matches!(value, Value::Null) { Value::empty_object() } else { value };
        Ok(json::write(&value)?.trim_end_matches('\n').to_owned())
    }

    /// The fields of a form, or nothing where there are none to send.
    fn form(&mut self, base: &str, media: &Map, schema: &Map, signature: &str) -> Option<Value> {
        let (mut properties, required) = self.fields(schema, &mut HashSet::new(), 0);
        if properties.is_empty() {
            let other = schema.get("type").is_some_and(|kind| kind.as_str() != Some("object"));
            if other {
                self.diagnostics.push(
                    Diagnostic::warning(
                        "postman.body-not-object",
                        format!("The {base} body is not an object, and a form body is a list of fields — the collection sends it empty."),
                    )
                    .route(Some(signature.to_owned())),
                );
            }
            return None;
        }
        properties.sort_keys();
        let stated = illustration(media).and_then(Value::into_array).unwrap_or_default();
        let mode = if base == "multipart/form-data" { "formdata" } else { "urlencoded" };

        let mut fields: Vec<Value> = Vec::new();
        for (key, schema) in properties.iter() {
            let Some(made) = self.examples.of(Some(schema)) else { continue };
            let property = properties.array(key);
            let is_file = property.text("format") == Some("binary") || property.get("contentMediaType").is_some();
            let mut field = Map::new().with("key", key.as_str());
            if is_file && mode == "formdata" {
                field = field.with("type", "file").with("src", Value::Null);
            } else {
                field = field.with("value", as_text(stated.raw(key).unwrap_or(&made))).with("type", "text");
            }
            if !required.contains(key) {
                field.set("disabled", true);
            }
            set_text(&mut field, "description", description::text(&property, "description").to_owned());
            fields.push(field.into());
        }
        (!fields.is_empty()).then(|| Map::new().with("mode", mode).with(mode, fields).into())
    }

    /// The properties of a schema and of everything in its `allOf`, with the names of the required ones.
    fn fields(&self, schema: &Map, read: &mut HashSet<String>, level: usize) -> (Map, HashSet<String>) {
        let mut properties = schema.array("properties").into_owned();
        let mut required: HashSet<String> = schema.list("required").into_iter().filter_map(Value::as_str).map(str::to_owned).collect();
        if level >= MOST_LEVELS {
            return (properties, required);
        }
        for branch in schema.list("allOf").into_iter().filter(|branch| branch.is_array()) {
            let branch = self.follow(branch.clone().into_array().unwrap_or_default());
            if branch.dangling.is_some() || branch.at.is_some_and(|at| !read.insert(at)) {
                continue;
            }
            let (more, also_required) = self.fields(&branch.node, read, level + 1);
            properties.fill_from(more);
            required.extend(also_required);
        }
        (properties, required)
    }

    /// Reports something the first time it is met.
    fn report_once(&mut self, code: &'static str, what: &str, signature: Option<&str>, message: String) {
        let named = diagnostic::plain(&format!("`{what}`"));
        if !self.diagnostics.iter().any(|said| said.code == code && said.message.contains(&named)) {
            self.diagnostics.push(Diagnostic::warning(code, message).route(signature.map(str::to_owned)));
        }
    }
}

/// The first of the preferred media types there is, or the first in order, JSON of any kind before the rest.
pub fn preferred<'a>(content: &'a Map, preference: &[&str]) -> &'a str {
    let types = || content.keys().map(String::as_str);
    let wanted = preference.iter().find_map(|wanted| types().find(|name| name == wanted));
    wanted.or_else(|| types().filter(|name| name.ends_with("+json")).min()).or_else(|| types().min()).unwrap_or("application/json")
}

fn raw(body: String, language: &str) -> Value {
    let options = Map::new().with("raw", Map::new().with("language", language));
    Map::new().with("mode", "raw").with("raw", body).with("options", options).into()
}
