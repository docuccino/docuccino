//! A documented response as one of a request's saved examples.

use super::{Collection, body, description};
use crate::emit::reason_phrase;
use crate::json::Refusal;
use crate::map::Map;
use crate::php;
use crate::value::Value;

use super::headers::Headers;

impl Collection<'_> {
    pub fn saved_example(&self, code: &str, response: Map, request: &Value) -> Result<Value, Refusal> {
        // PHP reads a number too large to hold as the largest it can.
        let code = code.parse().unwrap_or(i64::MAX);
        let status = reason_phrase::of(code);
        let response = self.follow(response).node;
        let content = response.array("content");
        let media_type = (!content.is_empty()).then(|| body::preferred(&content, &["application/json"]));

        let name = match description::text(&response, "description") {
            "" => format!("{code} {status}"),
            description => format!("{code} {status} — {description}"),
        };
        let (text, language) = match media_type {
            Some(media_type) if is_json(media_type) => {
                let media = content.array(media_type);
                (self.json(&media, media.array("schema").into_owned())?, "json")
            }
            _ => (String::new(), "text"),
        };
        let example = Map::new()
            .with("name", name)
            .with("originalRequest", request.clone())
            .with("status", status)
            .with("code", Value::Int(code))
            .with("header", self.response_headers(media_type, &response))
            .with("cookie", Vec::new())
            .with("body", text)
            .with("_postman_previewlanguage", language);
        Ok(example.into())
    }

    fn response_headers(&self, media_type: Option<&str>, response: &Map) -> Value {
        let mut headers = Headers::default();
        if let Some(media_type) = media_type {
            headers.derived("Content-Type", media_type, true);
        }
        let declared = response.array("headers");
        let mut names: Vec<&String> = declared.keys().filter(|name| !name.eq_ignore_ascii_case("content-type")).collect();
        names.sort();
        for name in names {
            let header = self.follow(declared.array(name).into_owned()).node;
            if let Some(value) = self.examples.of(header.raw("schema")) {
                let description = description::text(&header, "description").to_owned();
                headers.declared(name, php::text_of(&value).unwrap_or_default(), true, description);
            }
        }
        headers.into_value()
    }
}

fn is_json(media_type: &str) -> bool {
    let base = media_type.to_ascii_lowercase();
    base == "application/json" || base.ends_with("+json")
}
