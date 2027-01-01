//! The PHP core's own golden files, reproduced without PHP: each document written in full as it was, and each
//! output beside it from it. `composer compare:rust` compares far more, and needs PHP.

#![allow(clippy::expect_used)]

use docuccino_core::{Format, Options, Provenance, write};
use std::fs;
use std::path::{Path, PathBuf};

/// The outputs that can stand beside `<name>.uir.json`.
const BESIDE: [(&str, Format, bool); 4] = [
    ("openapi32.json", Format::OpenApi32, false),
    ("openapi32.yaml", Format::OpenApi32, true),
    ("openapi31.json", Format::OpenApi31, false),
    ("openapi30.json", Format::OpenApi30, false),
];

fn documents() -> Vec<PathBuf> {
    let folders = ["core", "laravel"].map(|package| format!("{}/../../php/{package}/tests/Fixtures/golden", env!("CARGO_MANIFEST_DIR")));
    let files = folders.iter().flat_map(|folder| fs::read_dir(folder).expect("the folder of goldens"));
    let mut files: Vec<PathBuf> = files.map(|file| file.expect("a file").path()).collect();
    files.retain(|file| file.to_string_lossy().ends_with(".uir.json"));
    files.sort();
    files
}

fn written(file: &Path, format: Format, options: &Options) -> String {
    write(&fs::read(file).expect("a golden"), format, options).expect("an output").output
}

#[test]
fn writes_each_document_as_it_was() {
    let documents = documents();
    assert!(documents.len() > 100, "found {} documents only", documents.len());
    for file in documents {
        let options = Options { provenance: Provenance::Full, ..Options::default() };
        assert!(written(&file, Format::Full, &options) == fs::read_to_string(&file).expect("a golden"), "{}", file.display());
    }
}

#[test]
fn writes_each_output_beside_a_document() {
    for (ending, format, yaml) in BESIDE {
        let mut compared = 0;
        for file in documents() {
            let beside = PathBuf::from(file.to_string_lossy().replace("uir.json", ending));
            let Ok(golden) = fs::read_to_string(&beside) else { continue };
            assert!(written(&file, format, &Options { yaml, ..Options::default() }) == golden, "{}", beside.display());
            compared += 1;
        }
        assert!(compared > 0, "there is no {ending}");
    }
}
