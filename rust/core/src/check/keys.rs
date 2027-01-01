//! Names the published schema allows in the maps that have a rule for them. The schema says this with
//! `unevaluatedProperties`, which the PHP core's validator does not run, so both cores ask for themselves.

use super::meta_schema::{Gate, MetaSchema};
use super::operations::operations;
use super::{Finding, sorted};
use crate::map::Map;
use crate::pointer::child;
use crate::value::Value;

pub fn findings(schema: &MetaSchema, document: &Map) -> Vec<String> {
    let Some(gates) = &schema.gates else { return Vec::new() };
    let mut findings = Vec::new();
    gate(document, &gates.document, "", "/properties", &mut findings);
    for (member, rule, names) in [("paths", "/$defs/paths", &gates.paths), ("components", "/$defs/components", &gates.components)] {
        if let Some(map) = document.raw(member).and_then(Value::json_object) {
            gate(map, names, &format!("/{member}"), rule, &mut findings);
        }
    }
    for (at, operation) in operations(document) {
        if let Some(responses) = operation.raw("responses").and_then(Value::json_object) {
            gate(responses, &gates.responses, &format!("{at}/responses"), "/$defs/responses", &mut findings);
        }
    }
    sorted(findings)
}

fn gate(map: &Map, names: &Gate, at: &str, rule: &str, findings: &mut Vec<Finding>) {
    for key in map.keys().filter(|key| !names.allows(key)) {
        findings.push(Finding {
            at: child(at, key),
            keyword: Some("patternProperties"),
            message: format!("The key \"{key}\" matches none of {}", names.patterns.join(", ")),
            rule: Some(rule.to_owned()),
        });
    }
}
