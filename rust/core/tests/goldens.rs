//! The PHP core's own golden files, reproduced without PHP. `composer compare:rust` compares far more, and needs PHP.

use docuccino_core::{Format, Options, Provenance, write};
use std::fs;
use std::path::{Path, PathBuf};

/// The golden files there are of a document, by what follows its name.
const GOLDENS: [(&str, Format, bool, Provenance); 7] = [
    (".uir.none.json", Format::Full, false, Provenance::None),
    (".uir.winners.json", Format::Full, false, Provenance::Winners),
    (".openapi32.json", Format::OpenApi32, false, Provenance::None),
    (".openapi32.yaml", Format::OpenApi32, true, Provenance::None),
    (".openapi31.json", Format::OpenApi31, false, Provenance::None),
    (".openapi30.json", Format::OpenApi30, false, Provenance::None),
    (".postman.json", Format::Postman, false, Provenance::None),
];

fn fixtures() -> [PathBuf; 2] {
    ["core", "laravel"].map(|package| Path::new(env!("CARGO_MANIFEST_DIR")).join(format!("../../php/{package}/tests/Fixtures")))
}

fn goldens(ending: &str) -> Vec<(PathBuf, String)> {
    let files = fixtures().into_iter().flat_map(|fixtures| fs::read_dir(fixtures.join("golden")).expect("the folder of goldens"));
    let files = files.map(|file| file.expect("a file").path());
    let mut named: Vec<(PathBuf, String)> = files
        .filter_map(|file| {
            let name = file.file_name()?.to_str()?.strip_suffix(ending)?.to_owned();
            Some((file, name))
        })
        .collect();
    named.sort();
    named
}

/// The document a golden file was made from: a fixture of its name, or the golden file of the document itself.
fn source(name: &str) -> PathBuf {
    let places = ["NAME.uir.json", "NAME.json", "golden/NAME.uir.json"].map(|place| place.replace("NAME", name));
    let mut files = fixtures().into_iter().flat_map(|fixtures| places.clone().map(|place| fixtures.join(place)));
    files.find(|file| file.exists()).unwrap_or_else(|| panic!("nothing to make {name} from"))
}

fn assert_writes(golden: &Path, from: &Path, format: Format, options: &Options) {
    let written = write(&fs::read(from).expect("a document"), format, options).expect("an output").output;
    assert!(written == fs::read_to_string(golden).expect("a golden"), "{}", golden.display());
}

#[test]
fn writes_each_document_as_it_was() {
    let documents = goldens(".uir.json");
    assert!(documents.len() > 100, "found {} documents only", documents.len());
    for (golden, _) in documents {
        assert_writes(&golden, &golden, Format::Full, &Options { provenance: Provenance::Full, ..Options::default() });
    }
}

#[test]
fn writes_each_output() {
    for (ending, format, yaml, provenance) in GOLDENS {
        let goldens = goldens(ending);
        assert!(!goldens.is_empty(), "there is no {ending}");
        for (golden, name) in goldens {
            assert_writes(&golden, &source(&name), format, &Options { yaml, provenance, ..Options::default() });
        }
    }
}
