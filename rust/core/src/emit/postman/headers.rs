//! The headers of a request or a response, one of each name whatever its case.

use super::set_text;
use crate::map::Map;
use crate::value::Value;

#[derive(Default)]
pub struct Headers(Vec<Header>);

struct Header {
    key: String,
    value: String,
    enabled: bool,
    description: String,
}

impl Headers {
    /// One that follows from the rest of the document, which goes before what is declared under its name.
    pub fn derived(&mut self, key: &str, value: &str, enabled: bool) {
        self.place(Header { key: key.to_owned(), value: value.to_owned(), enabled, description: String::new() }, true);
    }

    pub fn declared(&mut self, key: &str, value: String, enabled: bool, description: String) {
        self.place(Header { key: key.to_owned(), value, enabled, description }, false);
    }

    fn place(&mut self, header: Header, derived: bool) {
        let Some(held) = self.0.iter_mut().find(|held| held.key.eq_ignore_ascii_case(&header.key)) else {
            return self.0.push(header);
        };
        held.enabled |= header.enabled;
        if held.description.is_empty() {
            held.description = header.description;
        }
        if derived {
            (held.key, held.value) = (header.key, header.value);
        }
    }

    pub fn into_value(self) -> Value {
        let written = self.0.into_iter().map(|header| {
            let mut entry = Map::new().with("key", header.key).with("value", header.value);
            if !header.enabled {
                entry.set("disabled", true);
            }
            set_text(&mut entry, "description", header.description);
            entry.into()
        });
        Value::List(written.collect())
    }
}
