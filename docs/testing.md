# Testing & coverage standards

This document is the authority on the project's test-coverage standards, plus how to run
coverage locally and the ratchet policy for the CI gate.

## Standards

- **Mapping / lookup tables** (rule maps, attribute maps, cast → format tables,
  `KnownThrowers`, enum naming strategies, the phpdoc type-grammar table) are tested
  **dataset-driven over EVERY entry, plus the unknown-entry degradation contract**. One
  tested entry in a table is not coverage. When an entry turns out to be unreachable
  (e.g. a `match` label that can never be selected), it is deleted, not tested.
- **A dataset only proves the rows it LISTS.** Which makes a hand-maintained "full set" — an
  attribute catalogue, a reference page, an allow-list — a second thing to prove, not a proof in
  itself: it needs a guard that reads the **source of truth** (the directory, the config file, the
  code that emits) and fails when the list is short. An attribute shipped with no catalogue entry
  and the whole suite stayed green, because nothing was asking what the package ships.
  `AttributesTest`'s catalogue guard, `ConfigReferenceSyncTest` and `DiagnosticsReferenceTest` are
  the shape: derive one side, compare, and name what appears on only one.
- **Stub / real splits.** `StubTypeEngine` tests prove *pipeline mechanics* only; every
  integration's recovery/parsing half also needs a **real-path** test (real reflection,
  or the real engine via the `fixture` group). Ask of every test: which half does this
  prove, and where is the other half proven?
- **An assertion that cannot fail proves nothing.** `expect($response['content']['schema'] ?? [])`
  passes whether or not the key is there, and a test that hand-builds a value the real recovery
  path cannot produce pins a shape the product cannot reach. Ask of every pin: if the feature
  were absent entirely, would this still be green? Assert that the key is present, not only what
  is inside it, and build fixtures through the real path rather than constructing them.
- **A scan that finds nothing must FAIL.** A source-scanning test — an arch rule, a reference
  guard, a catalogue check — that silently matches zero things passes forever and proves nothing,
  and it goes quiet at exactly the moment the scanner breaks. Assert a plausible minimum beside the
  real assertion: well under what the tree holds today, so ordinary work never trips it, and far
  enough above zero that a scanner which stopped recognising one of its shapes fails loudly. The
  diagnostics and config-reference guards, the boundary arch tests, and the attribute,
  extension-contract and lint catalogues all carry one.
- **A driver's contract includes what its pinned version renders.** A viewer or emitter driver ships
  a bundle, and what that bundle actually renders or accepts is half of what the driver promises — so
  a test that asserts the markup the driver wrote, or the bytes it handed over, is not a test of the
  contract. A driver shipped serving a document version its own pinned bundle only half-supported,
  and the markup-only test stayed green throughout. Pin what the pinned version does with the
  document it is given, not only what the driver wrapped around it.
- **An emitted artifact answers to an external authority, in EVERY serialisation it ships.** A golden
  pins bytes against a committed copy of themselves and a round trip compares a document to itself:
  neither knows what the format's own spec says, so both stay green on output no consumer can read.
  Every format therefore validates against its **vendored publisher meta-schema** — byte-exact as the
  publisher serves it, at a dated (immutable) URI, offline, with the file's own declared id pinned in
  a test so a rename cannot quietly swap it — and the guard covers each serialisation separately.
  `--yaml` shipped `paths: []` for a `paths` that is an empty MAP, through goldens, round trips and a
  `Validator` run, because the ONE assertion nobody had written was "does the YAML answer to the
  OpenAPI schema". `OpenApiMetaSchema` is the shape; `Formats` is the source of truth the vendored set
  is checked against, so a new emitted version cannot land without one. This is a standard about the
  **packages' emitted artifacts** — an OpenAPI document, a Postman collection — and not about every
  file the repo happens to write: the website's `sitemap.xml` and `robots.txt` fall under its letter
  with no oracle intended.
- **Know what a disabled validator option really disabled.** An option turned off to dodge one defect
  takes everything else it governed with it, and the docblock tends to record only the half that
  prompted it. `allowUnevaluated => false` reads as "stops asserting no unrecognised member"; it also
  disables every `patternProperties` **key gate** in 3.1 and 3.2, because those key sets are enforced
  only through `unevaluatedProperties: false` — 28 sites in each. So a `paths` key not starting with
  `/`, a response keyed `twohundred` and a misspelled `info.versionn` all validated clean, while 3.0
  (which has no such keyword) rejected every one. Measure the real scope, record it at the call site,
  and recover what can be recovered rather than accepting the whole loss: the three key gates are now
  walked back on directly from patterns READ OUT of the vendored file
  (`OpenApiMetaSchema::keyGateFindings()`), which needs no validator at all.
  `OpenApiUnevaluatedScopeTest` is that scope as a **measured matrix** — every row derived by mutating
  a document all three versions accept, including the rows that still pass, because pinned blindness
  stops being a surprise and a future weakening shows up as a row flipping.
- **The same rule covers a schema REWRITE, and its collateral goes in the same matrix.** Dodging a
  validator defect by deleting a keyword takes that keyword's neighbours with it, and the neighbours are
  the half nobody records. `opisWorkarounds()` drops `contains` with its bounds wherever `minContains: 0`
  sits beside it, because opis demands a match anyway; only `minContains` had to go, so 3.2's
  `maxContains: 1` — "at most one `querystring` parameter" — is unenforced collateral, and two of them
  validate clean. **Unreachable is not the same as absent**: nothing in the product can mint a
  `querystring` parameter today, and the row is still owed, because a loss recorded only in a comment at
  the call site is a loss nobody re-checks when that changes. Record the **edge** beside it too — the
  mutual exclusion of `query` and `querystring` rides a `not`/`allOf` opis reads correctly and survives,
  which is what proves the loss is the cap alone rather than the whole construct. A row measuring a loss
  with nothing bounding it has already shipped here reading like a measurement and measuring nothing.
- **A rule the schema cannot express still needs asserting.** JSON Schema cannot state uniqueness
  across positions, so a duplicate `operationId` — which the spec requires unique across the whole API
  — validates clean at every version while a generated client silently loses a method to the
  collision. Where the authority structurally cannot carry a rule, the suite carries it
  (`OpenApiMetaSchema::operationIdFindings()`), with a floor proving the documents it walks actually
  carry the thing being checked.
- **The authority can contradict the prose it publishes, and then a legal document cannot be a
  fixture.** The published 3.1 and 3.2 meta-schemas type a Link Object's `parameters` as
  `Map[string, string]`; both specs' prose says `Map[string, Any | {expression}]`, and 3.0's own
  meta-schema agrees with the prose. So a document carrying an object-valued Link parameter — legal,
  and exactly the shape a positional walk has to get right — cannot go in a fixture the oracle
  validates at every version: it would reject the 3.1 and 3.2 emissions of a 3.0 document that is
  valid. When that happens the coverage moves to a unit test whose only reader is the emitter
  (`DownlevelPositionsTest`), and the shared fixture carries the half every version spells the same
  way (a Link's `requestBody`, which is `Any` everywhere). Narrowing the fixture instead would pin
  the emitter against a document the product is not entitled to assume it gets.
- **Every golden is also made from its facts bundle.** `assertGolden()` writes the bundle of the build, hands the core
  its text, the settings and the content, and compares the document and the diagnostics. A golden built another way
  than with `generateDocument()` or `BundledBuild::generate()` fails, and the ones no bundle makes yet are listed with
  the reason in `BundledBuild::NOT_YET`.
- **A round trip through a lossy reader proves nothing about what it cannot see.** `Yaml::parse()`
  answers a PHP array for a mapping AND for a sequence, so every YAML assertion in the suite was blind
  to map-vs-sequence — the exact axis the bug was on. When a reader collapses a distinction the format
  carries, either read with kind preserved (`PARSE_OBJECT_FOR_MAP`) or compare against the
  serialisation that does; `EmittedDocument` does both. Be precise about what that comparison is worth:
  it catches **YAML/JSON divergence** at positions the meta-schemas leave unconstrained (a Schema
  Object's members, in 3.1 and 3.2) — and only divergence. A wrong scalar, a misspelled key, a missing
  required member and an unknown keyword are identical on both sides, so they pass it; the meta-schema
  is what judges those, and where it declines to (inside a Schema Object) nothing does.
- **Absence and a null value are not the same reading.** A comparison that reaches for a member with
  `?? null` cannot tell "this side dropped it" from "this side wrote null", and documents really do
  emit null — `postman-surface` does, at three `closedAt` positions. Deleting a member there read as
  agreement and the oracle reported no differences, at exactly the unconstrained positions it exists to
  cover. Ask presence with `property_exists()`/`array_key_exists()` and report the two cases apart.
- **A difference that exists only in the BYTES survives every oracle that parses first.** Both guards
  above — the meta-schema validation and the kind comparison — read a parsed graph, so anything the
  parse normalises away is invisible to them by construction. The parse boundary is where this class
  hides; anyone adding an oracle should assume a graph comparison cannot see it, and pin such a fix with
  an assertion over the raw bytes rather than letting a golden diff stand as the only record. **Two
  instances are known, and the second was found by asking what else the boundary swallows:**
  - **Mapping-key quoting.** Every `responses` map is keyed by status code, and `json_decode`,
    `Yaml::parse` and `get_object_vars` all answer `int(200)` for that key, quoted or not. So YAML
    emitted `200:` where JSON emitted `"200":` in every document the product had ever written, and the
    two oracles compared int to int and agreed.
  - **Member order.** The kind comparison walks maps member-by-NAME and then diffs key SETS, so two
    serialisations carrying identical members in a different order come back identical — and JSON Schema
    cannot constrain order either, so the meta-schema is silent too. Swapping `info`/`paths` and
    `title`/`version` in one serialisation yields zero findings from both oracles while the encoded bytes
    differ. Determinism being a product feature, a writer that ordered members differently from its
    sibling is a real defect, and the three byte-locked YAML goldens cover order for three documents at
    one version — not the other subjects, and not the other two versions.
    `EmittedDocument::orderDifferences()` is the detector, on the same order-sensitive encode the
    mutation-freedom guard already relied on; `orderedMaps()` is its floor, because a map with fewer than
    two members has no order to get wrong.
- **Negative paths, exit codes, and degradation branches are coverage**, not extras.
- **A test may READ the host; it may not assert what the host decides.** `sys_get_temp_dir()` is
  `/tmp` on a Linux runner and five segments deep on a mac, and depth is a thing this product's path
  scrubber decides on — so a row asserting that the temp directory is redacted states the deep answer
  on one machine and the shallow one on another, and agrees with whichever ran it. Using the temp
  directory as a PLACE to write is fine; asserting on its shape is not. Make the machine fact an
  INPUT and state every answer as a row, so the deep and shallow cases are both asserted everywhere.
  The same goes for `getenv()`, `php_uname()` and `get_include_path()`. Where a guard is deliberately
  environment-sensitive — the registered-stream-wrapper table is, and must be — it has to be
  ONE-directional (a machine wider than the table is a defect; a table wider than the machine is
  ordinary) and fail with an instruction naming the decision that is owed.
- **Coverage gates protect the goldens' blind spots** — code paths the golden-file suite
  never traverses (emit branches, patch/precedence, cache read/validate, error
  branches). A green golden diff does not imply those paths ran.
- **Fixture honesty (binding).** A **real-engine fixture** (anything the `fixture` group analyses,
  or a fixture whose recovery half is proven against the real engine) MUST use the **idiomatic
  target-package shape**: a magic-attribute Eloquent model documented with `@property` docblocks —
  never typed public column properties; a resource with closure/conditional (`when*`) fields; a
  FormRequest/action with `Rule::*` descriptors; a mapper/attribute used the way the package's own
  docs show. **A fixture shaped to satisfy the analyzer proves nothing** — it hides the gap it was
  meant to exercise: a model without `@property` docblocks, a resource with no conditional fields,
  a request with no `Rule::*` descriptor all quietly hide the analyzer paths that matter most.
  When a test needs a shape the analyzer cannot yet handle, keep the fixture
  idiomatic and **pin the degraded output + its diagnostic** (the honest current behaviour), rather
  than reshaping the fixture until the analyzer looks like it succeeds. Stub-engine fixtures are for
  mapper *mechanics* only and never substitute for a real-engine recovery proof.

- **Harness honesty (binding).** A harness boots the application, and which facts are on the live
  framework objects a reader consults is a function of HOW it booted. Testbench resolves the HTTP
  kernel before the first test; a documentation build is an artisan command and resolves the console
  kernel, which writes neither the middleware alias map, nor the middleware groups, nor the middleware
  priority to the router. A reader can therefore be correct in every test and blind in production
  without a single test disagreeing with it — that population is **unrepresented**, not
  under-covered, and no route added to the standard harness reaches it. So a suite describing what the
  product publishes for a route that inherits anything from the application's own wiring boots the way
  the product boots (`refreshWithoutHttpKernel()`), and the harness **asserts its own premise** against
  what a real console boot was measured to hold rather than assuming it. Reading one application twice —
  once each way — against ONE golden is what makes the two readings owe each other an answer.

## Checking a change

```bash
composer check                  # everything a pull request must pass, except coverage
composer check -- coverage      # coverage, about ten minutes
composer check -- core static   # some parts: laravel-unit, laravel-feature, core, other, static, types, fixture
```

The parts run side by side through the composer scripts CI uses, each with a `TMPDIR` of its own, and the
run ends with a line per part and a non-zero exit if any failed, or if a part you named could not run. Logs are in `build/checks/`. Every checkout
you have on the machine shares one queue (`/tmp/docuccino-checks-<uid>`), so start as many runs as you like.
A part weighs the processors it keeps busy and waits until that many are free: two for a suite, four for
`fixture`, and all of them for `static`, `types` and `coverage`, which nothing runs beside. What a killed run
held is free again once the processes it left behind have ended.

- `SKIP` on `fixture` means the fixture app is not provisioned and the real engine was **not** tested.
- Run `coverage` before pushing a change that adds or removes a few hundred statements of tested source. The
  gate fails when a package's coverage moves more than ten statements from its record in
  `tools/coverage-floors.php`, **up as well as down**, and nothing else shows it before CI. It needs pcov
  (below), and is a `SKIP` without it.
- A test part in which nothing passed is a failure, whatever its exit code.
- It refuses to run with `DOCUCCINO_UPDATE_GOLDEN` set, which would rewrite the goldens instead of checking them.
- `static` is PHPStan, Pint, the schema copies, the generated attributes and `composer validate` for every package.

## Comparing speed and output with another checkout

```bash
git worktree add ../docuccino-base origin/main && composer install --working-dir=../docuccino-base
composer compare -- ../docuccino-base
```

Builds the workbench application with the base and with this checkout by turns, cold and warm, for eight
rounds. It takes every processor in the queue `composer check` uses, so it waits for running checks and they
for it.

- `SAME`, exit 0: documents and diagnostics are byte-identical, between the checkouts and between a cold
  build, a warm one and a second cold one. The median elapsed and processor time of each follow. **"Too noisy
  to tell"** means the middle half of one side's rounds is spread wider than the two medians are apart:
  quieten the machine, or believe the processor time. Speed never fails it.
- `DIFFERENT`, exit 1: the files to diff are named, and nothing is said about speed.
- Anything else is a comparison that did not happen, and exits non-zero: a checkout compared with itself or
  running another one's code, a build that failed, a document with nothing in it.

## Comparing generated actions

```bash
composer compare:generated -- ../docuccino-base            # seed 1
composer compare:generated -- ../docuccino-base --seed=2   # other actions
```

Generates 1,000 controller actions from the seed: attributes for parameters, body properties, responses,
response headers and ignores, on the class and the method, meeting on the same few names, each action once
more with its attributes in another order. Both checkouts document them all, and the smallest action they disagree on is reduced until nothing
more can be taken away, then printed with what differs. It exits 0 with `SAME`, 1 with `DIFFERENT`, and
otherwise as `compare` does.

Not generated, so `SAME` says nothing about them: every other attribute (security, examples, schema and
operation names, groups, webhooks, versions, …), docblocks, validation rules, routes with more than one
parameter, middleware, configuration other than how filters are published, and overlays. The type engine is
the tests' stub, so inference is not covered either.

Run a few seeds after changing how declarations meet each other or what the build found. A pair of
attributes in one order, over a filter published as an object, once lost its properties with the whole
suite green; seed 1 finds that.

## Comparing the Rust core with PHP's

`composer compare:rust` writes some 1,500 documents in every format with `php/core` and with `rust/core`, and fails on
any byte or diagnostic that differs. It needs cargo. Run it after changing an emitter, the canonicalizer, the
checks of an output or a diagnostic of theirs, on either side: [rust/README.md](../rust/README.md).

## Running coverage locally

Line coverage needs a coverage driver. The project uses **pcov** (fast, statement-level):

```bash
# One-time: install pcov (macOS/Homebrew PHP needs the pcre2 headers on the include path)
CPPFLAGS="-I$(brew --prefix pcre2)/include" pecl install pcov
# …and point it at the packages, as CI does. Unset, it falls back to the whole checkout (this root
# has no src/, lib/ or app/ for it to guess), vendor/ included, and the run is far slower for it.
# In php.ini, not `-d`: the parallel workers are separate processes.
#   pcov.directory=php
#   pcov.exclude="~/tests/~"

# The ENFORCED gate: clover report + the per-package floors (this is what CI runs)
composer test:coverage

# …or its two steps by hand
vendor/bin/pest --coverage-clover=build/clover.xml --exclude-group=fixture
php tools/coverage-floors.php build/clover.xml

# Overall line coverage, for a quick single number (not the gate)
vendor/bin/pest --coverage --exclude-group=fixture

# Full text report (per-class line %), written for inspection
vendor/bin/pest --coverage-text=build/coverage.txt --exclude-group=fixture

# Type coverage (declared types over the src set)
composer test:types
```

`tools/coverage-floors.php` is the gate: it sums `coveredstatements`/`statements` per
`php/<pkg>/src/` out of the clover report and fails any package under its floor.

### The cold type-coverage hang, and why the script passes a grpc flag

A COLD type-coverage run — one with an empty `vendor/pestphp/pest-plugin-type-coverage/.temp` —
used to hang indefinitely on some machines with every process pinned at 0% CPU. It is not memory
and it is not pcov, so raising limits and clearing caches both do nothing. The mechanism:

- the plugin only forks on the cold path. Warm, every file is a cache hit, `analyseChunks()` is
  never reached, and nothing forks — which is why the hang looked like a cache problem.
- cold, it fans the files out over `pcntl_fork()` children (via `nunomaduro/pokio`).
- `fork()` copies one thread. An extension that runs background threads therefore wakes up in
  the child believing in threads that no longer exist. `grpc` is one: its module shutdown waits
  on a condition variable those threads would have signalled, so the child never finishes
  exiting, and the parent blocks forever in `pcntl_waitpid()`.

Reproducible with no Pest involved at all — a bare `fork()` plus `exit(0)` child never gets
reaped when the `grpc` extension is loaded with its default `grpc.enable_fork_support=0`:

```bash
php -r '$p=pcntl_fork(); if($p===0){exit(0);} pcntl_waitpid($p,$s); echo "reaped\n";'
```

So `composer test:types` runs pest under `-d grpc.enable_fork_support=1`, which is grpc's own
supported answer for processes that fork. It costs nothing where grpc is absent (PHP ignores an
unknown `-d` directive, and CI has no grpc), and it takes the cold run from "never finishes" to
about five seconds. Any other command that forks under an extension like this owes the same flag.

`config.process-timeout` is raised to 1800 in the root `composer.json` as headroom for slow first
runs after a clean checkout; it was never what rescued a hang, since the hang had no timeout.

### The cache `ParseError`, and why the retry is serial

The other cold-path failure is a `ParseError` inside `.temp/v3.php`, reported at the line where one
entry stops and another begins:

```
syntax error, unexpected token ",", expecting end of file
  ➜  12▕ );,
     13▕   '458eea…' =>
```

`Cache::put()` writes under `Cache::withinLock()`, which polls `flock(LOCK_EX | LOCK_NB)` a hundred
times at 1ms — and then, having failed, **runs the write anyway with no lock held**. Two
`file_put_contents` calls therefore interleave: both truncate, the shorter finishes first, and the
longer one's tail survives past its end. The file is valid PHP up to the short write's `);` and
garbage after it. Nothing about it is our code, and it can only ever cause a false FAILURE — a
corrupt cache is never read as coverage the source does not have.

It needs ~100ms of contention to happen at all, which is why it shows on a loaded CI runner and not
on a fast laptop, and why it is load-dependent rather than tied to any particular file set. Only the
COLD path forks (see above), so only cold can contend.

That is what makes the retry subtle: clearing the cache *forces* the cold path, so a plain re-run is
the same dice again — one CI job cleared and retried and hit the corruption both times, at different
truncation points. The retry is therefore serialised, by setting `FORK_MEM_PER_PROC` above total RAM
so pokio's `intdiv($totalMemory, $perProcessMemory)` is zero and its `max(1, …)` clamp leaves exactly
one process. One writer cannot race itself.

Measured on this repo: serial costs nothing warm (6.7s vs 7.3s — the parallelism only ever helped
cold) and about 32s cold (40s vs 7.3s), and that cost is only paid after the fast path has already
failed. A genuine coverage shortfall still fails both attempts.

### Why the coverage job excludes the `fixture` group

The inference engine's real analysis (`PhpStanTypeEngine`, `ThrowAnalyzer`, the
`Runtime/V2_2` adapter, the `Trace` tracer) runs **inside a separate PHP subprocess**
(`php/inference-phpstan/tests/Support/FixtureRunner` → `bin/engine-runner.php`),
against the provisioned Laravel + Larastan fixture app. pcov instruments only the parent
Pest process, so **that subprocess execution is invisible to line coverage regardless of
whether the fixture group runs**. Confirmed empirically: including vs excluding the
`fixture` group moves overall coverage by <0.1 pp (79.53% → 79.45%).

Consequences:

- The `fixture` group is the **behavioural proof** for the inference engine's real path
  (return types, throw analysis, QB trace, determinism). It is *not* a line-coverage
  contributor. Do not read `inference-phpstan`'s ~49% line figure as "untested" — read it
  as "mostly proven out-of-process".
- The CI **coverage** job therefore runs `--exclude-group=fixture` (fast, no app to
  provision) and the separate **fixture** job keeps proving the engine behaviourally.
- Improving `inference-phpstan`'s *measurable* line coverage means adding **in-process**
  unit tests for its pure classes (translators, registries, config objects) — not more
  subprocess fixture tests.
- A class whose answer is PHPStan's as much as its own can be tested in-process too:
  `php/inference-phpstan/tests/Support/RealScope` hands a test each expression a snippet returns, with
  its scope and reflection, from PHPStan's bare container — no Larastan, no application. What the engine
  makes of an application stays the fixture group's.

### Why the fixture script does not fail on an empty suite

Run alone, the fixture group can fail with `Tests: 1091 passed` and nothing else printed. PHPUnit fails an
empty test suite by default, and under `--parallel` Pest decides emptiness from each worker's result,
which counts the tests of the last file that worker ran, after the group filter. Pest also queues every
test file, not only those with a `fixture` test, and the queue ends in `tests/tools/`, which has none. So
the run is "empty" whenever every worker happens to finish on such a file: a race between the slowest
fixture file and the rest of the queue. In CI's PHP 8.3 image, five of eight runs of one tree lost it.

So the script passes `--do-not-fail-on-empty-test-suite`. That turns off only this verdict: a failure, an
error or a PHPUnit warning still fails the run, and so does a missing fixture app, through
`DOCUCCINO_REQUIRE_FIXTURE=1`. The unfiltered and `--exclude-group` runs keep the default, because their
queues end in files that run tests.

### Why the coverage gate shares test ids

A parallel coverage run merges every worker's coverage in the parent, all of it in memory at once, and
it died there against an 8G limit after the whole suite had passed. What it was holding was test ids.
Line coverage records, for every executed line, the tests that executed it; in a worker those lists
repeat the same few thousand strings, each one shared. The worker hands its coverage to the parent
through `serialize()`, which spells a string out in full at every occurrence, and `unserialize()` gives
each occurrence a string of its own.

Measured at CI's four processes: each worker recorded ~4.46M line hits by ~3,950 distinct ids of ~157
bytes, so 92% of its ~800MB file was the same ids repeated ~1,130 times, and each file cost ~2GB once
read back. The parent peaked at 7.9GB, and the figure grows with every test added.

`tools/phpunit/ShareCoverageTestIds` (bootstrapped in `phpunit.xml`) rewrites each worker's line
coverage just before it is written so every id is stored once and each repeat is a reference to it,
which `serialize()` writes as a back-reference and `unserialize()` restores as one shared string. Worker
files fell from 3.19GB to 0.24GB in total and the merge's peak from 7.9GB to 1.0GB (the whole run's
largest process from 5.8GB to 1.25GB resident), with the clover and HTML reports byte-identical over
the same worker files. No id and no count changes, so every report reads what it read before;
`tests/tools/ShareCoverageTestIdsTest.php` holds it to that.

Raising the limit would have bought time, not room: the payload is tests × lines each test executes,
and more processes only spread the same total over more files.

## Measured coverage (2026-12-29)

Line coverage (statements) over the suite excluding the `fixture` group. These are the numbers the
floors are set from — measure, then set the floor to the measured integer, unless the measured integer
would sit too close to the figure for an ordinary change to survive it (see `laravel` below).

| Package             | Measured   | Floor | Why                                              |
|---------------------|------------|-------|--------------------------------------------------|
| `core`              | **98.28%** | 97    | fully in-process-measurable; 1.28pp above it, ~323 statements |
| `laravel`           | **97.43%** | 97    | ratcheted 95 → 96 → 97, the last once the figure cleared 97.20%, see below; 0.43pp above it, ~76 statements |
| `inference-phpstan` | **62.06%** | 58    | real path is subprocess-only → `fixture`-proven; ratcheted 49 → 51 → 53 → 54 → 55 → 56 → 58; 4.06pp, ~263 statements |
| `attributes`        | —          | —     | dep-free attribute classes, not in `<source>`    |
| Overall             | 92.78%     | —     | informational only; no longer a gate (statement sum of the rows above) |

Every figure here is one `composer test:coverage` run of the whole set — CI's coverage job on PHP 8.4,
which is what the record describes — so the three read off the same clover report and the floors file
quotes the same numerators. A record that disagrees with itself is the
one artifact the ratchet policy has nothing else to check against, and it drifts a hundredth at a time:
update all three in the same change or none of them.

**The run checks this table is still true.** `tests/tools/CoverageRecordTest.php` holds the three
artifacts to each other, which is agreement rather than truth — and three artifacts can agree perfectly
about a tree nobody has measured since, which is what they did for the whole of v0.20.0. So each `FLOORS`
entry carries its `measured` figure as data, and the gate compares it against the run it is doing anyway,
reporting `STALE` when the two are more than **ten statements** apart. The band is sized from what this
record has been observed to do rather than from what it could do: the drift that prompted the check
accumulated over 33 source-touching commits and came to 11 statements in `core` and 17 in `laravel`, with
the engine unmoved, so a re-record comes due about once a release rather than once a pull request. The
band also has to clear the measurement's own noise, which is not zero: four consecutive runs of one tree
put `laravel` at 97.05% three times and 97.07% once — two statements in a single file, with every other
count in the report byte-identical — so an exact-equality check would report a stale record at random.
Where a figure flaps, record the LOWER of what was observed. A run in an environment unlike the coverage
job's — a different PHP, a missing extension, a skipped test — can land there too; the record is what
CI's coverage job measures.

What is deliberately NOT built is a test in the ordinary suite that measures coverage for itself: that
means a run under a coverage driver, minutes long and with a pcov dependency on `composer test`, to answer
a question the gate already holds both halves of. The cheap half is in the gate; the expensive half would
buy nothing the gate does not already report on every pull request.

Every ratchet UP follows one of two shapes, and both are worth aiming for deliberately rather than
waiting for. Either **the work landed in the measurable half** — a rule driven by native reflection,
docblock parsing or php-parser positions, which the in-process suites reach — or **the measurable part
was moved out** of a subprocess-only class into one of its own, which is the preferred answer whenever
the engine gains work (`DescentBudget`, `ContentTypeLabel`, `SourceOrder`, core's `ArrayKey` all came
out that way). The per-ratchet arithmetic lives in git history; what has to be recorded here is the
other direction.

A denominator change can also move the ratio UP, and one did: deleting a built-in error preset took
about 130 well-covered adapter statements out of both halves, and `laravel` came back at 96.29% — the
figure the previous note was waiting for, so the floor ratcheted 95 → 96 rather than sitting one short.

`laravel` then crossed 97 and the ratchet was **declined**, which is worth recording because the reason is
not the usual one. 97% of 14,125 statements is 13,701.25 against the 13,709 covered: 7.75 statements, an
order of magnitude under the 0.47pp `core` carries and the 0.98pp the engine floor carries, so it is the
hair-trigger the policy names. The specific failure it would buy is a denominator change rather than a
lost proof — deleting 259 fully covered adapter statements drops the ratio under 97 with no change in test
quality at all, and this repository has twice deleted more than that in one change. The cost of declining
is stated with it: a floor of 96 leaves 184 statements of room, and a regression smaller than that passes
the floor in silence. What answers that is the record check above, which fires at ten — the floor is no
longer the only thing watching the number, which is what makes keeping its margin affordable. Ratchet to
97 when the figure clears **97.20%**, about 28 statements, the order of margin the other two floors carry.
Re-recorded at 97.18% (15,100/15,538) it had not: a floor of 97 would have carried 28.14 statements.
It cleared it at 97.22% (15,850/16,303), when the floor ratcheted 96 → 97 with 36.09 statements of margin
(0.22pp); the figure since is the table's. It takes deleting about 1,200 fully covered statements to cross
the floor with no lost proof.

**A floor drop is only ever a documented denominator change**, and there have been two.

`inference-phpstan` dropped 41 → 37 in the change set that moved the phpdoc type grammar into core.
Those four classes are fully unit-tested in-process (141/161 statements, 87.6%) and sat well above the
engine's average, so taking them out of the numerator AND denominator lowered the ratio without losing
a single test: 41.64% over the pre-move file set is the old 41.83% figure. Core absorbed them at a
slightly lower rate than its own average (92.39% → 92.21%), which is why its floor held at 92 rather
than ratcheting.

`inference-phpstan` dropped 43 → 34 when the worker pool and the engine result cache were deleted. Both
were in the measurable half, unit-tested in process at near-full coverage, so removing them took ~300
well-covered statements out of the numerator and left a remainder proven out-of-process: 889/2033
(43.73%) became 538/1557 (34.55%) without losing a proof. Core rose in the same change, the result
model's serialization contract going from an incidental proof to a direct one.

A third precedent, for the same reason and with the answer taken BEFORE the gate went red: the
HttpException status read is reflection over a class hierarchy plus a parse of one constructor, and written
straight onto PHPStan's `ReflectionProvider` and `FileAnalyzer` it was 86 statements at 0%, which took the
package from 44.20% to 43.25%. Behind a `ClassBodies` seam — bodies and the constant fold, the only
two answers that need anything analysed — the same logic is native reflection over real probe exceptions and
measures in process, and the package rose to 46.25%. Reading the status out of the static factory a `throw`
names went through the same seam and stayed in the measurable half, taking the package to 47.07%, and so did
the one rule both construction readers share and the response-key range check beside it, taking it to 47.32%
and the floor to 47.

Three more moves are worth keeping as precedent because the denominator went the *other* way and the answer
was NOT to lower a floor. When the response refiner gained a 61-statement, Scope-driven construction-site
descent that pcov cannot observe, the package fell to 36.68% — and the fix was closing a real gap the
standards already required, giving `NativeTypeMapper` (a lookup table with zero in-process coverage) its
dataset test. When core's `ArrayKey` absorbed the list-vs-map key rule from the engine's two byte-identical
private copies, a well-covered 7/8 block left the engine and took it below its floor — and the answer was
`EngineConfig`/`RuntimeConfig`, pure parent-process value objects at 1/9 between them, going to 9/9.
And when the throw analyzer learned to read a closure the analysed body hands to a callee, ~35 statements
went into `ThrowAnalyzer` — a file at 0/208, because nothing constructs it outside the engine — taking the
package to 46.97% against a floor of 47. The answer again was a gap the standards already required:
`AnalyzedBodies`, the analyser's half of the `ClassBodies` seam, sat at 0/18 while its twin `ParsedBodies`
carried every status-read test, and its constant fold is drivable in process through
`ScriptedRuntimeAdapter`. That plus the memo invariant its own docblock states took the package to 47.73%.

The seam kept paying on the next arc, which is the point of recording it. Reading a class's constructions
up its HIERARCHY, and the file a folded status CONSTANT is declared in, both land in the measurable half —
the first is reflection plus the same `ClassBodies` source the probes already drive, and the second
(`ConstantSource`) is native reflection over a declaration with no analyser in it at all — so the package
went to 48.57% and the floor to 48 while `ThrowAnalyzer` took its usual pcov-invisible share.

And once more on the arc after it, by the second shape rather than the first: the trace's file
bookkeeping came OUT of the `Tracer`. `TraceFiles` answers the two questions `$visitedFiles` had been
answering at once — which files the traversal may still open, and which files the fragment depends on —
and being pure bookkeeping it is unit-drivable in the parent process (10/10) where the `Tracer` wiring
around it is Scope-driven and pcov-invisible either way (0/86). That took the package to 49.09%
(1209/2463) and the floor to 49. The floor is thin there and taken deliberately: 49% of that denominator
is 1206.87 statements, so 1209 covered leaves **2.13** — two lines, against the ~35 and ~39 the `laravel`
and `core` floors carry. It is taken because the two decisions before it declined at 0.4 of a statement
(`laravel` at 96.00%) and at 1.0 (this package at 49.05%), which are a next-line trigger and a one-line
one, and because a floor of 48 would let 26 statements regress here without a word. When it does fire,
the answer is the one it has been six times already: close a gap the standards were asking for anyway.

It very nearly fired, and the sixth answer was the second shape again. Folding the throw analyser's status
reads into one recording call deleted a small, fully covered class and grew `ThrowAnalyzer` — a file at 0
covered statements, because nothing constructs it outside the engine — by five: 49.30% (1241/2517) became
49.11% (1237/2519), which is **2** statements of headroom on a floor of 49. Nothing about the change was
wrong, and the corpus said nothing about it either, because it moved no golden and the axis it acted on was
the one the coverage job measures. So the published half came OUT: `UnreadStatuses` holds the records an
analysis made and turns them into notices — which firings address somebody who can act, and the order they
go out in — and no PHPStan scope drives any of it, so it is unit-drivable in the parent process where the
analyser around it is not. 49.70% (1253/2521), and 17 statements of headroom. The tests that came with it
are worth more than the ratio: the relativised throw site and the record-ordered notices were pinned only in
the `fixture` group, so reverting either passed every one of the 10502 tests the coverage job ran at the time.

The seventh was the same shape once more, and the largest drop yet. Reading a status past a callee's
`@throws` — descending one hop to the `throw` the callee writes, because a `@throws` says which CLASS a
call raises and nothing about which status — put 47 Scope-driven statements into `ThrowAnalyzer`, taking
49.70% to 48.87% against a floor of 49. What came out was the DECISION rather than the walk:
`ThrowSiteStatus` answers what a SET of throw readings states — every status, where all of them folded,
or one of three ways a set fails to speak, each naming whose code the fold gave up in — and it is
`ConstructionStatus::agreedIn()`'s question one level up, so it belonged in its own class on the design's
own terms rather than for the ratio. Nothing about it needs a scope, so a dataset drives every branch, including the
two that only a set can have: two `throw`s at two statuses, and one unreadable `throw` discarding the
others. 49.49% (1271/2568), about thirteen statements of headroom. The test that came with it also caught
a hole in a neighbour: the guard deriving `ThrowAnalyzer`'s missing-status producers from their declared
types could not see one whose return is a `@phpstan-type` ALIAS — the spelling this repo asks for — so it
read the new producer as not being one and would have let it ship with no row.

`inference-phpstan`'s figure is **not** comparable to the others and must not be read as
"untested": its real analysis runs out-of-process where pcov cannot see it (see above), and the
`fixture` group is its behavioural proof. Raising that number means adding **in-process** unit tests
for its pure/parent-process classes, never more subprocess fixture tests.

## The CI coverage gate & ratchet policy

- The gate lives in `.github/workflows/ci.yml` as a dedicated **coverage** job: a clover report
  under **pcov** (via `setup-php`) plus `php tools/coverage-floors.php`, which enforces a floor
  **per package**. `composer test:coverage` runs the same two steps locally.
- Each floor is an **honest floor** — the measured-now percentage rounded DOWN to an integer, never
  an aspiration. Current floors: `core` **97**, `laravel` **97**, `inference-phpstan` **58**.
- The same run **checks the record**: each entry carries the `measured` figure its floor was set from,
  and a run more than ten statements away from it reports `STALE` and fails, naming the three places to
  re-record. Honest floors are only honest against a measurement somebody took recently, and until this
  existed nothing compared the two — see §"Measured coverage" for the band and what it is sized from.
- **Why per-package rather than one global `--min`:** the engine package's real path is
  subprocess-only and invisible to pcov, so every engine feature it gained *diluted the global
  ratio even while genuine in-process coverage rose*. A single global gate therefore sat one engine
  refactor away from red for reasons unrelated to test quality — one engine arc added ~700 such
  lines and pushed measured 83.2% against a floor of 83. Per-package floors localise that: the
  engine carries its own low, honest floor with the fixture-group note, and the fully-measurable
  packages carry high ones that a real regression genuinely trips.
- **Type coverage** is enforced separately at 100%: `composer test:types` (the src set is
  PHPStan level-max, which already implies near-total declared types).
- **Ratchet policy:**
  - When a package's coverage rises, **raise that package's floor** in
    `tools/coverage-floors.php` to the new measured integer in the same PR. Each floor is a
    monotonic ratchet.
  - **Stop one short of a hair-trigger.** The measured integer is the target, not an obligation: where
    it would sit a fraction of a statement below the figure — `laravel` at 96.00%, where a floor of 96
    leaves four tenths of one statement — take the integer below and record the arithmetic in the
    floor's comment, then ratchet the run after the figure clears it with a margin. A floor a single
    uncovered line trips is a gate that fails for reasons unrelated to test quality, which is the same
    failure mode the per-package split exists to avoid. Judge the margin against the PACKAGE, not in
    bare statements: the engine's floor was taken at 2.13 statements and `laravel`'s declined at 7.75,
    because the second is 0.055pp of a 14,000-statement package and the first is 0.086pp of a 2,500-
    statement one. Ask what an ordinary change does to the ratio — for a fully measurable package the
    answer that bites is a deletion of well-covered code, which costs no proof and moves the figure
    anyway — and record both halves: the margin declined AND the room the lower floor leaves.
  - **Never lower a floor** without a written justification in the pull request that lowers it (e.g.
    a large subprocess-only subsystem landed in that package, or well-covered classes MOVED to another
    package and took the numerator with them). A drop is a reviewed decision, not a quiet CI edit —
    record the arithmetic, as the 41 → 37 entry above does.
  - Ratchet the floors upward in the same change set as the code and tests that raised them.
