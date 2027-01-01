//! Answers one request after another, for `tools/compare-rust.php` to hold against what PHP writes.
//!
//! A request is a line of the command's arguments with tabs between them, a line with the document's length in bytes,
//! and the document. An answer is a line with how it went and two lengths, and then the output or the reason there is
//! none, and the diagnostics.

#![allow(clippy::panic)]

use docuccino_core::{Arguments, Error, diagnostics_to_json, write};
use std::io::{self, BufRead, Read, Write};

fn main() -> io::Result<()> {
    let (mut input, mut output) = (io::stdin().lock(), io::stdout().lock());
    loop {
        let (mut arguments, mut length) = (String::new(), String::new());
        if input.read_line(&mut arguments)? == 0 {
            return Ok(());
        }
        input.read_line(&mut length)?;
        let mut document = vec![0; length.trim_end().parse().map_err(io::Error::other)?];
        input.read_exact(&mut document)?;

        let (how, text, diagnostics) = answer(&arguments, &document);
        writeln!(output, "{how} {} {}", text.len(), diagnostics.len())?;
        output.write_all(text.as_bytes())?;
        output.write_all(diagnostics.as_bytes())?;
        output.flush()?;
    }
}

fn answer(arguments: &str, document: &[u8]) -> (&'static str, String, String) {
    let arguments = arguments.trim_end_matches('\n').split('\t').map(str::to_owned);
    let Arguments { format, options, .. } = Arguments::read(arguments).unwrap_or_else(|reason| panic!("{reason}"));
    match write(document, format, &options) {
        Ok(emitted) => ("written", emitted.output, diagnostics_to_json(emitted.diagnostics)),
        Err(Error::Refused(refusal)) => ("refused", refusal.to_string(), String::new()),
        Err(error) => ("unread", error.to_string(), String::new()),
    }
}
