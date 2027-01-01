# Docuccino — Monorepo Guide

Docuccino is an open-source (MIT) API documentation generator for Laravel. It compiles application code
into a **UIR** (Universal Intermediate Representation: an OAS-3.2-shaped, deterministic, identity-carrying
JSON document) and emits OpenAPI 3.2, 3.1 and 3.0, with semantic diffing and a bundled Scalar viewer.

> Read before substantial work:
> - [`docs/principles.md`](./docs/principles.md) — **every rule below in full, with the reason behind it**
> - [`docs/design/uir-and-extensions.md`](./docs/design/uir-and-extensions.md) — UIR, extension API, precedence, placement
> - [`docs/design/multi-language.md`](./docs/design/multi-language.md) — the shared core and the facts bundle
> - [`docs/design/inference-embedding.md`](./docs/design/inference-embedding.md) — the PHPStan/Larastan engine and its traps
> - [`docs/design/defect-classes.md`](./docs/design/defect-classes.md) — defects met more than once, and the test that recognises each
> - [`docs/testing.md`](./docs/testing.md) — coverage standards, comparisons, the ratchet
> - [`website/STYLE.md`](./website/STYLE.md) — binding style bar for the docs site
> - [`RELEASING.md`](./RELEASING.md) — tagging, the subtree split, `SPLIT_TOKEN`

## What we optimise for

- **Best out of the box.** A correct document with no configuration is the product. Before adding an
  option, ask what would make the default right, and do that where it is sound.
- **Two audiences, both first-class**: the developer who runs the generator, and whoever reads the
  document or uses a client made from it. Where a change serves one at the other's expense, say so.
- **One application's report, every application's fix.** Write the fix in the product's vocabulary, never
  the reporter's. One instance means a class: sweep for the rest, and say what you checked.
- **Size a mechanism to what has been measured**, not to what could be true.

## ⚠️ Absolute rules

- **Green on all checks, always**: `composer check` (tests, PHPStan at level max with no baselines or
  blanket ignores, lint, type coverage 100%, `composer validate`). Use the composer scripts, never raw
  `vendor/bin/…` lines: they carry the flags the gates need. CI adds line coverage per package, a
  `--prefer-lowest` leg and an older PHPStan, so **local green is not CI green**. Name every key of an array
  shape, and declare a shared one once as a `@phpstan-type`.
- **Leave the type-coverage cache alone** unless it causes a `ParseError`; then re-run serially
  ([`docs/testing.md`](./docs/testing.md)).
- **Determinism is a product feature**: byte-identical output for identical code. No timestamps, absolute
  paths or randomness. Output is also **local** (changing one part of an application never changes the
  representation of an unrelated part), and **a warm build equals a cold one**, diagnostics included.
- **Golden files are byte-locked** (`php/*/tests/Fixtures/golden/`). Regenerate only on purpose, in an
  isolated commit that says why the bytes changed. A change to what is published that moves NO golden shows
  that the fixture is missing: write it.
- **A degraded answer must still be true**: a vague schema over a precise false one. Where recovery is
  partial, widen and report it with a diagnostic.
- **A closed set owes the document an enum**, equal to what the server accepts. Never publish a narrower one:
  if one entry can't be read, widen the whole parameter, with a diagnostic.
- **Conventional commits.** Merges are squash-only and the PR title and body are the message that lands, so
  the title is gated (`tools/pr-title-lint.php`): a conventional type, a scope from
  `tools/conventional-commit.php`, and `!` exactly when the body has a `BREAKING CHANGE:` footer.
  `Co-Authored-By` trailers are in use. Changelogs are generated: never edit one, fix the message
  ([`RELEASING.md`](./RELEASING.md)).

## Monorepo layout

```
php/core/               docuccino/core        — UIR model, canonicalizer, identities,
                                                     drafts+PatchGuard, emitters, diff+policies,
                                                     overlays, Lint, TypeGrammar (phpdoc/type
                                                     string readers), extension contracts.
                                                     Framework-agnostic (arch-test enforced: no
                                                     Illuminate/engine imports, and no PHPStan
                                                     but the standalone PhpDocParser).
php/attributes/         docuccino/attributes  — dep-free PHP attributes only. GENERATED from
                                                     attributes/catalogue.yaml by
                                                     `composer sync-attributes`; never edit src/.
go/docs/                the same attributes for Go, unpublished; attributes.go is generated too.
rust/core/              the canonical form and every output format in Rust, not called yet. It writes
                                                     what php/core writes, byte for byte
                                                     (`composer compare:rust`, rust/README.md).
php/inference-phpstan/  docuccino/inference-phpstan — PHPStan+Larastan engine behind
                                                     core's TypeEngine/TypeEngineBuilder contracts.
                                                     In-process, one container per build.
                                                     DEV-ONLY install.
php/laravel/            docuccino/laravel     — adapter: provider, late-bound registry,
                                                     pipeline, commands, viewer, Integrations/.
docs/design/multi-language/  the facts-bundle schema and example bundles.
spec/uir/<version>/          the published JSON Schemas (the long-term product), one directory
                             per major.minor, every version served forever. Current is 2.0, and
                             it is two files: schema.json (the whole document) and
                             extension.schema.json (`x-docuccino` alone, applicable on top of
                             any OpenAPI document).
spec/pack/<version>/         the pack format's schema, published and synced the same way.
tests/fixture-app/           the real-engine fixture app: tracked overlay sources in src/,
                             recreate recipe in setup.md, and the provisioned Laravel +
                             Larastan install in app/ (gitignored — recreate per
                             tests/fixture-app/setup.md).
```

## Key conventions

**Where code goes**

- **Placement**: input = UIR document → core; input = Laravel code → adapter. Neutral machinery in core,
  framework vocabulary and recovery in the adapter.
- **Extensions state facts** (`$operation->state($fact)`, `answer()`), and core writes the document from them.
  A built-in never writes a document member directly; `tests/tools/FactLedgerTest.php` holds the exceptions.
- **Package direction**: `attributes ← core ← {laravel, inference-phpstan}`. Adapter and engine are siblings:
  `docuccino/laravel` installs without an analyser, names the engine by string and degrades to
  `NullTypeEngine` with a warning. Boundary tests enforce both directions.
- **Integrations**: `php/laravel/src/Integrations/<Name>/`, self-contained, one `<Name>Integration` registrar,
  registered on `class_exists`, importing only the public surface (`IntegrationsArchTest`). Extend its
  allow-list only with a reason, and never copy a core utility to dodge it.
- **A vendor package's grammar follows the version the app installed** (`Composer\InstalledVersions`), not the
  one the integration was written against. For an older major, publish the vague shape with a diagnostic.
- **Public API**: `@internal` marks non-public core. No public member of the extension-author surface takes or
  returns an `@internal` type (`CoreBoundaryArchTest`). That surface freezes at v1.
- **Split repositories** with a language-generic name carry a prefix (`docuccino/php-core` ships
  `docuccino/core`); Composer names never do.

**What is published**

- **Precedence**: fallback(5) < inference(10) < integration(20) < docblock(30) < attribute(40) < overlay(45)
  < config(50), field by field through PatchGuard.
- **A minted name is a function of the thing, never of the order it was met.** No `Foo_2` counters.
  `ComponentNames` owns this; a component's dedupe key and its name must agree.
- **The document is read by API consumers.** Descriptions, summaries and examples never carry tooling advice
  or attribute names. Advice for the author is a diagnostic.
- **The document is compiled.** A fact stated in prose is also owed in machine-readable form, and anything that
  becomes an identifier in a client is identifier-safe or carries `x-enum-varnames`/`x-enumNames`. One
  enum-decoration policy covers component and parameter enums.
- **A diagnostic earns its place by where it fires.** Measure it on a real application first, and state how many
  hits the reader can act on and how many they can't.

**How code reads code**

- **A guard reads the same grammar as the thing it guards**: every expression form the folder folds.
- **Validate a report's premise before fixing it.** Reproduce the symptom in our own tests first. If it does not
  hold, say so and fix what is really broken.
- **Cache soundness**: anything an extension reads that affects output goes into `RouteContext::dependencies()`
  or the descriptor's cache inputs, naming the file where the fact was **written** (`DeclarationFiles`), parents,
  traits and enums included. Diagnostics travel on the fragment. When in doubt, key more.

**Tests** ([`docs/testing.md`](./docs/testing.md) §Standards, binding)

- Every mapping table has a dataset test over EVERY entry, plus an unknown one. Negative paths are coverage.
- A hand-kept list has a separate guard that reads the source of truth. A scan asserts a plausible minimum, so
  one that matches nothing fails. Guards that divide a domain assert their union.
- Where one fact is computed in several places, a test shows that they agree, stating the rule independently.
- An invariant in prose has a test that fails when it is broken. Run the code a guard should refuse and see it
  refused. A test that reverses a published answer says why the new one is right, from the contract.
- Stub-engine tests prove mechanics only; recovery needs the real engine (fixture group).
- **Fixture honesty**: real-engine fixtures use idiomatic target-package code. Never shape one to satisfy the
  analyser: pin the degraded output and its diagnostic instead.

**Settings and comments**

- **Two files**: what a BUILD reads is in `docuccino.yaml` (shipped at `php/laravel/config/docuccino.yaml`);
  `config/docuccino.php` keeps only `enabled`, each document's `viewer` and `cache.store`. Every option is
  present, optional ones commented out (a key present as `null` changes every `configHash`), and the website's
  configuration reference documents them all. The PHP file is pure data, with `env()` the only call. Guards:
  `ShippedSettingsTest`, `ShippedConfigTest`, `ConfigReferenceSyncTest`.
- **Comments** are small and informal: 1–3 sentences on a class, at most a line on a method, inline only where the
  code isn't obvious. State an invariant once, in the class that owns it. No project history in comments.

## Dev commands (from the repo root)

```bash
composer install
composer check                   # everything CI gates but coverage; `-- static` for the quick half
composer test                    # full suite, parallel (fixture group auto-skips w/o fixture app)
composer test:unit               # everything but the fixture group — what CI's quality job runs
composer test:inference-fixture  # real-engine integration tests
composer analyse                 # PHPStan level max (2G)
composer lint                    # Pint --test  (composer fix to apply)
composer test:coverage           # clover + per-package floors (needs pcov)
composer compare -- <base>       # published output and speed against another checkout
composer compare:generated -- <base> --seed=N   # the same over 1,000 generated actions
composer test:types              # type coverage, 100% (forks — carries the grpc fork guard)
DOCUCCINO_UPDATE_GOLDEN=1 vendor/bin/pest --parallel --filter=<golden test>   # sanctioned regens only
```

**ALWAYS pass `--parallel` to pest**, for one file or one filter too. Shared test helpers live in
`tests/Pest.php`, never at test-file level: they break under Paratest.

Adapter feature tests run on orchestra/testbench with the workbench app (`php/laravel/workbench/`); the engine's
real-analysis tests run out of process against `tests/fixture-app/app`. The workbench and `tests/Fixtures/**` are
test INPUT: edit them only to change what a test proves.

**One working tree, one branch, one writer.** Parallel work gets a `git worktree` each, and each run a private
`TMPDIR`. A result counts only for a tree nothing else wrote to. Never undo an experiment with
`git checkout <file>`: copy the file aside first. Never cut a branch from one that others are about to change.

A fresh worktree has no fixture app, so its fixture group skips: say so, "233 skipped" is not a full pass.

**zsh does not word-split an unquoted variable**: write lists literally, or read them line by line.

## Project status

Feature-complete and green: core, attributes, the inference engine, the Laravel adapter, the
content layer and the docs site. The subtree split publishes the packages and the spec on every
push to `main` ([`RELEASING.md`](./RELEASING.md)).

Release state — repository visibility, which versions are tagged, what Packagist is serving — is
whatever GitHub and Packagist currently say. Do not restate it here; check it, because a stale
claim in this file has already misled the work. Roadmap and decision history live outside this
repo — the binding conventions are the ones in this file and under `docs/`.
