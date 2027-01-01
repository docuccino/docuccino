//! Docuccino's core: a finished document in, its canonical bytes in each output format out.
//!
//! [`write`] runs it whole: `json::read` → `document::read` → one of `emit` → `canonical` → `json::write` or
//! `yaml::write` → `check`, which reads the result against OpenAPI's own published schema.

mod arguments;
mod canonical;
mod check;
mod diagnostic;
mod document;
mod emit;
mod json;
mod keywords;
mod map;
mod php;
mod pointer;
mod refs;
mod value;
mod yaml;

pub use arguments::Arguments;
pub use diagnostic::{Diagnostic, Severity, to_json as diagnostics_to_json};
pub use emit::{Emitted, Format, Options, Provenance};
pub use json::{ReadError, Refusal};

use std::fmt;
use std::thread;
use value::Value;

/// Enough for the deepest document that can be read, and for the deepest one that can be made of it, in a build
/// with no optimisation. It is address space, and only what is used of it becomes memory.
const STACK: usize = 64 << 20;

/// Why there is no output.
#[derive(Clone, Copy, Debug, PartialEq, Eq)]
pub enum Error {
    Read(ReadError),
    NotAnObject,
    Refused(Refusal),
}

impl fmt::Display for Error {
    fn fmt(&self, f: &mut fmt::Formatter<'_>) -> fmt::Result {
        match self {
            Error::Read(error) => error.fmt(f),
            Error::NotAnObject => f.write_str("The document is not a JSON object."),
            Error::Refused(refusal) => refusal.fmt(f),
        }
    }
}

impl std::error::Error for Error {}

/// Writes a document, given as JSON, in a format.
///
/// Whatever the document holds, the answer is an output or an error. A document nests as deep as its author likes
/// and is walked by functions that call themselves, so the work is done on a stack of a known size.
pub fn write(json: &[u8], format: Format, options: &Options) -> Result<Emitted, Error> {
    let work = || {
        let (Value::Map(document) | Value::Object(document)) = json::read(json).map_err(Error::Read)? else {
            return Err(Error::NotAnObject);
        };
        emit::emit(document::read(document), format, options).map_err(Error::Refused)
    };
    thread::scope(|scope| match thread::Builder::new().stack_size(STACK).spawn_scoped(scope, work) {
        Ok(thread) => thread.join().unwrap_or_else(|panic| std::panic::resume_unwind(panic)),
        // Where there are no threads, as in WebAssembly, the host decides how large the stack is.
        Err(_) => work(),
    })
}

#[cfg(test)]
mod tests {
    use super::{Error, Format, Options, ReadError, Refusal, write};

    fn refusal(json: &str, format: Format, yaml: bool) -> Option<Error> {
        write(json.as_bytes(), format, &Options { yaml, ..Options::default() }).err()
    }

    #[test]
    fn answers_a_document_it_cannot_read_with_the_reason() {
        for (json, error) in [
            (&b"{\"a\":"[..], Error::Read(ReadError::Syntax)),
            (b"{\"a\":\"\xff\"}", Error::Read(ReadError::Utf8)),
            (b"{\"a\":\"\\ud800\"}", Error::Read(ReadError::Utf16)),
            (b"{}\0", Error::Read(ReadError::ControlCharacter)),
            (b"{\"a\":\xff}", Error::Read(ReadError::Utf8)),
            (b"[]", Error::NotAnObject),
            ("[".repeat(1 << 20).as_bytes(), Error::Read(ReadError::Depth)),
        ] {
            assert_eq!(write(json, Format::OpenApi32, &Options::default()).err(), Some(error));
        }
    }

    #[test]
    fn walks_the_deepest_document_it_reads_in_every_format() {
        for (open, close) in [("[", "]"), ("{\"items\":", "}"), ("{\"properties\":{\"a\":", "}}"), ("{\"x-docuccino\":", "}")] {
            let most = 500 / open.matches(['{', '[']).count();
            let deep = format!("{}1{}", open.repeat(most), close.repeat(most));
            let json = format!(
                r#"{{"openapi":"3.0.3","info":{deep},"paths":{deep},"components":{{"schemas":{{"A":{deep}}}}},"x-docuccino":{deep}}}"#
            );
            for format in Format::ALL {
                for yaml in [false, true] {
                    assert!(matches!(refusal(&json, format, yaml), None | Some(Error::Refused(Refusal::TooDeep))), "{format:?}");
                }
            }
        }
    }

    /// A shared media type can hold itself, which 3.1 and 3.0 have no way to say: they write out what is shared.
    #[test]
    fn refuses_a_shared_part_that_is_written_out_for_ever() {
        let json = r##"{"paths":{"/a":{"get":{"responses":{"200":{"content":{"a/b":{"$ref":"#/components/mediaTypes/A"}}}}}}},
            "components":{"mediaTypes":{"A":{"encoding":{"x":{"headers":{"H":{"content":{"a/b":{"$ref":"#/components/mediaTypes/A"}}}}}}}}}}"##;
        for format in [Format::OpenApi31, Format::OpenApi30] {
            assert_eq!(refusal(json, format, true), Some(Error::Refused(Refusal::Endless)));
        }
    }

    /// Each answer of 1,000 is written out from one part, which comes to half of what may be copied and repeats itself
    /// nowhere.
    #[test]
    fn writes_out_a_part_that_very_many_share() {
        let paths: Vec<String> = (0..500)
            .map(|at| {
                let content = r##"{"content":{"a/b":{"$ref":"#/components/mediaTypes/A"}}}"##;
                format!(r#""/{at}":{{"get":{{"responses":{{"200":{content},"404":{content}}}}}}}"#)
            })
            .collect();
        let json = format!(
            r##"{{"paths":{{{}}},"components":{{"mediaTypes":{{"A":{{"example":"{}","encoding":{{"x":{{"headers":{{"H":{{"content":{{"a/b":{{"$ref":"#/components/mediaTypes/B"}}}}}}}}}}}}}},"B":{{"example":"end"}}}}}}}}"##,
            paths.join(","),
            "long ".repeat(10_000)
        );
        let written = write(json.as_bytes(), Format::OpenApi31, &Options::default()).expect("an output").output;
        assert_eq!(written.matches("\"end\"").count(), 1000);
    }

    #[test]
    fn does_not_mind_where_a_parameter_refers_to() {
        for reference in ["#", "", "#é", "é", "/", "#/", "other.json"] {
            let parameters = format!(r#""parameters":[{{"$ref":"{reference}","x-docuccino":{{"id":"a"}}}}]"#);
            let json =
                format!(r#"{{"paths":{{"/a":{{{parameters},"get":{{{parameters}}}}}}},"webhooks":{{"w":{{"get":{{{parameters}}}}}}}}}"#);
            for format in Format::ALL {
                assert_eq!(refusal(&json, format, false), None, "{reference} {format:?}");
            }
        }
    }

    #[test]
    fn refuses_shared_parts_that_double_at_every_step() {
        let twice = |next: usize| {
            let reference = format!(r##"{{"$ref":"#/components/pathItems/P{next}"}}"##);
            format!(r#""P{}":{{"get":{{"callbacks":{{"a":{{"x":{reference},"y":{reference}}}}}}}}}"#, next - 1)
        };
        let items: Vec<String> = (1..=40).map(twice).collect();
        let json = format!(
            r##"{{"paths":{{"/a":{{"$ref":"#/components/pathItems/P0"}}}},"components":{{"pathItems":{{{},"P40":{{"x-a":[0{}]}}}}}}}}"##,
            items.join(","),
            ",0".repeat(10_000)
        );
        assert_eq!(refusal(&json, Format::OpenApi30, true), Some(Error::Refused(Refusal::TooLarge)));
    }

    /// Each refers to all the others, so a made up value doubles many times over at every level.
    #[test]
    fn refuses_schemas_that_would_take_for_ever_to_show() {
        let properties: Vec<String> = (0..60).map(|at| format!(r##""p{at}":{{"$ref":"#/components/schemas/S{at}"}}"##)).collect();
        let schema = format!(r#"{{"type":"object","properties":{{{}}}}}"#, properties.join(","));
        let schemas: Vec<String> = (0..60).map(|at| format!(r#""S{at}":{schema}"#)).collect();
        let json = format!(
            r#"{{"paths":{{"/a":{{"post":{{"requestBody":{{"content":{{"application/json":{{"schema":{schema}}}}}}}}}}}}},"components":{{"schemas":{{{}}}}}}}"#,
            schemas.join(",")
        );
        assert_eq!(refusal(&json, Format::Postman, false), Some(Error::Refused(Refusal::TooLarge)));
    }
}
