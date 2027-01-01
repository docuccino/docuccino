//! The command line's arguments.

use crate::emit::{Format, Options, Provenance};
use crate::json;
use std::collections::HashMap;

/// What to write, and the document to write it from: a file, or standard input where there is none.
pub struct Arguments {
    pub file: Option<String>,
    pub format: Format,
    pub options: Options,
}

impl Arguments {
    pub fn read(mut arguments: impl Iterator<Item = String>) -> Result<Self, String> {
        let mut read = Self { file: None, format: Format::OpenApi32, options: Options::default() };
        while let Some(argument) = arguments.next() {
            let mut value = || arguments.next().ok_or_else(|| format!("{argument} needs a value"));
            match argument.as_str() {
                "--format" => {
                    let name = value()?;
                    read.format = Format::named(&name).ok_or_else(|| format!("no format is called {name}"))?;
                }
                "--provenance" => {
                    read.options.provenance = match value()?.as_str() {
                        "full" => Provenance::Full,
                        "winners" => Provenance::Winners,
                        "none" => Provenance::None,
                        other => return Err(format!("no provenance level is called {other}")),
                    }
                }
                "--mock-faker-key" => read.options.mock_faker_key = Some(value()?),
                "--format-samples" => read.options.format_samples = texts(&value()?)?,
                "--source-url" => read.options.source_url = value()?,
                "--yaml" => read.options.yaml = true,
                "--keep-ids" => read.options.keep_ids = true,
                unknown if unknown.starts_with('-') => return Err(format!("no option is called {unknown}")),
                _ => read.file = Some(argument),
            }
        }
        Ok(read)
    }
}

/// A JSON object of texts, as `{"date": "2030-12-31"}`.
fn texts(json: &str) -> Result<HashMap<String, String>, String> {
    let read = json::read(json.as_bytes()).map_err(|error| format!("{json}: {error}"))?;
    let members = read.json_object().ok_or_else(|| format!("{json} is not a JSON object"))?;
    Ok(members.iter().filter_map(|(key, value)| Some((key.clone(), value.as_str()?.to_owned()))).collect())
}

#[cfg(test)]
mod tests {
    use super::Arguments;
    use crate::emit::{Format, Provenance};

    fn read(line: &str) -> Result<Arguments, String> {
        Arguments::read(line.split_whitespace().map(str::to_owned))
    }

    #[test]
    fn reads_every_option() {
        let read = read("a.json --format openapi-3.0 --yaml --keep-ids --provenance winners --mock-faker-key x-faker").expect("arguments");
        assert_eq!((read.file.as_deref(), read.format), (Some("a.json"), Format::OpenApi30));
        assert!(read.options.yaml && read.options.keep_ids);
        assert_eq!((read.options.provenance, read.options.mock_faker_key.as_deref()), (Provenance::Winners, Some("x-faker")));
    }

    #[test]
    fn reads_the_source_url() {
        assert_eq!(read("").expect("arguments").options.source_url, "openapi.json");
        assert_eq!(read("--source-url api.yaml").expect("arguments").options.source_url, "api.yaml");
    }

    #[test]
    fn reads_samples() {
        let read = read(r#"--format-samples {"date":"2030-12-31","time":1}"#).expect("arguments");
        assert_eq!(read.options.format_samples.into_iter().collect::<Vec<_>>(), [("date".to_owned(), "2030-12-31".to_owned())]);
    }

    #[test]
    fn knows_every_format_by_its_name() {
        for format in Format::ALL {
            assert_eq!(read(&format!("--format {}", format.name())).expect("arguments").format, format);
        }
    }

    #[test]
    fn says_what_it_does_not_know() {
        for (line, reason) in [
            ("--format raml", "no format is called raml"),
            ("--provenance some", "no provenance level is called some"),
            ("--format", "--format needs a value"),
            ("--format-samples []", "[] is not a JSON object"),
            ("--format-samples {", "{: Syntax error"),
            ("--colour", "no option is called --colour"),
        ] {
            assert_eq!(read(line).err().as_deref(), Some(reason));
        }
    }
}
