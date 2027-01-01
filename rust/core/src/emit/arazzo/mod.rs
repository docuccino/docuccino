//! An Arazzo description: the document's workflows, as steps over the operations of its OpenAPI output.

mod inputs;
mod operations;

use super::Options;
use crate::diagnostic::Diagnostic;
use crate::map::Map;
use crate::value::Value;
use operations::Operations;

/// Nothing where no workflow is left to describe, since an Arazzo description has to have one.
pub fn make(document: &Map, options: &Options, diagnostics: &mut Vec<Diagnostic>) -> Option<Map> {
    let extension = document.array("x-docuccino");
    let declared = extension.list("workflows");
    let operations = Operations::of(document);
    let workflows = declared.iter().filter_map(|declared| workflow(declared.as_map()?, &operations, diagnostics));
    let workflows: Vec<Value> = workflows.map(Value::from).collect();
    if workflows.is_empty() {
        let message = if declared.is_empty() {
            "This document declares no workflows, so no Arazzo description was written."
        } else {
            "Every workflow this document declares lost all of its steps, so no Arazzo description was written."
        };
        diagnostics.push(Diagnostic::info("arazzo.no-workflows", message).help("An Arazzo description must carry at least one workflow, and a workflow at least one step, so there is no empty form of one to write."));
        return None;
    }

    let stated = document.array("info");
    let stated = |key: &str| stated.get(key).cloned();
    let mut info = Map::new().with("title", stated("title").unwrap_or("API workflows".into()));
    if let Some(summary) = stated("summary") {
        info.set("summary", summary);
    }
    info.set("version", stated("version").unwrap_or("0.0.0".into()));
    let source = Map::new().with("name", "openapi").with("url", options.source_url.as_str()).with("type", "openapi");
    Some(Map::new().with("arazzo", "1.1.0").with("info", info).with("sourceDescriptions", vec![source.into()]).with("workflows", workflows))
}

fn workflow(workflow: &Map, operations: &Operations, diagnostics: &mut Vec<Diagnostic>) -> Option<Map> {
    let id = workflow.text("id").unwrap_or_default();
    if !is_name(id, "") {
        diagnostics.push(unusable_name("workflow", id, id));
        return None;
    }
    let steps = workflow.list("steps").into_iter().filter_map(|declared| step(declared.as_map()?, id, operations, diagnostics));
    let steps: Vec<Value> = steps.map(Value::from).collect();
    if steps.is_empty() {
        return None;
    }

    let mut out = Map::new().with("workflowId", id);
    for key in ["summary", "description"] {
        if let Some(text) = workflow.text(key) {
            out.set(key, text);
        }
    }
    let inputs = workflow.array("inputs");
    if !inputs.is_empty() {
        out.set("inputs", inputs::with_empty_objects(inputs.into_owned()));
    }
    out.set("steps", steps);
    add_outputs(&mut out, workflow, id, diagnostics);
    Some(out)
}

fn step(step: &Map, workflow: &str, operations: &Operations, diagnostics: &mut Vec<Diagnostic>) -> Option<Map> {
    let id = step.text("id").unwrap_or_default();
    let operation = operations.named(step.text("operation").unwrap_or_default());
    let Some((operation, operation_id)) = operation.and_then(|operation| Some((operation, operation.id.as_deref()?))) else {
        let why = if operation.is_some() { "publishes under no operationId" } else { "does not publish" };
        diagnostics.push(
            Diagnostic::warning("arazzo.step-unresolved", format!("The step \"{id}\" of the workflow \"{workflow}\" names an operation this document {why}, so the step was left out of the Arazzo description."))
                .help("An Arazzo step addresses its operation by operationId, so the operation has to be in the exported description and has to have one."),
        );
        return None;
    };
    if !is_name(id, "") {
        diagnostics.push(unusable_name("step", id, workflow));
        return None;
    }

    let mut out = Map::new().with("stepId", id);
    if let Some(description) = step.text("description") {
        out.set("description", description);
    }
    out.set("operationId", operation_id);
    let mut parameters = Vec::new();
    for parameter in step.list("parameters").into_iter().filter_map(Value::as_map) {
        let [name, place] = ["name", "in"].map(|key| parameter.text(key).unwrap_or_default());
        let value = parameter.raw("value").unwrap_or(&Value::Null);
        if is_passable(value) {
            parameters.push(Map::new().with("name", name).with("in", place).with("value", value.clone()).into());
        } else {
            diagnostics.push(
                Diagnostic::warning("arazzo.value-unusable", format!("The step \"{id}\" of the workflow \"{workflow}\" passes an object as \"{name}\", which Arazzo has no place for, so the parameter was left out of the description."))
                    .help("Pass a string, a number, a boolean, a list or a runtime expression. A parameter sent as an object can be an input of the workflow, passed as `$inputs.<name>`."),
            );
        }
    }
    if !parameters.is_empty() {
        out.set("parameters", parameters);
    }
    if let Some(body) = step.raw("body").and_then(Value::as_map) {
        let payload = body.raw("payload").cloned().unwrap_or_default();
        out.set("requestBody", Map::new().with("contentType", body.text("contentType").unwrap_or_default()).with("payload", payload));
    }
    if let Some(success) = &operation.success {
        out.set("successCriteria", vec![Map::new().with("condition", format!("$statusCode == {success}")).into()]);
    }
    add_outputs(&mut out, step, workflow, diagnostics);
    Some(out)
}

fn add_outputs(out: &mut Map, node: &Map, workflow: &str, diagnostics: &mut Vec<Diagnostic>) {
    let mut outputs = Map::new();
    for (name, expression) in node.array("outputs").iter() {
        if is_name(name, ".") {
            outputs.set(name.as_str(), expression.clone());
        } else {
            diagnostics.push(unusable_name("output", name, workflow));
        }
    }
    if !outputs.is_empty() {
        out.set("outputs", Value::Object(outputs));
    }
}

/// An object may be passed only where it is a selector of Arazzo's own.
fn is_passable(value: &Value) -> bool {
    let Some(object) = value.json_object() else { return true };
    let text = |key: &str| object.text(key).is_some();
    text("context") && text("selector") && object.get("type").is_some() && object.len() == 3
}

/// Letters, digits, `_`, `-` and the others given. PHP's `$` lets one newline follow.
fn is_name(name: &str, others: &str) -> bool {
    let name = name.strip_suffix('\n').unwrap_or(name);
    !name.is_empty() && name.chars().all(|c| c.is_ascii_alphanumeric() || matches!(c, '_' | '-') || others.contains(c))
}

fn unusable_name(kind: &str, name: &str, workflow: &str) -> Diagnostic {
    Diagnostic::warning(
        "arazzo.name-unusable",
        format!(
            "The {kind} name \"{name}\" in the workflow \"{workflow}\" is not one Arazzo can carry, so it was left out of the description."
        ),
    )
    .help("Arazzo takes letters, digits, `_` and `-` in a workflowId and a stepId, and those plus `.` in an output name.")
}
