//! Reads an output against OpenAPI's own rules, so that a document nobody's tools accept is reported by the build
//! that wrote it.

mod keys;
mod meta_schema;
mod operations;
mod references;
mod schema;
mod siblings;

pub use meta_schema::schema_members_30;

use crate::diagnostic::Diagnostic;
use crate::emit::Format;
use crate::value::Value;
use meta_schema::MetaSchema;

/// One thing wrong: where, by which rule, and in words.
#[derive(Clone, Debug, PartialEq, Eq, Hash)]
struct Finding {
    at: String,
    keyword: Option<&'static str>,
    message: String,
    /// Where in the published schema the rule stands.
    rule: Option<String>,
}

impl std::fmt::Display for Finding {
    fn fmt(&self, f: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
        f.write_str(&self.at)?;
        if let Some(keyword) = self.keyword {
            write!(f, " {keyword}")?;
        }
        write!(f, ": {}", self.message)?;
        if let Some(rule) = &self.rule {
            write!(f, " (schema {rule})")?;
        }
        Ok(())
    }
}

/// In words and in order, which is by the bytes of the whole line.
fn sorted(findings: Vec<Finding>) -> Vec<String> {
    let mut lines: Vec<String> = findings.iter().map(Finding::to_string).collect();
    lines.sort();
    lines
}

/// What is wrong with an output, given as the value a reader of it has.
///
/// The PHP core parses its own bytes to get that value. Here it is the one the bytes were written from.
pub fn check(format: Format, document: &Value) -> Vec<Diagnostic> {
    let Some(document) = document.json_object() else { return Vec::new() };
    let Some(schema) = MetaSchema::of(format) else { return Vec::new() };

    let mut findings = keys::findings(schema, document);
    findings.extend(references::findings(document));
    findings.extend(siblings::findings(schema, document));
    findings.extend(schema.schema.findings(document));

    let name = format.name();
    let invalid = findings.iter().map(|finding| invalid(name, &finding.to_string()));
    let duplicates = operations::duplicate_ids(document).into_iter().map(|finding| {
        Diagnostic::warning("document.duplicate-operation-id", format!("The {name} artifact publishes one operationId for more than one operation, so a generated client names one function for the pair: {finding}.")).help(
            "Give one of them its own id with #[OperationId], or name the routes distinctly.\nSeveral routes onto one controller action share an id under representation.operation_id: controller-method — route-name gives each its own.\nAn overlay that writes an operationId collides the same way, and is the one cause route.duplicate-operation-id cannot see.",
        )
    });
    invalid.chain(duplicates).collect()
}

/// An output that is not what its version allows.
pub fn invalid(name: &str, finding: &str) -> Diagnostic {
    Diagnostic::error("document.openapi-invalid", format!("The {name} artifact this build emitted does not answer to the published OpenAPI schema for that version: {finding}.")).help(
        "Docuccino writes this file, so an invalid one is a defect in Docuccino rather than in your application, and the artifact was still written.\nCheck the one cause you own first: an overlay, or a config value, that writes the position named above.\nOtherwise please report it at https://github.com/docuccino/docuccino/issues with the format, this message, and the smallest route or attribute that reproduces it.",
    )
}
