//! `docuccino-core [file] [--format openapi-3.2] [--yaml] [--keep-ids] [--mock-faker-key x-faker] [--provenance none]`
//!
//! Reads a document from the file, or from standard input, and writes it in the format to standard output. What the
//! build has to say goes to standard error, a JSON list of diagnostics.

use docuccino_core::{Arguments, diagnostics_to_json, write};
use std::io::{Read, Write};
use std::process::ExitCode;

fn main() -> ExitCode {
    // Lossy, since an argument that is not UTF-8 names no option, and the reading of a file says it is not there.
    match run(std::env::args_os().skip(1).map(|argument| argument.to_string_lossy().into_owned())) {
        Ok(()) => ExitCode::SUCCESS,
        Err(message) => {
            eprintln!("{message}");
            ExitCode::FAILURE
        }
    }
}

fn run(arguments: impl Iterator<Item = String>) -> Result<(), String> {
    let Arguments { file, format, options } = Arguments::read(arguments)?;
    let input = match &file {
        Some(path) => std::fs::read(path).map_err(|error| format!("{path}: {error}"))?,
        None => {
            let mut input = Vec::new();
            std::io::stdin().read_to_end(&mut input).map_err(|error| error.to_string())?;
            input
        }
    };
    let emitted = write(&input, format, &options).map_err(|error| error.to_string())?;

    std::io::stdout().write_all(emitted.output.as_bytes()).map_err(|error| error.to_string())?;
    if !emitted.diagnostics.is_empty() {
        std::io::stderr().write_all(diagnostics_to_json(emitted.diagnostics).as_bytes()).map_err(|error| error.to_string())?;
    }
    Ok(())
}
