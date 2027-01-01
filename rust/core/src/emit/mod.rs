//! The outputs a document can be written as.

mod arazzo;
mod copies;
mod example;
mod openapi30;
mod openapi31;
mod openapi32;
mod postman;
mod reason_phrase;
mod server_variables;
mod uir;
mod upgrade30;

use crate::canonical::canonicalize;
use crate::check;
use crate::diagnostic::Diagnostic;
use crate::json::{self, Refusal};
use crate::map::Map;
use crate::value::Value;
use crate::yaml;
use std::collections::HashMap;

#[derive(Clone, Copy, Debug, PartialEq, Eq)]
pub enum Format {
    /// The document itself, `x-docuccino` and all.
    Full,
    OpenApi32,
    OpenApi31,
    OpenApi30,
    Postman,
    Arazzo,
}

impl Format {
    pub const ALL: [Format; 6] = [Format::Full, Format::OpenApi32, Format::OpenApi31, Format::OpenApi30, Format::Postman, Format::Arazzo];

    pub fn name(self) -> &'static str {
        match self {
            Format::Full => "full",
            Format::OpenApi32 => "openapi-3.2",
            Format::OpenApi31 => "openapi-3.1",
            Format::OpenApi30 => "openapi-3.0",
            Format::Postman => "postman",
            Format::Arazzo => "arazzo",
        }
    }

    pub fn named(name: &str) -> Option<Self> {
        Self::ALL.into_iter().find(|format| format.name() == name)
    }
}

/// How much of where each member came from is published in [`Format::Full`].
#[derive(Clone, Copy, Debug, Default, PartialEq, Eq)]
pub enum Provenance {
    /// Every record, with the values it overrode.
    Full,
    /// The records alone.
    Winners,
    #[default]
    None,
}

#[derive(Clone, Debug)]
pub struct Options {
    pub provenance: Provenance,
    /// Write YAML. The full document and a Postman collection are JSON whatever this says.
    pub yaml: bool,
    /// Keep each node's id, as `x-docuccino-id`.
    pub keep_ids: bool,
    /// The member to write a schema's faker hint under.
    pub mock_faker_key: Option<String>,
    /// The application's own sample for a `format`, where an output makes up a value.
    pub format_samples: HashMap<String, String>,
    /// Where an Arazzo description says its operations are described.
    pub source_url: String,
}

impl Default for Options {
    fn default() -> Self {
        Self {
            provenance: Provenance::default(),
            yaml: false,
            keep_ids: false,
            mock_faker_key: None,
            format_samples: HashMap::new(),
            source_url: "openapi.json".to_owned(),
        }
    }
}

#[derive(Clone, Debug)]
pub struct Emitted {
    pub output: String,
    pub diagnostics: Vec<Diagnostic>,
}

/// Writes a document. It is refused for a value with no JSON form, and where it would have no end.
pub fn emit(document: Map, format: Format, options: &Options) -> Result<Emitted, Refusal> {
    let mut diagnostics = Vec::new();
    let made = match format {
        Format::Full => {
            let output = json::write(&canonicalize(uir::make(document, options.provenance)).into())?;
            return Ok(Emitted { output, diagnostics });
        }
        Format::Postman => {
            let output = json::write(&postman::make(document, options, &mut diagnostics)?.into())?;
            return Ok(Emitted { output, diagnostics });
        }
        Format::Arazzo => {
            let output = match arazzo::make(&document, options, &mut diagnostics).map(Value::from) {
                None => String::new(),
                Some(made) if options.yaml => yaml::write(&made).text,
                Some(made) => json::write(&made)?,
            };
            return Ok(Emitted { output, diagnostics });
        }
        Format::OpenApi32 => server_variables::complete(openapi32::make(document, options, false, &mut diagnostics), &mut diagnostics),
        Format::OpenApi31 => openapi31::make(document, options, false, &mut diagnostics)?,
        Format::OpenApi30 => openapi30::make(document, options, &mut diagnostics)?,
    };
    let canonical = canonicalize(made).into();
    if !options.yaml {
        let output = json::write(&canonical)?;
        diagnostics.extend(check::check(format, &canonical));
        return Ok(Emitted { output, diagnostics });
    }
    let written = yaml::write(&canonical);
    match written.unreadable {
        Some(reason) => {
            diagnostics.push(check::invalid(format.name(), &format!("the YAML it wrote cannot be read back at all ({reason})")));
        }
        // What is checked is what a reader of the output will have.
        None => diagnostics.extend(check::check(format, &yaml::read_back(canonical))),
    }
    Ok(Emitted { output: written.text, diagnostics })
}
