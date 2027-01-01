//! The operations a step can name, by the id of their node.

use crate::document::METHODS;
use crate::map::Map;
use crate::refs::follow;
use crate::value::Value;
use std::collections::HashMap;

pub struct Operation {
    /// The `operationId`, where it has one.
    pub id: Option<String>,
    /// The one status it documents for success, or nothing where there are several.
    pub success: Option<String>,
}

pub struct Operations(HashMap<String, Operation>);

impl Operations {
    pub fn of(document: &Map) -> Self {
        let root = Value::Map(document.clone());
        let mut out = HashMap::new();
        for section in ["paths", "webhooks"] {
            for item in document.list(section).into_iter().filter(|item| item.is_array()) {
                let item = follow(&root, item.clone().into_array().unwrap_or_default()).node;
                for operation in METHODS.iter().filter_map(|method| item.raw(method)?.as_map()) {
                    if let Some(node) = operation.array("x-docuccino").text("id").filter(|node| !node.is_empty()) {
                        out.insert(node.to_owned(), Operation { id: id(operation), success: success(operation) });
                    }
                }
            }
        }
        Self(out)
    }

    pub fn named(&self, node: &str) -> Option<&Operation> {
        self.0.get(node)
    }
}

fn id(operation: &Map) -> Option<String> {
    operation.text("operationId").filter(|id| !id.is_empty()).map(str::to_owned)
}

fn success(operation: &Map) -> Option<String> {
    let responses = operation.array("responses");
    // PHP's `$` lets one newline follow.
    let is_success = |status: &&String| {
        let digits = status.strip_suffix('\n').unwrap_or(status);
        digits.len() == 3 && digits.starts_with('2') && digits.bytes().all(|byte| byte.is_ascii_digit())
    };
    let mut successes = responses.keys().filter(is_success);
    let first = successes.next()?;
    successes.next().is_none().then(|| first.clone())
}
