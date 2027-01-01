//! Every `$ref` into the document has to name something it defines.

use super::{Finding, sorted};
use crate::keywords::{holds_data, name_map};
use crate::map::Map;
use crate::pointer::{child, unescape};
use crate::value::Value;

pub fn findings(document: &Map) -> Vec<String> {
    let mut walk = Walk { document, findings: Vec::new() };
    walk.members(document, "", None, false);
    sorted(walk.findings)
}

struct Walk<'a> {
    document: &'a Map,
    findings: Vec<Finding>,
}

impl Walk<'_> {
    fn node(&mut self, node: &Value, at: &str, names: Option<&str>, links: bool) {
        match node {
            Value::List(items) => {
                items.iter().enumerate().for_each(|(index, item)| self.node(item, &format!("{at}/{index}"), None, false));
            }
            Value::Map(map) | Value::Object(map) => self.members(map, at, names, links),
            _ => {}
        }
    }

    /// `links` says that this is a map of links, or, with no `names`, that it is one of them.
    fn members(&mut self, map: &Map, at: &str, names: Option<&str>, links: bool) {
        for (key, value) in map.iter() {
            // A link gives the values to send, which are data. PHP skips the two names in the map of links too.
            if links && matches!(key.as_str(), "requestBody" | "parameters") {
                continue;
            }
            if names.is_none() && key == "$ref" {
                if let Some(target) = value.as_str().filter(|target| target.starts_with("#/") && !self.resolves(target)) {
                    let message = format!("\"{target}\" names nothing this document defines");
                    self.findings.push(Finding { at: child(at, key), keyword: Some("$ref"), message, rule: None });
                }
                continue;
            }
            if value.as_str().is_some() || holds_data(key, value, names) {
                continue;
            }
            let (inner, links) =
                if names.is_none() && key == "links" { (Some("links"), true) } else { (name_map(key, names), names.is_some() && links) };
            self.node(value, &child(at, key), inner, links);
        }
    }

    fn resolves(&self, target: &str) -> bool {
        let mut steps = target.strip_prefix("#/").unwrap_or(target).split('/').map(|step| unescape(&percent_decoded(step)));
        let mut node = steps.next().and_then(|step| self.document.raw(&step));
        for step in steps {
            node = match node {
                Some(Value::Map(map) | Value::Object(map)) => map.raw(&step),
                Some(Value::List(items)) => item(items, &step),
                _ => None,
            };
        }
        node.is_some()
    }
}

/// PHP reads the step as a number first, so `01` finds the second item.
fn item<'a>(items: &'a [Value], step: &str) -> Option<&'a Value> {
    let digits = !step.is_empty() && step.bytes().all(|byte| byte.is_ascii_digit());
    items.get(step.parse::<usize>().ok().filter(|_| digits)?)
}

fn percent_decoded(text: &str) -> String {
    let bytes = text.as_bytes();
    let mut out = Vec::with_capacity(bytes.len());
    let mut at = 0;
    while let Some(byte) = bytes.get(at) {
        let code = bytes.get(at + 1..at + 3).filter(|_| *byte == b'%').and_then(|digits| std::str::from_utf8(digits).ok());
        match code.filter(|code| code.bytes().all(|digit| digit.is_ascii_hexdigit())).and_then(|code| u8::from_str_radix(code, 16).ok()) {
            Some(byte) => {
                out.push(byte);
                at += 3;
            }
            None => {
                out.push(*byte);
                at += 1;
            }
        }
    }
    // Bytes that are not text name nothing a document can hold.
    String::from_utf8_lossy(&out).into_owned()
}
