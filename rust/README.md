# The shared core, in Rust

Docuccino is to have one core for every language it documents. It moves here from `php/core` a part at a time, and a
part moves only when it writes **the same bytes as PHP**, diagnostics included.

`rust/core` has the first part: the canonical form of a document and every output format. Nothing calls it yet, and it
is not published. PHP still writes what users get.

```bash
cd rust/core
cargo run -- ../../php/core/tests/Fixtures/worked-example.json --format openapi-3.1 --yaml
cargo fmt && cargo clippy --all-targets -- -D warnings && cargo test
```

The output goes to standard output and the diagnostics, as JSON, to standard error. You need the Rust version named in
`rust/core/Cargo.toml`.

## Comparing it with PHP

```bash
composer compare:rust                                 # what CI runs: 1,000 random documents, seed 1
composer compare:rust -- --random=20000 --seed=7      # more, and others
composer compare:rust -- build/compare-rust/some.json # only these files
```

Both cores write every document in every format, and any byte or diagnostic that differs is a failure. The documents are:

- **fixtures**: every document among the PHP packages' tests, the goldens with them;
- **bundles**: the documents of the example bundles in `docs/design/multi-language`;
- **odd** ones, made to be hard to write: `tools/compare-rust/odd-documents.php`;
- **random** ones: a document from above with some of its parts removed, moved or replaced. A seed always makes the
  same ones.

A document that came out different is saved in `build/compare-rust`, to run again alone. Found one among the random
documents? Add the smallest form of it to the odd ones.

It also fails when it compared too little, and prints what it left out. Two kinds of document cannot be compared, and
both are **listed**, so nothing is left out because one side says so:

- `PHP_STOPS` has the errors that stop the PHP core itself, each with the documents that show it. Any other error is a
  difference, and so is one of these in another document. Random documents may cause them too.
- `tools/compare-rust/refused-documents.php` has small documents that ask for an endless or an enormous output, which PHP
  has no limit for. Each has the outputs that must be refused and the reason, and their number has to be exact.

Any other refusal is held against what PHP does with the same document.

## Changing an output

Change `php/core` and `rust/core` in the same pull request, each with its own test, and run the comparison. A
golden changes only as [CONTRIBUTING.md](../CONTRIBUTING.md#determinism--the-golden-discipline) says.

## What is copied from PHP on purpose

Some of this looks like a mistake and is not. An output is a function of it, so putting it right here
would change documents people have already published.

| What PHP does | What depends on it | Where |
|---|---|---|
| Compares two texts that both read as numbers as numbers: `9` is before `10`, and `1e1` equals `10` | The order of parameters, and of more that is sorted | `php/compare.rs` |
| So `10` < `1a` < `9` < `10`: the order goes round in a circle, and the result depends on which two are compared first | The same, for such names | `php/sort.rs`, a copy of PHP's own sort |
| Turns an array key like `9` into a whole number, but not `09` or `-0` | The order of keys, and which member another one replaces | `php/mod.rs` |
| Writes a float in the fewest digits that read back the same, but casts it to text with 14 digits | Every float, and text made from one | `php/number.rs` |
| Tells `-0` from `-0.0`, and reads a whole number too large for 64 bits as a float | Numbers in examples and limits | `json/read.rs` |
| Takes the text `0` for no text at all in some places | A tag or a description that is `0`, in the Postman collection | `emit/postman/` |
| Lets one newline follow where a pattern ends in `$` | Which names and statuses pass as well formed | where each is read |
| Reads at most 512 levels of JSON, and Symfony at most 128 of YAML | Which documents are refused, and the words used | `json/read.rs`, `yaml.rs` |
| Writes YAML with the spacing and quotes of Symfony's dumper | Every YAML output | `yaml.rs` |
| Reports the errors `opis/json-schema` finds first | The diagnostic for an output that is not valid | `check/schema.rs` |

One thing is **not** copied. OpenAPI 3.1 and 3.0 have no place to share a media type, nor 3.0 a path item, so each is
written out where it is used. A few that name each other can ask for more than any machine holds, and PHP goes on until
its memory runs out. Here what a copy comes to is counted before anything is copied:

- a media type that holds itself is refused, since it has no end;
- more than 100 MB of copies is refused, where the same part in every answer of 500 operations comes to half of that
  (`emit/copies.rs`);
- made up values in a Postman collection stop at a million schemas read, where 500 operations need some six thousand
  (`emit/example/mod.rs`).

## Rules for the code

- **Nothing in a document may stop the program.** What cannot be written is an `Error`. Clippy refuses `unwrap`,
  `expect`, `panic!` and an index or a slice outside tests, and `unsafe` does not compile. The few exceptions are marked
  `#[expect]` with the reason no document can reach them.
- As few dependencies as possible, each with a reason beside it in `Cargo.toml` and a licence that goes with MIT. All
  that they bring with them can be had under MIT. The tables of characters in `regex-syntax` are under the Unicode licence
  as well, so a program we publish has to come with that notice.
- The schema checker (`check/schema.rs`) is ours and not a crate because its findings are part of the output. A diagnostic
  has the wording of PHP's validator, names the findings in its order and stops where it stops, and no crate does that.
