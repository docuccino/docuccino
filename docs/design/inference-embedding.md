# Design: PHPStan/Larastan Embedding (docuccino/inference-phpstan)

Status: approved (2026-08-01); load-bearing assumptions PROVEN in the Phase 0 spike —
the PHPStan phar + Larastan were embedded programmatically against a provisioned
Laravel 12 / Larastan fixture app (phpstan 2.2.7, larastan 3.10.0, php-parser 5.8.0,
PHP 8.5.9) and answered "for a given controller method, the type of every return path"
on every pass criterion. The one adapter method needing per-minor attention is the
parser wiring, not any analysed signature (the internal-API signatures matched this
design unchanged at 2.2.7). Where the spike found deviations, the spike wins; its
findings are inlined below.

## 1. Verified ground truth

- The phpstan/phpstan phar exposes **unprefixed `PHPStan\*` classes** via its
  `PharAutoloader` (`vendor/phpstan/phpstan/bootstrap.php`) — programmatic use of
  `ContainerFactory`, `NodeScopeResolver`, `ScopeFactory`, `PHPStan\Type\*` is the same
  mechanism Rector and every extension test harness use. Only PHPStan's third-party deps
  are PHP-Scoper-prefixed. `PhpParser\*` and `PHPStan\PhpDocParser\*` resolve from the
  HOST's composer packages → we require `nikic/php-parser ^5`; `phpstan/phpdoc-parser ^2` arrives
  through `docuccino/core`, which owns the phpdoc grammar, and the engine raises its floor (below).
- …until PHPStan loads its first scoped (`_PHPStan_…`) class. That requires the phar's own composer
  autoloader, which registers AHEAD of the host's and also maps `PHPStan\PhpDocParser\` — to the copy
  bundled in the phar. A build reads route docblocks with core's parser before the engine boots, so
  without intervention the classes loaded by then are the host's and every later one the phar's; where
  the two versions differ (phpdoc-parser 2.3.8 beside phpstan 2.2.16, which bundles 2.3.5), a newer
  `TypeParser` meets an older `TokenIterator` and every action fails. `PhpDocParserCopy::complete()`
  runs just before the container boots: once any host class is loaded it loads the rest of the host's
  copy, and while none is it leaves every class to the phar's. The reverse, a host copy OLDER than the
  phar's, has no such cure: PHPStan 2.4 reads a node property phpdoc-parser 2.6 added, and every action fails
  on 2.5. So the engine requires at least the minor the newest PHPStan it admits bundles
  (`PhpDocParserFloorTest`).
- A scoped private PHPStan copy is IMPOSSIBLE while reusing Larastan (identical FQCNs
  can't coexist; Larastan binds unprefixed `PHPStan\*`). → **Share the host's PHPStan.**
  Larastan 3.x requires `phpstan/phpstan ^2.2`, so one version satisfies everyone.
  Composer constraint = tested-minor allowlist (`~2.2.0 || ~2.3.0 || ~2.4.0`), widened per CI matrix,
  never open-ended.
- Larastan's bootstrap boots the Laravel app (from `getcwd()/bootstrap/app.php`) — doc
  generation runs in app context (same constraint Scramble has). Package is a normal
  `require-dev` of the end-user app: since 2026-08-09 `docuccino/inference-phpstan` hard-requires
  `larastan/larastan` (it cannot analyse a Laravel app without it) and `docuccino/laravel` only
  SUGGESTS the engine, so a production install carries neither.

## 2. Embedding mechanics (+ Spike A traps — MUST honor)

```php
$factory = new ContainerFactory($projectRoot);           // cwd MUST be the Laravel app root
$container = $factory->create($cacheDir, [$generatedNeon], $entryFiles);
```

Generated neon includes: host's `larastan/extension.neon` (absolute path), our bundled
extensions, optional user `docuccino.neon`; sets `phpVersion`, `resultCachePath`, empty paths.

Per file: parse with `defaultAnalysisParser`, then
`NodeScopeResolver::processNodes($nodes, ScopeFactory::create(ScopeContext::create($file)), $callback)`.
Harvest the virtual node `MethodReturnStatementsNode`: `getReturnStatements()` (each return
paired with flow-refined scope — `$scope->getType($expr)` per return path) and
`getStatementResult()->getThrowPoints()` (escaping exceptions, caught subtracted, `@throws`
consulted).

**One pass per file, replayed (`Runtime\FileWalks`).** Resolving scope over a file is the expensive half of
an analysis, and several consumers want the SAME walk of it: the method/closure/assignment harvest
(`FileAnalyzer`), then the Query-Builder trace, the inline-rules trace and a pagination trace of every route
the file holds. `FileWalks` runs `processFile` once per file, records the `(node, scope)` sequence in
`NodeScopeResolver`'s own callback order, and replays it verbatim to every later ask. Measured on the fixture
app: 313 passes over 30 files → 30, and ~28% off the analysis wall (pass count falls further than time
because PHPStan's parser/reflection caches already made a repeat pass cheaper than a cold one). A trace asks
about one method, so `walkMethod()` groups a recording by method at the first such ask and replays that method's
nodes alone, in the walk's order.

The invariant it rests on: **a replay and the walk that recorded it are indistinguishable.** Every consumer,
the recording one included, is handed the STABILISED scope (`stableScope()` → `toMutatingScope()`), deduped by
scope object identity — many nodes share one scope instance, which is what keeps stabilising every node's
scope near-free (+4.6% on a pass, against +14% undeduped). Stabilisation is UNIFORM across all three paths:
recording, replay, and the plain live pass a declined recording falls back to. Which of the three answered a
question therefore cannot move a byte, and a build stays deterministic whatever the recorder decides to keep.

Uniform is not identical to the RAW callback scope, and the gap was measured rather than assumed (on a
fiber-era 2.2.x): 1 divergence in 2945 fixture-app queries —
`AllowedFilter::callback('tag', $this->tagFilter(...))` in
`modules/Billing/ChargeListQuery.php`, where the raw scope types the first-class callable `Closure(...)` and
the stabilised one `mixed`. Benign (no golden moved: a callback filter's column is recovered from the callee's
AST, not from that argument's type) and narrow — the class is "a first-class-callable argument widens". The
fixture group asserts that filter's recovery explicitly (`QueryBuilderTraceTest`, `trace-qb-enrich`) so the
class cannot grow silently.

Under-recording is the sanctioned degradation, and the invariant above is what licenses every form of it: a
missing recording is pure COST — one more live pass — never a different answer.

- A pass that threw records nothing; a truncated recording would answer a later consumer with less than a
  live pass does.
- No recording is built from inside another walk. The nesting itself is the caller's problem ("collect then
  recurse, never nest `processNodes`", §4) — the fallback IS a nested pass; what the guard buys is that an
  outer recording can never be interleaved with an inner walk's nodes.
- Recording is abandoned MID-PASS the moment it crosses its budget, dropping what it accumulated, and the
  file is remembered so later asks go straight to a live pass with no accumulation at all — otherwise one
  huge file materialises hundreds of MB before being discarded, and re-pays that on every later ask. Two
  bounds, because nodes are only a proxy for the real risk: a node budget sized to the process's memory
  ceiling — the nodes that fit in 30% of it at ~1.7 KB each, the most one was measured to retain, never
  fewer than 100k, and a process with no ceiling sized as one given 2G (265k) — and `memory_get_usage()`
  reaching 70% of the process's own `memory_limit`. When the total retained would exceed the node budget
  the WHOLE store is cleared rather than evicted file by file: a cleared file is walked live and
  re-recorded, so the cheap reset is a correct one and the replay path keeps no ordering to maintain.

  The budget used to be a fixed 100k, from the fixture app's ~7.5k nodes extrapolated to ~60k for a
  500-file application. A real application's cold build walked 544 files and recorded 128,905 nodes, so it
  cleared the store once and walked 57 files a second time. Retaining all of them cost +33 MB of peak
  memory (665 → 698 MB), about 320 bytes a node, since a recording mostly shares the scopes a harvest already
  holds. The re-walks cost more than that memory saved.
- The cycle collector is paused while operations build (`DocumentGenerator`), as PHPStan's own command
  pauses it for a whole analysis. Each collection walks the graph the analyser keeps, so on that same cold
  build 34 collections cost 1.9s and freed 5,026 cycles. Paused, peak memory rose 11 MB.
- A recording is stamped with the SIZE of the adapter's analysed-file set and discarded when that set has
  grown since. This is the one way a recording could answer with less than a live pass: PHPStan gates trait
  inlining on the analysed set, so a file primed after the recording was made would make a fresh pass over
  the same file richer. Growth after boot is rare — boot primes every project and prime root, so only a walk
  of a file outside all of them grows the set — but without the stamp one route's richness would depend on
  which unrelated route ran first. So warm equals cold not "by construction" but by this stamp plus the
  uniform stabilisation above, and it costs nothing measurable: the fixture app still walks 1.0 passes/file.

Closure harvesting is the one walk that may not come through here. The reason is NOT that a closure cannot be
replayed — a stabilised arrow-function scope answers after its pass like any other — but that those visitors
are handed the raw scope; §4b.

**Spike A traps (regression-test each):**
1. `bootstrapFiles` are NOT auto-run by a raw ContainerFactory embed — read
   `getParameter('bootstrapFiles')` and `require_once` each, or Larastan fails with
   `Undefined constant LARAVEL_VERSION`.
2. **Body-stripping parser**: `PathRoutingParser` rich-parses only files in its analysed
   set; others go through `CleaningParser` which DELETES method bodies →
   `MethodReturnStatementsNode` silently reports zero returns. Call `setAnalysedFiles()`
   on BOTH the `NodeScopeResolver` and the `pathRoutingParser` service — for EVERY file
   analysed, including descent targets.
3. Normalise all paths through the container's `FileHelper`.
4. Dynamic-return-type extensions must target contracts (e.g.
   `Illuminate\Contracts\Routing\ResponseFactory`), not concrete classes, or they never fire.
5. **Root-namespace aliases are invisible** unless declared before analysis. PHPStan finds a class it has
   not loaded by running the autoloaders inside a stream-wrapper trap that serves every include empty, so
   the `class_alias()` Laravel's `AliasLoader` makes on first use never succeeds there, and `\Response`,
   `\DB` or an application's own alias is cached as no class. `FacadeAliases` declares every alias the
   booted app's loader holds right after the bootstrap files run: ~2ms for the 50 aliases of a default
   app, with no facade root resolved. The alias map is in `BuildFingerprint`, since adding one changes
   what a root-namespace call reads as without touching an analysed file.
6. **A real-time facade fails the file that names it** unless it is declared first. Laravel's
   `AliasLoader` writes `Facades\X` into `storage/framework/cache` and requires it, and inside the trap
   the write does nothing and the require fails, which fails the analysis of every action in the file and
   leaves an empty temp file in the app's storage. `RealTimeFacades` takes the facade namespace off the
   loader at boot and declares each such class in memory as the loader's stub would, so PHPStan finds it
   as evaluated code and `FacadeCall` resolves its root as it does any facade's.

All internal-API touches live in ONE adapter class per supported PHPStan minor
(`Runtime/V2_2/RuntimeAdapter`, ~6 methods + parser-priming helper). Extension APIs
(`Scope`, `Type`, dynamic return types) ARE covered by PHPStan's BC promise.
Spike A perf reference: ~0.4s wall / ~92 MB for container + one controller; deterministic.

## 3. Scoped analysis / containment

- Entry set = route-referenced action files only; everything else lazy via
  `ReflectionProvider` (autoloader-backed). On-demand descent into callee bodies,
  memoized per file, bounded (depth default 4, per-action file budget 40).
- Analysis runs in the calling process and in the workers it forks (below), one container per build. Order never affects bytes:
  every result is canonically serialized, the build assembles routes in canonical order, and an answer never
  depends on what the same process was asked before it — which workers need, since each asks in the order it
  claims its units. The fixture group holds the real engine to that across forks of one boot
  (`ForkedWorkerOrderTest`: every action of fourteen controllers, analysed and traced in order, backwards,
  and one controller per fork).
- Per-action try/catch → `UnknownT(reason)` + warning diagnostic. Engine boot failure → fatal
  diagnostic + `NullTypeEngine` fallback (docblock/attribute-only docs still build). The failure rides
  on the returned engine (`Core\Inference\ReportsBootFailure`), because a host may defer the build to
  the first question a route asks and nothing else survives that far. It arrives after the fragment
  cache has keyed the build on the engine that was going to answer, so a boot-failed build STOPS
  persisting fragments rather than filing degraded ones under the real analyser's key
  (`DocumentGenerator::degraded()` owns the rule).
- **Two scopes, not one.** The bounds above (depth 4, file budget 40) are shared by every
  descending analysis, but the *scope* is not. Throw classification and the Query-Builder trace
  descend only into the DESCEND scope; the response-shape refiner and its enum folder run on
  the wider PRIME scope — every primed app PSR-4 root, a modular `Modules\…` root included (§4a
  step 4). Vendor code is in neither, so it is never followed. Both are derived from the
  application's `composer.json` by one reader (`AnalysisScopes` over `Psr4Namespaces`): prime is
  every PSR-4 root it maps, descend the `autoload` half of the same map, which
  `engine.project_paths` narrows where an application writes it (§6c).

**Forked workers, at the fragment level.** A console build with enough uncached operations boots the
engine, then forks workers that share them out (`Core\Pipeline\BuildWorkers`; the adapter's
`ConsoleBuildWorkers` supplies the limit and the process hooks). A console build is a process started to
run a Docuccino command (`ConsoleBuild`): `Artisan::call()` from a job, a request or another command starts
one inside a process that serves other work, whose open transaction a fork's closed connections would
silently end, so it neither forks nor moves that process's memory ceiling. A worker claims a UNIT at a time, first
come — a controller's routes together, since they share the walk of its file and most of what it calls —
and builds each operation exactly as the build would, into the fragment cache it inherited. Where the
configured store keeps nothing, that is a directory of the build's own. The build then runs its usual loop
and restores every fragment through the warm path. So the document is the serial one by the invariant the
fragment cache already rests on (warm equals cold), with no protocol of its own to get wrong. Whatever a
worker did not store, because it died or because the operation may not be stored, the build makes itself.

Why this pays where the removed engine-level pool did not (git history has it: NDJSON of translated
answers between a parent and K workers, each of which cold-compiled its own container):

- a fork inherits the booted container, the primed analysed set and the booted application, so a worker
  starts with no compile and no boot at all;
- a worker exchanges nothing but finished fragments, so there are no answers to serialise mid-analysis;
- the size of the work is no longer the fixture app's (814 ms of analysis in total). A real application's
  222-operation cold build, with PHPStan's container compiled, measured 18.3s in one process, then 13.9s,
  9.5s and 7.7s with 2, 4 and 8 workers in a prototype of this design, byte-identical at every count. The
  design as built, at 8 workers, measured 6.8s (median of three), and 12 workers were no faster.

What it costs: a callee reached from two workers is analysed in both, and each worker loads the analyser's view
of the framework for itself. So a worker has to be worth 8 uncached operations (`BuildWorkers::MIN_OPERATIONS`),
there are never more than 8 (`WorkerCount::MAX`), and operations are shared between 5 (`WorkerCount::ENOUGH`)
unless memory asks for more. The figures above have 8 workers done well before 4. Measured again on later code, the
public Laravel test application (219 operations), built cold on 6 fast and 2 slow cores with no coverage driver
loaded, medians of three:

| workers | waiting | processor time |
|---|---|---|
| 2 | 8.7s | 15.3s |
| 3 | 7.6s | 18.5s |
| 4 | 7.2s | 21.5s |
| 6 | 7.6s | 27.8s |
| 8 | 7.9s | 32.5s |

Other work was running on that machine, and rounds of one count lay up to 0.9s apart. With nothing else running, a
larger application was done latest with 4 workers, about a tenth after 8, and with 5 about 3% after 8, for a sixth
less processor time. So 5 is where the waiting stops falling for what it costs. That is one machine and two
applications: the processor time is the sure part.

What a worker holds grows with what it builds, so fewer workers each hold more, and one near its `memory_limit`
walks files again that it has no room to keep, and then dies. The same builds' largest worker, at a limit of 1G:

| workers | operations each | peak |
|---|---|---|
| 2 | 110 | 475 MB |
| 4 | 55 | 407 MB |
| 6 | 37 | 383 MB |
| 8 | 27 | 359 MB |

That is about 320 MB and then 1.4 MB an operation; operations that call more take more, and a larger application's
took nearly three times that. `WorkerCount::enough()` allows 350 MB (`WORKER_BYTES`) and 8 MB for each operation
(`OPERATION_BYTES`), about twice the larger growth, and starts as many workers as keep each within it: 5 up to 420
operations at 1G, and all 8 at 512M from 141. Tasks under `later()` are not held to this: they are few and short.

Doing shared work once before the fork was tried and is left out. Building a few operations first, for the
workers to inherit what they load, saves processor time, but at 4 or 5 workers the build waits longer for it than
it gets back, since nothing else runs meanwhile.

Each worker runs under the build's own `memory_limit`, so in a container with a cgroup memory limit the
automatic count starts no more workers than fit beside the build at that ceiling each — measured on that
222-operation build, the build peaked at 240 MB RSS and its largest worker at 269 MB, and nothing stops a
worker growing to the whole ceiling, past which the kernel kills a process, the build's own included. A
count that was written but cannot be used (`0`, `false`, `'4'`) builds in one process: an off switch has to
fail closed.

The hazards of forking are settled around the fork rather than hoped away, and every one of them leans on
the same invariant: what a worker leaves unbuilt, the build makes itself, so a worker may always just stop.

- A worker ends with `SIGKILL`, so it never runs the build's shutdown work, and some extensions hang a
  forked child in module shutdown (grpc without `grpc.enable_fork_support`, reproduced here: a forked child
  that exits normally, or dies of a fatal error, never ends).
- A worker that dies of a FATAL error, or calls `exit()`, runs shutdown functions, and PHP stops at the first
  one that fails — so one registered after the fork can be pre-empted by any the worker inherited (Laravel's
  error handler running out of memory again as it reports the fatal), and the worker falls through to module
  shutdown and hangs there, with the build waiting on it. Core's autoload file (`src/shutdown.php`) registers
  the first shutdown function every process has, before any framework boots, and in a worker it ends the
  process there, with PHP's own display and logging of the error switched off. Nothing inherited runs, so
  the worker cannot hang, and the build needs no deadline on its wait: a deadline would have to sit above
  the slowest operation, and a job that never returns hangs the build the same way without workers. The
  adapter still wraps the worker's exception handler in one that reports and renders nothing, for what a job
  hands it — wraps rather than replaces, because a build reads the handler's render callbacks and a reader
  walks a decorator to the handler it holds — and the out-of-memory notice speaks only in the process that
  armed it.
- The adapter closes its database and Redis connections before forking, since two processes on one socket
  corrupt both. A host that cannot settle the process that way, and a machine that refuses a fork
  (`EAGAIN` warns, and Laravel makes a warning an exception), leave the build to work alone.
- PHP keeps a phar open while any file inside it is, and a fork shares the open archive's read position, so
  two processes loading a class from it at once get each other's bytes. PHPStan runs from a phar, and up to
  2.3.2 it never closes the grammar it reads regular expressions by, so the engine has it loaded and closed
  as it boots (`Runtime\RegexGrammar`). Core forks nothing while any file in a phar is open.
- A worker whose build has gone — killed by a timeout, `docuccino:watch`'s among them — stops at its next
  operation rather than finishing the cold build, and takes the claims and the scratch store with it.

**Workers beside the document.** What reads the document and writes nothing runs in a worker of its
own (`BuildWorkers::later()`), at most one fewer than the limit at once since the build keeps working
too: a run of lints (`Lint\DocumentLint`) at its turn in the transformer chain, and an export's schema
check and each target's emit once the document is finished. An answer is data, sent behind its length so
that one cut short by a dying worker is told from a whole one, and whatever a worker did not answer the
build makes itself when it asks for it — so a task may read nothing that changes before then, and its
answer is the same wherever and whenever it is made. That is why a run of lints reads a copy of the draft
taken at its turn rather than the draft itself, which every transformer after it goes on writing. Neither
end of the channel has a deadline, for the reason the wait under `run()` has none, and an answer let go
unasked (a build that threw first) has its worker ended and reaped. What the lints said is read with the
rest of the assembly's diagnostics, last (`AssemblyResult::diagnostics()`), and every file is still
written, and every report printed, by the build itself in target order, one artifact held at a time. On
the 222-operation application above, a warm build exporting four targets measured 1.62s before the schema check and emits
moved, 1.25s after, and 0.98s with the lints beside it too, byte-identical throughout.

## 4. Boundary (contract in docuccino/core; zero PHPStan imports)

```php
interface TypeEngine {
    public function analyzeAction(ActionRef $a): ActionAnalysis;
    public function classMetadata(ClassRef $c): ClassMetadata;
    public function trace(ActionRef $a, TraceVisitor $v): TraceReport;
}
final readonly class ActionRef { public string $file; public ?string $class; public string $method; public int $line; }
final readonly class ActionAnalysis {
    /** @var list<ReturnSite> */    public array $returns;
    /** @var list<ThrownException> */ public array $throws;
    /** @var list<Diagnostic> */    public array $diagnostics;
    /** @var list<string> */        public array $dependencyFiles;   // depfile → fragment cache key
}
interface TraceVisitor { public function enterNode(PhpParser\Node $n, TypeScope $s): bool; } // true = descend
interface TypeScope {
    public function typeOf(Node\Expr $e): DType;
    public function constantValueOf(Node\Expr $e): ?ConstValue;  // literals + call descriptors (AllowedFilter::exact('status'))
    public function location(Node $n): SourceLocation;
}
```

`PhpParser\Node` crosses the boundary (stable shared lib); `PHPStan\Type\*`/`Scope` never do.

`location()` reports the file a node was WRITTEN in, which is not always the file being analysed: a trait
body is analysed once per using class, so its nodes carry the TRAIT's line numbers while the analysed file
is the class's. Reporting the class there hands a visitor a file+line pair naming a line nobody wrote —
and a visitor correlating that line against a declaration's span (`RequestPageSizeReader`) then reads a
trait's code as some unrelated method of the using class. The trait's own file goes with its lines.

**Public surface (`@internal` convention).** The only classes in
`php/inference-phpstan/src` that are part of this package's supported API are the ones a
consumer legitimately imports to configure and build the engine: `Analysis\PhpStanTypeEngineBuilder`
(the entry point an adapter probes for by string — core's `Inference\TypeEngineBuilder` seam),
`Analysis\EngineConfig`, `Analysis\PhpStanEngineFactory` and `Runtime\RuntimeConfig`. The phpdoc
grammar readers that used to sit here (`DocBlockReader`, `TypeStringParser`, `ImportContext` and the
shared parser stack) now live in `Docuccino\Core\TypeGrammar` — see the type-grammar entry in
`uir-and-extensions.md`. Everything else — the Analysis engine implementations behind the factory,
`Runtime` (bar `RuntimeConfig`), and the
`Trace`/`Throwing`/`Translation`/`Support`/`Metadata`-factory/PHPStan-extension internals
— carries an `@internal` marker: it is an engine implementation detail, free to change between
releases, and no adapter extension imports it (the Laravel adapter reaches only the four public
classes above; the engine's own test harness may of course use the internals). A type reachable only
as a construction detail of a public class is `@internal` too — reachability is not the public
contract.

**Trace contract refinements (verified in the Phase 0 spike, all-PASS — the
2-deep-helper-chain constant recovery + custom-terminal pagination case):**
- Responsibility split: the visitor is pure semantics + harvesting (zero PHPStan imports);
  the ENGINE owns bounded depth, per-`class::method` memoization, cycle guard, callee
  resolution, per-file parser priming, deterministic ordering. `enterNode` returning `true`
  is a *request the engine may decline* (vendor/magic/over-budget).
- The engine gates CALLEES, never the ROOT: an action root may legitimately sit outside `project_paths`
  or under `vendor/` (`routes.include_vendor`), and `trace()` cannot tell an action root from one an
  extension seeded through `RouteContext::traceFrom()`. Choosing a sound arbitrary root is the CALLER's
  job — the adapter, which knows what it picked the root from.
- `ConstValue` is a closed set that MUST include a **call-descriptor variant**
  `{factory, args: ConstValue[]}` — factory statics (`AllowedFilter::exact('status')`)
  must be folded at the AST level BEFORE PHPStan collapses them to a plain object type.
- An enum case folds to a `case` variant carrying its enum and its name, read off PHPStan's type (so a
  constant aliasing a case is that case). Never to the name or the backing value: which value a case
  stands for is the reader's framework's to say — Laravel's `enum_value()` makes a backed case its
  backing value and a pure one its name — so that casting lives in the adapter.
- Terminal detection has two separable outputs: "reaches a paginating terminal" =
  name-match on a builder-typed receiver (works at any depth); the per-page value folds
  from the OUTERMOST terminal call's argument (lives at the call site).
- Two OPTIONAL capabilities widen a trace, both opt-in per visitor and both still bounded by depth/file
  budget and by "never into vendor" (`Core\Inference\`):
  - `FollowsReturnType` on the VISITOR — descend into a non-vendor callee OUTSIDE the configured
    project paths when the visitor recognizes its resolved return type (the modular
    `$query->query(): InvoiceQueryBuilder` hop).
  - `FoldsCallReturns` on the `TypeScope` handed to `enterNode` —
    `deferReturnFold(Node\Expr $call, callable $onFolded): bool`, the value a call RETURNS as opposed
    to the arguments it is WRITTEN with. `constantValueOf` answers the written half
    (`AllowedFilter::exact('q')` folds because the name is a literal AT the call site); when the public
    name lives in the callee BODY (`$this->termFilter()`, `ListFilters::status()`,
    `...$this->allowedFilters()`) nothing at the call site can be folded and only this can answer. The
    written-argument fold still wins wherever it succeeds — deferral runs only after it fails.
  - Only a SINGLE UNCONDITIONAL `return <expr>;` folds (`Trace\ReturnValueFolder`: one return statement
    AND `getStatementResult()->isAlwaysTerminating()`). A branching body would need an arm CHOSEN and
    there is no honest choice, so the fold declines and the visitor degrades to its own diagnostic
    (`query-builder.unresolved-entry`) — honest-permissive, as in §4a. Call-site arguments are bound to
    parameter names (a parameter's own constant default included) and both paths share one
    `Trace\ConstantFolder`, so a value folded inside a body reads identically to one folded at a call
    site. One body only: a call inside it is never chased, which is also why termination needs no cycle
    guard (`fn () => $this->itself()` simply fails to fold). The fold itself is stateless — the expensive
    half is the per-file analysis `FileAnalyzer` already memoizes.
  - Why DEFERRED, not answered in place: the fold has to analyse ANOTHER file, and doing that inside the
    live `processFile` callback would nest `processNodes` (the trap below — "collect then recurse; never
    nest `processNodes`", `Trace\Tracer`). The callback scope is the walk's own, and in PHPStan 2.2.0–2.2.9
    it resolves by suspending a fiber, so it answers only while that fiber is alive — `stableScope()` →
    `toMutatingScope()` in the V2_2 `RuntimeAdapter`, or a retained scope throws "Cannot suspend outside
    of a fiber". 2.2.10 dropped fibers for a callback scope that answers a retained ask itself, where the
    same call is the identity; the adapter's docblock owns which era needs what, and `AnalyserDriftTest`
    fails when the analyser is neither. So `Tracer::queueFold()` folds the call-site arguments THERE, on
    the live scope, retains nothing of PHPStan's, and `foldPending()` answers every request after the
    walk returns — inside a `finally`, because a visitor that reserved a slot for the answer is owed one.
    Contract: `false` = nothing queued (vendor / unresolvable / over budget), degrade now; `true` =
    EXACTLY ONE `$onFolded` call before the trace returns, possibly with nulls. The returned EXPRESSION
    handed back belongs to the callee's file: AST-readable only (a closure's `where()` column), never
    typed against the requesting scope.
  - Why OPT-IN per visitor: `constantValueOf` is shared. A visitor documenting rule names or rate limits
    wants `['name' => $this->nameRules()]` to stay honestly unrecovered rather than become a fabricated
    descriptor, so only a visitor that asks gets an answer.
- Traps: the parser service is `PHPStan\Parser\Parser` (CachedParser), not
  `PhpParser\Parser`; re-prime `setAnalysedFiles` on both parser+resolver before EVERY
  descended file; collect descent targets and recurse AFTER the walk returns (never nest
  `processNodes`); sort descent by `Node::getStartFilePos()` (callback order ≠ source
  order); `ReflectionMethod` throwing on forwarded/magic terminals (`__call`) is itself
  the correct "vendor terminal, don't descend" signal; Larastan resolves `static<T>`
  factories (`ListQueryBuilder::for()`) with no custom stub.

## 4a. Response-shape refinement: the folding arc (the inferred-error-examples chain)

The engine recovers a response shape that the DECLARED return type erased. A renderer builds its
response through a helper — `__invoke` → `renderNotFound()` → `ProblemResponse::make(…): JsonResponse` —
and the bare `JsonResponse` hint erases the payload/status generic at every call site, so PHPStan hands
the harvest a shapeless class. `ResponseShapeRefiner` follows the indirection and substitutes a richer
`JsonResponse<payload, status, contentType, members>`. Five composed mechanisms, in the order they run:

1. **Helper-indirection descent.** At each harvested return site whose translated type is a bare
   response class: fold `new JsonResponse($body, $status, [headers])` arguments directly; read an
   already-resolved generic (`response()->json([...], 422)`) straight off the type; or resolve the
   callee — a method or an application function — and analyse ITS return sites, first documentable
   return winning. A `return null`/void arm is
   FRAMEWORK DELEGATION — neither a response nor a fold failure.

   A return site may also NAME the response first (`$r = Problem::make(…); $r->headers->add(…); return $r;`
   — what a renderer writes as soon as the protocol headers an exception carries have to survive), and the
   variable's own type is the same erased class, so the shape lives only in what was assigned to it. The
   assignment is refined instead, IN THE SCOPE IT WAS WRITTEN IN — read at the return, an expression binds
   whatever its arguments hold by then, which is how a shape stops being true. Only for a local the method
   assigns EXACTLY ONCE: two branches writing one variable are described by neither, and picking one would
   publish a body the other branch never sends. Naming a value is not a call hop, so it costs no depth.
   And only for a read written AFTER the assignment: the `$response` in `$response = $response->header(…)`
   holds what the local held before (a helper's parameter), not the assignment it sits in. That rule is also
   what bounds the walk without a depth: each local followed lies wholly before the read that followed it,
   so no chain of locals, however they name each other, comes back round.

   "Once" has to mean once in the language, not once in one node type. `Docuccino\Core\Inference\LocalWrites`
   is the single grammar both this harvest and the adapter's page-size reader ask — the plain `=` is the only
   form with an expression to serve, and compound/reference assignment, `++`/`--`, `list()`/`[…]`
   destructuring however nested or keyed, a `foreach` value AND key binding, `static`/`global`, `unset()`
   and a `catch` binding all retire the local. `FileAnalyzer` adds the one write no expression shows — an
   argument bound to a by-REFERENCE parameter, which it resolves through PHPStan's own reflection (an
   unresolvable callee cannot write one either: `__call` is handed a copy) — and a write naming no single
   local (`$$name = …`, `extract()`) retires every local of that scope.

   Both harvests are keyed per file by `Class::method`, and so is the method-body harvest itself: one file
   can declare a name twice (a renderer beside the inline one it falls back to), and a bare method name
   there answers one class's return with the other's body. Where a caller has no class to name, the by-name
   lookup answers only while the file declares that name once.
   A return site may also STAMP the response after building it — `response()->json($body)->setStatusCode(202)`
   — and that tail is peeled before anything else runs (`FluentResponseChain`). It has to be, twice over: the
   setter is vendor code, so the descent in the paragraph above declines it and the whole shape with it; and
   `setStatusCode()` returns `static`, so the `JsonResponse<…, 200>` our own extension resolved for
   `response()->json()` survives the call unchanged and would publish a 200 the endpoint never sends. So the
   erased-generic gate is not "does the type carry arguments" but "does the refiner read this expression
   better than its type does" (`ResponseShapeRefiner::outranksResolvedType()`) — true for a `new` and for a
   peelable chain, since the stub's `@template` bounds parameterise a plain `new JsonResponse(…)` with
   nothing at all.

   The grammar is one rule, and the guard is the same function as the fold: a call whose RECEIVER is a
   response the refiner reads where it is built — one of the four, a file, stream or redirect, or an
   application's subclass of any of them (`ResponseShapeRefiner::responseRoot()`) — is a LINK when the
   installed framework declares it returning the object it was called on (native `static`, or the
   `@return $this` the header setters carry), read off the resolved vendor code so a release that moves
   that fact degrades rather than publishing this major's dialect. A call whose receiver is not a response
   is a producer — that is the base, and mechanism 1 takes it from there. Each link is read for the three
   facts the document carries, through a table (`FluentResponseChain::LINKS`): `setStatusCode` the status,
   `header`/`withHeaders` the media type, `setContent`/`setData` the body (read as the constructor reads the
   same argument), `setEncodingOptions` the body only for a flag that reshapes it, `setCallback` the body
   and the media type unless the callback is null, `setNotModified` a 304 with no body, `withoutHeader` the
   media type only for a name that may be `Content-Type`, and a cookie, cache-header, charset or protocol
   setter nothing. `prepare()` and the `send…()` methods are left out on purpose: `prepare()` may label,
   strip or re-status the response for a request this does not read. A link outside the table, a
   call it cannot name, and a setter an application's subclass OVERRIDES may have touched any of the three,
   so all three are unknown and only the class stands — never the receiver's shape passed through a call
   returning `static`, which would publish a body or status the link replaced. A subclass is safe to chain
   because the receiver's own fold emits a file, stream or redirect subclass as its own class, so laying
   facts over it can never turn a streamed body into JSON. Peeling is not a call hop, so it costs no depth
   and adds no dependency file: the only thing newly read is vendor reflection, which `BuildFingerprint`
   already covers through the app's `composer.lock`. `withStatus()` is deliberately absent (PSR-7's setter;
   no response class here declares it).
   A link that will not read is reported UNKNOWN in the facts it could have set, never refused: a header
   link drops whatever media type the receiver carried but keeps the status, a `->setStatusCode()` that will
   not fold drops the receiver's status but keeps the body, and a `->setData()` that will not fold opens the
   body but keeps the status — each keeps what the link cannot have touched. A status is read as EVERY
   constant it can be (`$ok ? 200 : 503`, `ScalarFold::ints()`), and so is one passed to the constructor or
   forwarded to a helper's status parameter; the adapter publishes one response per code, and a status
   stated but unreadable under `default` rather than under a code the endpoint may never send. An inferred
   range (`int<200, 299>`) is not a constant and folds to nothing. The same links written as STATEMENTS on a
   returned local (`$r->setStatusCode(202); return $r;`) are the same chain spread over lines, and are read
   as one (`LocalRestatements`): each chain made on the local is peeled by `FluentResponseChain` in the
   scope it runs in and folded into the next in source order, then laid over the response the local was
   built as. The local is read as what it was assigned BEFORE its resolved type, since `new JsonResponse(…)`
   types it as the stub's erased generic. A chain counts as having run only when it is an expression
   statement straight in a block that holds the return, ahead of it; anywhere else (a branch, a loop, a
   condition) its status JOINS the one before, since either can be sent. A plain reassignment of the local
   drops what came before. Anything else that may change the object — a chain the reader declines, a call
   made on it or handed it that `StateKeepingCalls` cannot show keeps it, a write through it, a closure
   capturing it, a non-plain write after a restatement — leaves the status, media type and body unknown,
   never the ones the object was built with. A parameter or `$this` is someone else's response and is not
   read this way.
   A helper handing its status parameter to `response()->json($d, $code)` records the accessor exactly as
   `new JsonResponse($d, $code)` does (`ResponseFactoryCall` is the one reader of those arguments, shared
   with the return-type extension), and a call site that passes nothing binds the parameter's DEFAULT —
   `$this->ok($d)` is the 200 its signature says, not a status nothing read.
   A Responsable asked to render itself (`$resource->response()`, `->toResponse($request)`) is not an
   opaque vendor call: the router sends ANY returned Responsable through its `toResponse()`, and
   `JsonResource::response()` is that call on the current request, so whoever WROTE `toResponse()` answers.
   The framework's own resource rendering is the receiver itself — it sends exactly what returning the
   resource bare sends — and is emitted as `JsonResponse<TheResource, PayloadStatusT>`: the status is KNOWN,
   it is the payload's to decide as it is for the bare return (the created-model 201, a Data class's
   `calculateResponseStatus()`), and a header stamped afterwards changes nothing about it; a chain's
   `->setStatusCode()` still overrides it, and `PayloadStatusT` then follows as the last argument. That is what
   tells the resource rendering itself from `response()->json($resource, 202)`, which only encodes it: the
   adapter publishes an encoded object without the envelope its own `toResponse()` adds
   (`FrameworkClasses::sentBy()`). An application-written `toResponse()` is read with that object as
   `$this` — not memoised, since an inherited override answers for whichever object it renders — whether it
   is reached directly, through the framework's `response()`, or by returning the object bare; inside it,
   `parent::toResponse()` is the framework rendering that object. EVERY return of the override is a response
   (`ResponseShapeRefiner::refineArms()`): a guard arm answering 410 beside `parent::toResponse()` is two,
   and if any arm cannot be read the whole widens to the declared class rather than publishing a subset.
   Whoever answers, the answer holds only until a closer override is written, so every project file of the
   object's hierarchy joins the dependencies.
2. **Value-flow / status provenance.** A callee's recovered shape is CALL-INDEPENDENT: a status that is
   not a literal is recorded as the `ParamAccessor` it reads from (the parameter itself, `->value`,
   `->name`, or a no-arg `->method()`), and each body member's provenance is recorded the same way. The
   call site then binds them: a constant-foldable argument pins the member to a literal (a per-arm
   `type` URI becomes a `const`), a caller parameter RE-HOMES the accessor one hop out, and anything
   else drops the provenance and leaves the member widened. A member reading the SAME accessor that
   drives the HTTP status becomes a `StatusMarkerT` (§5) for the response seam to fill, and one reading
   Symfony's status-text table AT that accessor (`Response::$statusTexts[$status] ?? 'Error'`, through
   any class inheriting the table) a `StatusTextMarkerT` carrying the `??` literal. A local assigned
   exactly once reads through to what it was assigned (`$status = $response->getStatusCode()`), one hop,
   and the analysed function's OWN parameters count too: nothing binds them, but two reads of one are
   still the same value. A value named before it is sent — that local, a body array or object built in one
   — counts only while nothing after it names the variable read except to read a member of it (a property,
   or a method called with no arguments), test its class, or make a call that keeps the object as it was
   (`FileAnalyzer::readHolds()`). A call keeps it where nothing it runs writes one of the object's own
   properties, read off the bodies it reaches (`StateKeepingCalls`): `$response->getData(true)`, or the
   response handed to a helper that only reads it. A `$response->setStatusCode(503)` in between, a helper
   that calls it, or the response handed where that cannot be followed, and it is the old status. An object
   body built in place (`new JsonResponse(new Problem($response), …)`) carries the same two markers in its
   member map, keyed by property, for each public readonly property its constructor's reached top-level
   statements write from such a read, or promotes from one, or that the `parent::__construct()` they reach
   writes off an argument it is handed (`ConstructorEchoes`). A chain's `->setStatusCode()` replaces the status the body echoed, so it widens
   every marker back to what the member was read as. Built by its class's own name, the object also
   carries each member its constructor writes once from a literal, final class or not (`exactValues()`,
   rule in `uir-and-extensions.md` §Discriminated unions); `new static` carries none.
3. **Enum-case accessor folding** (the final hop). When the call site binds a concrete enum case,
   `EnumAccessorFolder` resolves the accessors the callee applied to it: `->value`/`->name` from the
   case by reflection — VENDOR-SAFE, no body analysed; a no-arg `->method()` only for a PROJECT enum, by
   analysing one method body (a `match ($this)` arm naming the case, `$this->value`/`$this->name`, or a
   plain constant return), at every return the case can reach — a return behind `if ($this === …)` for
   another case is that case's answer, not this one's. A
   computed body, a vendor enum's method, or an un-pinnable argument folds NOTHING — honest-permissive,
   never guessed. A folded `->status()` supplies the response status as a literal, which the response
   builder prefers over the exception's throw-status hint.
4. **Object-payload constructor arguments.** When the body is an OBJECT rather than an array shape
   (`(new ProblemData(type: $p->value, errors: $errors ?? new Optional))->toResponse($request)`), there are
   no shape fields to pin a folded value into, so the arguments are recorded beside the class type: one
   member per argument the call site actually WROTE, folded by mechanisms 2–3 exactly as a shape member is.
   The construction site is either the receiver of the response-producing call or one project hop away
   through a factory that returns the object (`ProblemData::make(…)->toResponse(…)`); a deeper chain is a
   guess about which `new` produced it, so it declines. `??` reads through its left side, which is how an
   app spells "absent unless supplied". Beside the arguments, an object built by its class's own name
   carries the members its constructor writes once from a literal, as in mechanism 2.

   Being SUPPLIED is the fact this exists to carry, and it cuts both ways: an argument passed here puts the
   member in this response even where the class declares it optional, and an argument this call site did not
   pass leaves the map entirely rather than widening — it took its default, so it is not in this body. A
   third answer is neither: an argument whose TYPE admits an omission marker renders the key on some runs
   and nothing at all on the others, so its member is recorded OPTIONAL and asserts nothing. Only an
   argument that IS the awaited value settles one — the callee's `$param ?? new Optional`, met with a value
   that is neither null nor a marker of its own. A tail that reads THROUGH the argument
   (`$p->detail() ?? new Optional`) is never settled from out there however solid the receiver: what the
   caller proved is that the receiver exists, and the key hangs on what the read answers. The adapter's
   response seam reads the map for exactly that (§6): a supplied member is in the example whatever the
   schema calls it, while the schema still requires what it requires — a required member absent from the
   map is illustrated too — and still decides what each member looks like. Nothing here expands the
   object — property semantics, name mappers and `Optional`/`Lazy` markers are the adapter's business, and
   the engine only ever says "this response carries that object, built with these arguments".
5. **Bounds, memoisation, containment.** Depth and the per-analysis file budget are the §3 bounds
   reused verbatim (default 4 / 40). Memoisation is per callee `class::method` (and per
   `(enum-case, method)` for folds). A recovered shape is call-independent but NOT bound-independent, so
   the memo is gated in BOTH directions, or a route's body would depend on which unrelated route ran
   first:
   - a computation whose descent hit a depth/budget CUTOFF is returned for the current analysis but NOT
     memoised, since its richness would otherwise depend on how much budget was already spent before that
     callee was first reached;
   - and an entry is only SERVED to a caller that could have computed it: each entry records what its
     descent cost — every file it touched and how many depth levels it used below the callee — and a
     caller without that much headroom left recomputes instead, which truncates honestly. Cheap entries
     (the common case: a helper one hop from a leaf) stay hits everywhere; only a callee reached at
     genuinely different remaining budgets pays.

   A truncation is reported, not swallowed: the analysis carries an `inference.response-shape-truncated`
   info diagnostic counting the bound hits, since a response that quietly lost its body reads as a
   deliberate bare `JsonResponse`. Containment is
   the PRIME scope, not the descend scope: helpers in ANY primed app source root fold (including a
   modular `Modules\…` root), while vendor — never a primed root — is never followed. Cache soundness:
   every descended helper file and every folded enum's file is reported into `dependencyFiles`,
   re-contributed on a memo hit, so editing any of them invalidates the route fragment.

**A Responsable built in sight.** An application's own `toResponse()` is read once per rendering, never
memoised, so it can be read for the object it renders: where that object is a `new` of its class, or the
one `new` a project factory returns (read with the factory's parameters holding what the call passed),
each readonly property promoted from the constructor holds the argument's type, or the parameter's
default where the call provably passed none (`RuntimeAdapter::holding()`, the analyser's own reading of
an assignment). The body, status and media type then fold exactly as for any other return, a spread of an
extension array included. Readonly and promoted is the whole rule: those are the properties written once,
before any method runs.

Bounds are shared with §3 (bounds only — §3's scope note); the marker type is §5. "Folded status beats
the throw hint" is deliberate: the renderer's own status is what the client actually receives.

## 4b. The narrowing half: choosing a renderer's return site

§4a folds a shape once a return site is chosen. Choosing it is the other half, and it is where the
honesty rules live.

Each of a renderer's return sites is paired with the caught-variable class guard that makes it
reachable, and two source shapes need different machinery. An `if ($e instanceof X) return …;` chain
takes its guard from PHPStan's per-return flow narrowing. A
`return match (true) { $e instanceof X => …, default => … }` renderer collapses to a SINGLE return
whose scope leaves `$e` un-narrowed, so its arms are decomposed off the AST instead, reading each arm's
own `instanceof` conditions (walking `&&`/`||`, so a compound condition contributes every class named).
Selection is source-order-first-match either way — the runtime semantics of both shapes. A returned
ternary is the same conditional inline and expands the same way, one site per branch, each typed in the
scope the walk evaluated that branch in: collapsed, two responses are the supertype that says neither.
The walk's branch scope, not the return's scope filtered afterwards — once the walk is over there is no
analysis for a narrowing to read the condition's current type from, and PHPStan 2.3 drops a "falsey
removed" narrowing of an untracked call (`$request->is('api/*')`) rather than apply it.

A site that hands the narrowed parameter, whole, to a project helper — `return Problems::for($e);`, or
`->toResponse()` on what such a helper builds when the application wrote that method — is answered by the
helper: its sites are harvested narrowed on the parameter the value lands in, chosen by the same rules,
and the chosen one stands in for the site, which keeps its own position and guard. So a `match` written
inside the helper narrows as one written in the renderer does. Bounded by the trace depth and refused for
a helper already on the way; the helper's file, and the one its `#[ErrorComponent]` would be written in,
are dependencies.

A response POST-PROCESSOR (`$exceptions->respond()`) is read with `CallableRef::$narrowToEvery`, where
nothing is chosen: every site the narrowed type reaches comes back, and PHPStan's own type for the
parameter at each non-`match` site decides reachability too, since after `if ($e instanceof A) return …;`
it says "anything but an A", which no guard of required classes spells. Each site also carries the
parameter it returns unchanged (`ReturnSite::$returnsParameter`) and the literal-argument parameter calls
whose value the site's scope proves (`CallCondition`; PHPStan remembers `$request->is('api/*')` narrowed
inside the branch that tested it), and the `instanceof` tests of a parameter the scope answers outright
(`TypeCondition`; `$response instanceof JsonResponse` is false behind `if (! $response instanceof
JsonResponse) return $response;` however the guard is spelled). What a call MEANS, and what class the
parameter holds at run time, stay the adapter's. A `match` arm is read in the return's own scope, which has
narrowed nothing, so a guard spelled as an arm condition proves neither kind of fact.

A scope proves a guard's parts only where the guard pins each one: inside `if (A || B)` PHPStan knows the
whole and neither half. So each site also carries the guards on its way, read off the source
(`ReturnSite::$reachedWhen`, a `ConditionTree`): the condition of every `if` branch, `elseif`, `else` and
ternary arm around it, and the negated condition of every earlier `if` in its statement lists that leaves on
every branch, with `&&`, `||` and `!` kept. Its leaves are the same two kinds of fact; anything else is an
unknown, so a disjunction with an unreadable half rules nothing out. A test of the narrowed parameter is
answered by the harvest, against the narrowed class, by the same `isSuperTypeOf` question that decides
reachability; the adapter answers the rest, in three values. A leaf reads the value as it was handed, so an
`instanceof` test counts only where the name is held there, and a call only where nothing before it could
have written its receiver, reading a literal-argument call in another guard's condition as a question.

A scope answers about the value a name holds THERE, so every one of those facts — a call's answer, a class
test, and the narrowed parameter's own type — is read only for a parameter nothing that can run first has
rebound (`ParameterUse::heldAt()`): a write `LocalWrites` names, or a reference taken with `use (&…)` or
`[&…]`. Behind `if ($response instanceof JsonResponse) { $response = response(…); } return $response;` the
scope says "not a JsonResponse" of the rebuilt value, and read as a fact about the one handed in it made the
callback's only return unreachable. A rebound parameter narrows nothing, so its site is open to every type.
A write through the value is not a rebinding: PHPStan forgets a call's remembered answer once another call
may have written to its receiver. A callee taking an argument by reference is not seen, as in `LocalWrites`.

A returned VARIABLE assigned on some paths is as many answers as values it may hold (`HeldValues`): each value
assigned to it, read in the scope it was assigned in with the statements run on it since laid over it
(`LocalRestatements`, `ContentTypeLabel`), and the parameter as it was handed where a path assigns none. Each
carries the guards that choose it, so the callback above is a rebuilt response where the guard holds and a
hand-back where it does not. Statement lists, `if` chains and assigned ternaries are followed; a write in a
loop, a `switch` or a `try`, or through a reference, leaves the one joined site. A render callback, which is
read for one answer, is given one only where the narrowed type leaves a single value.

`CallableRef::$narrowProperty` narrows a property of `$this` in place of a parameter, through the same
harvest: a ternary expands, a `match (true)` arm's `instanceof` conditions on `$this->{property}` form its
guard, and PHPStan's type for the property fetch at each site decides reachability. The adapter reads a
resource collection's `with()` this way, once per envelope — `$this->resource` is the paginator a page was
built from or the base collection Laravel collected a list into — so a branch on the paginator folds the
way a renderer's branch on the thrown exception does. As for an exception, the guard reads the narrowed
class as EXACT (`NarrowingGuard::satisfiedBy()` is an `is_a` of that class): `Collection` satisfies no
`instanceof Paginator`, although PHPStan's own `ObjectType` answers "maybe" for a non-final class against
an interface. That is only sound because the host names the class the value really is — so a page built by a
configured terminal, whose class is the application's, has its `with()` read whole.

A `match` on the value's own class (`match ($e::class)`) compares it whole, so whether an arm for a SUBCLASS can
answer turns on whether the class is exact. `CallableRef::$narrowsExactly` says it is, and such an arm is passed
over. Without it, the default, the first such arm answers, because a subclass may be what was thrown. Both requests
share one analysis where no arm names a subclass.

An exception MAPPER (`$exceptions->map()`) is read with `CallableRef::$returnsExceptions`: the sites are
harvested exactly as for a post-processor, and each one that does not hand the parameter back is also read
into `ActionAnalysis::$throws` as the throw of what it builds — `ThrowAnalyzer::returned()` wraps the
returned expression in the `throw` it stands for and asks `statusForType()`, so a literal constructor
argument, a local assigned once, a class's own static factory and a pinned status read exactly as they
read at a `throw`, and one grammar decides both. Only an instantiable `Throwable` counts as a class; a
return naming none (a declared interface, an abstract base, a `mixed`) comes back typed `UnknownT` rather
than as its declared type, so the adapter can tell an incomplete answer from a whole one without reading a
diagnostic code. An `HttpResponseException` (or a subclass) is no status but the response it carries, read
by `carriesResponse()` as a `throw` of it is, so it comes back as the class with no status and that response
on `ThrownException::$response`. What a translation MEANS — which entry matches, what several answers
amount to — stays the adapter's (`InferredHandler\ExceptionMapTranslator`).

`ParameterUse` judges "unchanged" off the AST, over every use of the parameter that can run before the
return. A use is a TOUCH unless it is the receiver of a reader (`get*`/`is*`/`has*` other than
`isNotModified()`, which rewrites a response whose validators match into a 304 — the prefix rule is held to
every such method of the framework's response classes by calling each; a header-bag reader; a header
write naming literal headers other than `Content-Type`; or a link `FluentResponseChain` documents nothing of,
`->setPrivate()` say, alone or in the chain that is returned), an `instanceof` operand, or the value itself
handed out by a `return` through ternary/`match` branches. Everything else — reassignment, a write through
it, any other call on it, and ANY other appearance (an argument to a function, static or method call, a
constructor, an alias, a closure capture, `extract()`) — is a touch, because an object is a handle and code
the analyser does not read may write through it; so is any reach into the scope that never names it (a
variable variable, `func_get_args()`, `func_get_arg()`, `compact()`, `get_defined_vars()`,
`debug_backtrace()` — PHP refuses to call these dynamically, so a call by name is every spelling). The
rewritten answer is then read as unread, which keeps the rendered answer beside it and says so. A touch
does not count where it cannot run first: in a branch exclusive of the return's (the other arm of an
`if`/ternary/`match`), after a `return`, `throw` or `exit` that leaves first — unless a `try` with a catch
encloses the touch, since whatever the touch throws lands in the catch, which may go on to the return (all
but where the return sits in that same block with no loop around) — or written after the return, unless a
loop encloses both or it sits in a `finally`. One escape is not read: a callee handed nothing reaching up the call stack for its caller's
arguments (`debug_backtrace()` inside the helper), which no expression in the callback shows.

Two honesty rules ride on top:

- **Delegation honesty.** A broad `return null` early-out that does not branch on `$e` — the
  `if (! $request->expectsJson()) return null;` shape — must not shadow a later per-type response arm:
  the documented API path is the response, not the framework fall-through. A broad delegation site
  therefore loses to any response-producing site; only a genuine per-type null arm (an exact guard) or
  an all-delegating renderer resolves to delegation.
- **Narrowing honesty.** When the chosen site is a broad guard that shadowed a later EXACT `instanceof`
  match, or when two arms claim the type exactly, an `inference.ambiguous-narrowing` info diagnostic is
  raised rather than presenting the recovered shape as certain.

**Closure harvesting (verified PHPStan behaviour).** When a closure is harvested by line — the
`RateLimiter::for` limiters — the visitor must be driven INSIDE the `processNodes` pass, on the live
scope. An arrow function's RAW scope is lazy — a fiber scope on 2.2.0–2.2.9 — and cannot type expressions
once the pass has ended, so nothing may be deferred until after the walk.
`ClosureReturnStatementsNode::getStatementResult()->isAlwaysTerminating()` distinguishes a conditional
(fall-through) closure body from an unconditional one; a limiter that does not always return is left
unrecovered rather than half-folded.

The "raw" qualification is load-bearing, and it is also why `traceClosure()` is the one walk that bypasses
`FileWalks` (§2). Stabilising lifts exactly that limit — a stabilised arrow-function scope answers after its
pass like any other, verified — so it is not that closures cannot be replayed. It is that these visitors take
the raw scope, `$statement->getScope()` for a full closure and the callback scope itself for an arrow
function, because a return's flow refinement lives only there; a recording holds nothing but stabilised
scopes, so it has nothing to hand them. Every `ClosureReturnStatementsNode`/`InArrowFunctionNode` consumer
takes a live `processFile`. The decision is owned by `PhpStanTypeEngine::traceClosure()`'s docblock.

## 5. DType model + translator

Closed set: `ScalarT, LiteralT, ArrayShapeT(fields, isList), ListT/MapT, UnionT,
IntersectionT, ClassT(fqcn, typeArgs), EnumT(fqcn, cases), CallableT, NullT/VoidT/NeverT,
StatusMarkerT, StatusTextMarkerT(type, fallback), UnknownT(reason — always carries why)`. Nullability =
`UnionT[..., NullT]`.

`StatusMarkerT` and `StatusTextMarkerT` are the non-language members: resolution SIGNALS ("this body
member echoes the response's own HTTP status", "… its reason phrase") synthesised by the response
refinement (§4a) and resolved by the adapter's response builder against the status the response is
documented under. The translator NEVER produces them — PHPStan has no such type. They are DTypes rather
than a transient side-channel because they must survive SERIALIZATION: they ride inside the payload (or
the member map) of a `JsonResponse<…>` `ClassT` in an `ActionAnalysis`, while resolution happens later, in
the adapter. Same rationale as `uir-and-extensions.md` §8. The status resolves before schema conversion
(a `const`); the phrase resolves for the EXAMPLE only, from the installed framework's own table — the one
the response is sent with — since a body shared across statuses has no one phrase, and its schema stays
the type the member was read as.

Translator (`TypeTranslator::translate(PHPStan\Type\Type, TranslationBudget): DType`):
ConstantArrayType → ArrayShapeT (optional keys honored, isList from the accessory OR derived from a
`0..n` key sequence, which is what makes a docblock tuple an array too);
Constant scalars → LiteralT; UnionType → flatten + canonical sort; IntersectionType →
strip accessory types, collapse single survivor; ArrayType → ListT or MapT on its KEY, since
`isList()` is only MAYBE for `array<int, V>` — an int-capable key is a JSON array, except in an array of `mixed` whose key may be a string
too, which is either; the rule core's `ArrayKey` owns and BOTH paths call (uir-and-extensions.md §8); GenericObjectType/ObjectType →
ClassT/EnumT via ClassReflection (source location = provenance); TemplateType → its bound,
else UnknownT; MixedType/unknown/budget-exhausted (depth 12) → UnknownT(reason).
Translation is EAGER at query time (the result must be serializable); class expansion
is LAZY via `classMetadata()` (memoized per class per run).

### Eloquent column source (Wave A, 2026-08-05)

A real Eloquent model declares **no** PHP column properties — attributes are magic (`$attributes`) —
so `ClassMetadataFactory`'s public-property enumeration yielded zero columns for every realistically
authored model (AUDIT-eloquent Finding 0). The column universe is now a **union, most-authoritative
first**, split across the placement boundary:

1. **`@property` / `@property-read` class docblock tags** — the ide-helper convention. Read by
   `DocBlockReader::properties()` and typed through the shared `TypeStringParser` grammar, appended
   as `PropertyMetadata` in `ClassMetadataFactory` (a native public property of the same name wins).
   The reading lives **in the engine's** `ClassMetadataFactory` (it owns class metadata) over the
   grammar in `Core\TypeGrammar`: the tag is a general PHP/phpstan convention (Data/Resource classes
   documented this way benefit too), not Eloquent vocabulary. This is the primary, high-confidence
   source.
   The same factory also refines a **declared** property from a docblock, which is what a spatie Data
   class needs: `array` and `array|Optional` are the most a promoted constructor property can say
   natively. The element type is written either in the constructor's `@param` tag or in the promoted
   parameter's **own `@var`** — PHP exposes that docblock through `ReflectionProperty::getDocComment()`,
   and it is the commoner form, because it is where the prose describing the member already sits. Both
   are read, the `@param` first; a plain property has only its `@var`.

   Refinement is one-directional, in two shapes:
   - Where the reflected type is **vague** (bare `array`, `mixed`, no type at all) a docblock type
     REPLACES it, and only when it is itself precise — so `@var array` never displaces a better native
     type and a native `string` is never second-guessed.
   - Where the reflected type is **precise but generic-blind** (a bare class: `DataCollection`,
     `Collection`, …) a docblock may only PARAMETERISE it: the arguments it states for that same class
     are grafted on and nothing else changes. A tag naming a different class — a subclass included — a
     different shape, or nothing parseable adds no arguments, and a `|null` in the tag never makes a
     non-nullable declaration nullable.

   Unqualified names in the tag resolve through the declaring file's `ImportContext`, class-level
   `@property` tags included — a short name parsed without it can never be recognised as an enum.
2. **Floor sources** — `$casts` keys (a cast key IS a column, typed by its cast via `CastSchema`),
   `$dates` entries (date-time), and `$fillable`-only names (permissive `{}` at lowered confidence).
   A floor column the date policy speaks for is dated by it, not by the source that named it.
   These are Eloquent vocabulary, so they live **in the adapter** (`ModelSchema` unions them over the
   engine metadata; `EloquentModelReflector` reflects them without booting the model). A cast/date
   floor column is treated as serialised (required); an untyped `$fillable`-only one stays optional.

When **no** source yields a column the empty-object behaviour is kept, but `ModelSchema` raises the
`eloquent.no-columns` info diagnostic telling the author to add `@property` tags — never silent. It is
raised against the FINISHED property set, after appends and `$with` relations have had their chance to
add a key: the notice claims the response is a bare object, so only what was published may decide it.
The `eloquent.custom-date-serialization` notice reads the same way — it fires where a date attribute
the document carries actually gave up its `format`, not where the model merely owns (or inherits) the
`serializeDate()` override. `DateColumnSchema` is the one place that decides both, so the weakened
shape and the flag come out of the same call and no publishing site can emit one without the other.
A date attribute reaches the document at two of them: the model component, and the path parameter of a
route bound on a date column (`{journal:filed_on}`), which reads the same policy through
`EloquentModelReflector::columnSchemaFor()` and reports against the route.

Which casts the policy speaks for is `CastSchema::serializesThroughDateHook()`, and it is the
framework's own list matched the framework's own way — the whole `$casts` VALUE, so a cast naming its
format (`datetime:d/m/Y`) is written with that parameter, never reaches the hook, and an override takes
nothing from it. That is also why `CastSchema` is read in two directions, `written()` and `accepted()`
(defect-classes.md §"One table answering both directions of the wire" states the rule and what it cost).
The date casts are the rows that branch: a cast naming its own `:FORMAT` is written with that pattern
(`CastSchema::ownDateFormat()`, one reading for all five), and a cast naming none goes to
`DateColumnSchema`.

A `$dates` entry gets no such split, and the asymmetry is grounded rather than accidental: a cast names
the column's temporal domain and `$dates` only marks the name as a date, so there is no narrower
request answer to give and the policy's date-time stands at both sites. `ModelSchema` keeps the KEYS
that lost a format rather than a flag, because the accessor pass runs after the column passes and a
mutated attribute is serialised as the accessor returned it — never through the override — so a column
an accessor publishes stops counting towards the notice.

The policy is read wherever a date attribute is published, INCLUDING one a `@property` tag already
typed — the common shape, since `php artisan ide-helper:models` writes a tag for every column, and what
those tags name is a Carbon: an OBJECT, which is not what any response carries. So the tag decides that
the column exists and never what shape it has. The `$casts` entry is the one source that outranks the
policy, and only where it states its own format (`datetime:d/m/Y`), which Eloquent applies instead of
the hook.

Typing a date-time in general is core's, not the adapter's: `DateTimeInterface` is a PHP type, PHP
forbids userland implementations of it, and `json_encode` decides the bytes. `DateTimeTypeToSchema`
therefore sits in core ahead of the class mapper, and what it may SAY is bounded by bytes that have been
read rather than by what a class declares. `JsonSerializable` says a class states its own JSON form and
never which one, so the RFC 3339 string is published only for the declarations on the mapper's own
`READ_JSON_FORM` list — Carbon's two classes and its interface, named by string because core requires
none of them, and matched as the DECLARING class of `jsonSerialize()` so a subclass inheriting one is
covered and one restating it is not. PHP's own `DateTime`/`DateTimeImmutable` state no form, and
`json_encode` really does write them as an object (`{date, timezone_type, timezone}`), so they are left
to the class mapper, whose bare object is the true answer rather than a second guess.

Everything else the closed domain holds is widened to `{}` at low confidence: another stated form, whose
bytes could be a UK date or a unix integer as easily as RFC 3339, and the bare `DateTimeInterface`, whose
value may be any of the above — the class mapper's `type: object` is true there only for PHP's own.
`lint.vacuous-union` reports the widening where it meets a nullable arm, which is the channel an author
already reads, so no new code was minted for a population nothing in the corpus had measured. The one
unknowable left is `Carbon::serializeUsing()`: a runtime call no static reading can see, so an
application that makes it is documented at the default form. That is the same shape as `serializeDate()`
on the Eloquent side, with no declaration to detect it by.

**Source (2b) — Larastan schema knowledge — was investigated and deliberately skipped.**
`ClassMetadataFactory` is a native-reflection + docblock component that never enters PHPStan's
analysis scope. Larastan's `ModelPropertyExtension` / `SchemaAggregator` resolve a model property
lazily *during analysis of a `$model->column` member-access expression* and expose no
enumerate-all-columns entry point we can call without reaching into private analysis internals — which
the brief forbids. Revisit only if a first-class schema-introspection embedding is added later.

The `casts()` **method** form (Laravel 11+) is not yet folded into the floor casts (it needs method
analysis, unlike the reflected `$casts` property) — tracked as AUDIT-eloquent gap #2 (separate M
effort); the `$casts` property form is recovered today.

### Which keys a constructed object always carries

`json_encode` leaves out a typed property nothing assigned, so whether a response carries the key is
whether every path that completes the constructor assigned it (`Metadata\ConstructorInitialisation`). The
answer is read off PHPStan's tracking of property initialisation at each end of the constructor — so a
branch, an early `return` or a never-returning call is judged as PHP runs it — and a path that throws
builds no object, so it leaves nothing out.

PHPStan tracks a property only in the constructor of the class DECLARING it. A constructor that runs
`parent::__construct()` as a top-level statement nothing before it can `return`/`goto` past
(`ReachedStatements`) takes the parent constructor's answer, read the same way and recursively, unless it
assigns the property itself after the call. A call in a branch is not composed: nothing is claimed. PHPStan
tracks no `unset()` either, so an unset of the property — in the constructor or a helper it follows, by name
or through a dynamic `$this->{$name}` — answers that a path may leave it out.

A skipping path is a proof only where nothing PHPStan does not follow takes part in building the object
(`Metadata\ConstructionEscape`). It follows one level of `$this->method()` into a method the constructor's
class declares (its own or a trait's) and that the class being built does not override, and nothing else:
not a call made from inside that method, not `self::`/`static::`/`parent::`, not `$this` handed on as an
argument, aliased, used in a closure or written through a dynamic `$this->{$name}`, not the property passed
as an argument (it may be by reference). Any of those, or a constructor only the class can call — whose
named constructors then decide what an instance holds — leaves the skip unproved. A composed
`parent::__construct()` is the one call exempted; the property is then an inherited one PHPStan tracks no
write to at that level, so any use of it there leaves the parent's skip unproved too. An analysed
constructor whose helper the class being built overrides is not the body PHP runs, and is not answered.

## 6. Exception flow (3 layers)

1. PHPStan throw points (free). **Noise rule (corrected): drop `!isExplicit()` points**
   (bare `Throwable`) — `canContainAnyThrowable` is NOT a discriminator (nearly all
   points, including real signal, flag it). Dropped/demoted points are counted + verbose-logged.
   From PHPStan 2.3 a call whose every DECLARED class a narrow catch took leaves an implicit point
   typed `never`, for an enclosing `try`'s sake; it names nothing, and a declaring callee is not
   descended — doing so would publish what its `@throws` hides on 2.3 and nothing on 2.2, which keeps
   no point — so it is skipped; its closure arguments are read with the calls 2.2 leaves no point
   for at all (the closure hop, below).
   A call to a callee returning `never` (native, `@return never`, `@phpstan-return never`, `noreturn`)
   that declares no `@throws` gets an EXPLICIT bare `Throwable` point: the analyser's way of saying the
   call does not return, not a declaration. It is read as the undeclared call it would be typed `void`
   and descended, as `pointOutsideTry()` already read it; a declared `@throws` stays authoritative.
   **What a catch takes is read off the source** (`EnclosingCatches`), never off a point's type: every
   class the `catch`es around the point's own try statements name, plus those around each call and
   closure the path descended through and around each place a callee runs a closure it was handed (a
   catch that rethrows its own variable names nothing), and a result that is an instance of one is dropped — at every
   layer, registry and closure hop included. The analyser cannot decide it for an UNDECLARED call: 2.3
   types that point `Throwable~Caught` and 2.2 plain `Throwable`, so keying on the type would publish
   by PHPStan minor. A class either side cannot reflect is kept, and a catch narrower than the thrown
   class takes nothing, since it may take only some instances. A catch that can rethrow its own variable
   (`catch (\Throwable $e) { DB::rollBack(); throw $e; }`) takes nothing either: the rethrow lets out
   whatever the try raised, which its `$e` — typed as the catch for an undeclared call — cannot spell. A
   catch that HANDS its variable on — to a call (`$this->fail($e)`, `report($e)`, `throw_if($x, $e)`) or
   into an assignment — is read the same way, since a helper that rethrows is as common as a `throw $e`;
   a `new` is not a hand-off (`throw new B(previous: $e)` lets out B). The one exception is a hand-off the
   build can prove harmless: an application method or function whose body reads the parameter only through
   `Throwable`'s final accessors (`getMessage()`, `getCode()`, …), by the same grammar
   (`EnclosingCatches::readsWhole()`); anything it cannot read, vendor `report()` included, lets it out.
   Where the analyser left such a call or `throw` no point, because the catch took all it could name, the point
   it would have made outside the try is re-read (`ThrowAnalyzer::pointOutsideTry()`): the callee's
   `@throws`, or a bare `Throwable` to descend into. Every class whose ancestry the test read — thrown and
   caught — joins the dependency set, dropped or kept, since re-parenting either changes the answer.
   **A backed enum's `from()` is the one declaration read against its argument** (`EnumLookup`). PHP
   declares it on the application's own enum, so its `@throws ValueError` and `@throws TypeError` would
   otherwise publish as the application's 500s at every lookup. Where PHPStan pins the argument to
   constants, each is matched strictly to the cases, as PHPStan's own `from()` return type matches it: a
   value of the backing type finds its case or throws `ValueError`, any other throws `TypeError` under
   `strict_types` and is left as declared without it, since coercion decides. A class no value throws is
   dropped and one every value throws is `certain`; the enum's files join the dependency set either way.
   A runtime argument keeps both declarations, and `tryFrom()` declares neither.
   **A point an operand always throws ahead of is never reached** (`Unreached`). PHP evaluates a call's
   arguments and a method call's receiver before the call, so where one of them always throws — a `throw`
   expression, or a `from()` whose every constant value throws — the call, construction or `throw` is never
   made and only that operand's own throw leaves: `throw new X(Enum::from(999))` publishes the `ValueError`
   and not `X`. A `return` whose value always throws answers nothing, so the action's harvest drops it.
   Operands PHP may skip (`??`, a ternary, a nullsafe call's arguments) never count, and the enum read joins
   the dependency set either way.
   **`throw_if()` and `throw_unless()` are read as the `throw` they stand for** (`HandedException`). Their
   generic `@throws TException` names at most the class (nothing, for a class name), and the construction
   that decides the status is the argument: an instance is `throw $it`, a class name is
   `new $class(...$parameters)` with the arguments after it, names kept, a closure's returns are read the
   same way, and any other string is `new RuntimeException($message)`. Each synthesised `throw` then goes
   through the literal-throw path — status, carried response, catches, and the declaring-callee read — so
   the grammar is the one a `throw` gets. Gated on the resolved callee as layer 2 is, and an argument that
   cannot be read leaves the declaration standing. **A conditional thrower handed the condition it never
   throws on throws nothing** (`GuardCondition`): `abort_if`/`throw_if` on a falsy condition,
   `abort_unless`/`throw_unless` on a truthy one, read off the condition's NATIVE type, which PHP enforces —
   a docblock that narrows it too far must not drop an error the request can get.
2. `KnownThrowers` registry (engine-owned and `@internal` — NOT a user surface; §7 is the
   sanctioned escape hatch), keyed on the callee NAME and gated on the
   RESOLVED callee — **dual role**: (a) *enrich* explicit stubbed points with a status
   (`authorize` → 403, `validate` → 422), (b) *rescue* still-implicit forwarders by callee name
   (static `Model::findOrFail` surfaces only as implicit bare Throwable — unlike Builder
   `firstOrFail` — the registry restores ModelNotFoundException/404 as `likely`).
   `abort/abort_if/abort_unless` → HttpException with status via constantValueOf (arg 0 for
   abort, arg 1 for abort_if/unless). Route-model binding → 404 (pipeline supplies).
   **The gate**: a bare name is a guess, so the registry speaks only for callees this build
   cannot read — vendor, a stub, a trait method (which resolves to the using class's file
   without being declared there), a magic forward, an unresolved receiver. Where the callee
   resolves to a project method whose body the analysis really holds, layers 1 and 3 read what
   it actually throws and layer 2 stands down: an application's own `validate()` throwing its
   own exception is that exception, never a 422 `ValidationException`.
3. Bounded descent into project-code callees lacking `@throws` (**depth 3** — observed max
   real depth 2; the vendor-file gate, not depth, does the real containment), memoized,
   cycle-guarded; vendor never descended. A callee is a method or a FUNCTION: `CalleeResolver::resolve()`
   answers an application function by its name and file, `FileAnalyzer` harvests its
   `FunctionReturnStatementsNode` beside the methods, and the function's file joins the dependency set as a
   method's does, so a guard or response helper written in `helpers.php` reads as the same body written as
   a method. **Trap: descent targets must be added to the
   analysed set on BOTH parser+resolver BEFORE first parse**, or CachedParser caches a
   body-stripped copy and descent silently reads zero throw points.

### The status an `HttpException` subclass carries

A subclass that IS a status states it in its own `parent::__construct()`, which no name-keyed table can
see, so five reads sit under layer 1 and answer in this order — most specific first, each speaking only
where the one above it could not:

- **What the class pins on every instance** (`SubclassStatus`) — a constant reaching the parent call,
  or, for a class only it can construct (private constructor, no trait, no write to the parameter before it
  is forwarded), the one status every `new` it writes of itself folds to: one leaving the slot empty takes
  the constructor's default, one writing it takes its own literal, and they either agree or the class pins
  nothing.
- **What THIS construction passes** — the argument a `throw new X(…)` writes into the slot the class
  forwards, the constructor default where it writes none. The construction is the one the throw names,
  written at it or one assignment behind it (`$e = new X(451); … throw $e;`), through the same local
  reader the closure hop uses; a rethrow of an exception this body did not build stays silent.
- **What the factory the throw names builds with** (`FactoryStatus`) — one hop, no further.
- **What the callee that DECLARED the throw builds with** (`ThrowAnalyzer::inDeclaringCallee()`) — for a
  throw point that is a CALL, carrying a `@throws` and no construction of its own. **A `@throws` is
  authoritative about which CLASS a call raises and says nothing about which STATUS**, and conflating the
  two was the whole defect: layer 1 took the declaration and stopped, so an application that documents its
  guards — the idiomatic thing to do — lost every per-factory status and published the placeholder 500 for
  a 409 written two lines into the callee. The read is the same grammar the throw site's is, one hop on:
  each `throw` of this class in the callee's body folded by `atThrowSite()` in its own scope, and where
  every one folds the callee states EVERY status among them — one when they agree, several when its
  `throw`s build the class at several. Those are the responses this call can raise, whichever branch ran,
  so each is published (`ThrowSiteStatus`); this is the one read allowed more than one answer, because it is
  the one reading exactly the throws this call reaches, where the class's agreement below speaks for
  constructions anywhere. One `throw` that would not fold leaves the callee stating none, and a `throw`
  there that presents no construction at all — a rethrow, one hop further down — takes the whole reading
  with it rather than letting the rest speak for a subset, and the class's own agreement is then still
  entitled to answer.
- **What the class's own constructions agree on** (`SubclassStatus::agreed()`) — the same fold as the
  first read, without the private-constructor condition, and therefore a weaker claim: the constructions
  are a subset of the application's rather than all of them. It answers only where the throw point carried
  NO construction for the reads above to fold and no declaring callee built one either, which is where the
  fold used to be asked for a literal `throw` node alone and every other way an exception reached the
  analysis got no status at all — a throw inside a closure, one written in a trait and declared at the
  caller, a rethrow. A construction that presented itself and would not fold has spoken: the response is
  whatever was chosen at run time, and the class's agreement is no evidence for it, so the order (not a
  `??` chain) is what keeps this honest.

**Reading a body is not walking into it.** What interprocedural DESCENT decides is which errors the
document CARRIES, and `project_paths` bounds that on purpose; the declaring-callee read changes only what
the error the document already carries SAYS, so its gate is the application's own source — the same scope
every other status read uses, for the priming reason below. That is what lets a modular guard state its
status as plainly as one in `app/`. Measured over one build of the fixture's throw corpus when it held 57
(it holds 189 actions on four controllers now; every one added since depends only on files those already
did, but for the nine whose closures a helper runs, which add `app/Support/Attempts.php` and the helper
files, the seventeen that read a reason enum, which add the enums and exception classes they read, the
twenty-five on the assertion controller, which add it and the two exception classes it throws, the seventeen that
tell an error's class apart, which add their own controller, and the four
reading a framework parent, a transaction closure or a private guard, which add the exception class and the
two services they read — none
re-measured), the analysed-file count is 163 with the read and 163 without, so no recorded walk is discarded; the cost is two
extra live file walks (25 against 23), one per callee body whose `throw` states a status —
`app/Services/ManifestDeclaredQuery.php` and `modules/Billing/LedgerReviewQuery.php` — and no measurable
wall time (1.2s either way).

**What counts as a construction the class makes of ITSELF** is one rule, and both readers of it obey it:
a `new` written in the class's own declared code OR in a class it inherits from. `new static(…)` in a base
builds the subclass by late static binding, so it is one of the ways that subclass is built; `new self(…)`
in the base builds the base, whose instance is another class's. So `agreed()` walks the hierarchy up to
`HttpException` and `FactoryStatus` accepts a factory a base declares, both reading each body against the
class it is WRITTEN in. Read them all or read none: an ancestor written in a file the build cannot open,
or one using a trait, leaves a construction unseen, and a partial set is a status the class may not have —
a subclass with its own factory under a base that also builds it really does have two statuses, and
reading only its own declared code publishes one of them for both.

The middle two are one rule (`ConstructionStatus`), because they are the same construction one hop
apart: a `throw new X` and a `throw X::make()` whose factory is `return new self` must publish the same
status, and they once did not. The agreement over a SET of constructions is that same rule again
(`ConstructionStatus::agreedIn`), read by the class, by a factory, and by nothing else: one construction
that would not fold takes the whole answer with it, and two folding differently state neither. Every fold
happens in the scope at the CALL, never a body's end scope — a constructor that reassigns its status
parameter after forwarding it makes the two disagree, and the end scope names a value the callee never
received.

**A slot can be read through the enum case it holds.** `parent::__construct($reason->status(), …)` forwards
the `$reason` slot together with the read (`SubclassStatus::statusRead()`, a `ParamAccessor` of kind
`Method` or `Value`), and every fold above then applies that read to the case the construction passes
(`CaseStatus`, through `EnumAccessorFolder`). A subclass handing that parent a bare `$reason` forwards the
same read on its own parameter; one handing it `$x->method()` is a read of a read and forwards nothing.
The same fold answers an argument that is already `Case->status()` (`abort(Reason::Gone->status())`,
`parent::__construct(Reason::Gone->status())`), and so does every status the response tier reads
(`ResponseShapeRefiner::statusIn()`): `response()->json()`/`noContent()`, `new JsonResponse()`, a plain response
the factory makes (`response($content, $status)`, `->make()`, `->view()`: `MadeResponseCall`), a stream, file or
redirect the framework makes (`stream()`, `back()`, `redirect()->to()`, `new StreamedResponse()`: its signature's
`status` parameter, `TransportResponseCall`; emitted as its own class, `RefinedResponse::$transport`), a chain's
`->setStatusCode()`, and an argument bound at a helper's call site, whether it is the case or the status read
off it. A factory call whose type carries the status as a bare int is refined for it
(`outranksResolvedType()`), and the status's files — the enums the read went through, the class constants it
names (`ConstantSource`) — are recorded wherever the response tier reads one. A case chosen at run time is
folded over every case its type may be, and states a status only where they all agree: cases mapping to two
statuses are no status and the unread notice. Codes written at the call are each an exception of its own, so
`abort($a ? 403 : 404)` is two throws. The response tier holds to the same rules, so one read means one answer in both;
its `default` for disagreeing cases is vague where `$ok ? 200 : 503` is two responses, but true. That holds
for `$case->value` too, whose PHPStan type already holds every backing value: where the cases disagree
(`CaseStatus::disagrees()`) that union is not read as the codes, so inside a helper the read on its
parameter stays the accessor the call site binds — `$this->fault(Fault::Gone)` is that one case's status,
and a `response()->json()` there no longer keeps the union its type carries. A type that is not wholly enum
cases (an interface, a nullable) states none.

**A response class the application derives is the same read rooted elsewhere.** `class GoneResponse extends
Response` handing `parent::__construct('', 410)` states its status exactly where an exception subclass does,
so `SubclassStatus` is one walk with a ROOT per family: `HttpException` at argument 0, and each framework
response the refiner reads (`ResponseShapeRefiner::roots()`) at the parameter its installed constructor names
`status`, with that parameter's default. The response family adds two facts the exception family has no use
for. A `$this->setStatusCode(…)` the constructor makes as one of its own statements AFTER the parent call
replaces what the parent was handed, and any other placement of one (before it, in a branch, twice) states
nothing. And a slot a `parent::__construct()` leaves empty passes the parent's default — the root's, or the
application constructor's — which holds for exceptions too. The refiner binds a forwarded slot at the `new`
the way a `throw new` is bound, and reads a JSON or plain response's BODY off the same constructors
(`ParentArgument`); a file, stream or redirect keeps its own class (`RefinedResponse::$transport`). A plain
response's content, however it was built, is read by one reader (`PlainContent`, as Laravel's
`Response::setContent()` decides): nothing is no body, an array or anything Laravel morphs is JSON under
`application/json` over any stated header, a Renderable is the view, and any other scalar is text under the
stated `Content-Type` or `text/html`. Content of no one kind is an open body: under `*/*` where it may be
morphed, since either label may be sent, and otherwise under the label text would have. A chain's
`setContent()` follows the same rules, and an unread label on it is `*/*`, never JSON by default. Text under
a JSON label is JSON text: what a `json_encode($data)` written there encodes, or an open body, never a
string. Only a
class in the application's files is read: a package's subclass stays the bare class it is typed as.

**Every file the status was read from is a dependency.** The class's whole hierarchy, the factory's file,
and two the body itself does not name: the file a callee's body is WRITTEN in — PHP reports a
trait-imported method as the using class's, so a shared guard clause's `throw` and `@throws` are reachable
only through `Callee::writtenIn()` — and the file declaring a class constant a fold read
(`ConstantSource`), since `parent::__construct(HttpStatus::CONFLICT, …)` takes its status from somewhere
else entirely. Under-keying either one leaves a warm build publishing a status the code no longer states.
`Tracer` had the same defect and no longer does: `TraceFiles` keeps the two questions apart — `admit()`
opens a file and charges a budget slot, `depend()` records one without charging — so recording the file a
body was written in cannot make a trace reach less. The reader that still has it is
`ResponseShapeRefiner`, where `DescentBudget::$files` is simultaneously the dependency log and the budget
ledger: `computeCalleeShape()` and `factoryShape()` touch `$callee->file` alone, so a response shape
recovered from a trait-written body names only the using class's file. Splitting charge from record there
needs a second seam — `affordable()` re-checks a memo entry's file set against the budget — so it is a
change of its own with its own measurement.

**A closure the analysed body hands to a callee.** PHPStan scopes a closure separately, so a `throw`
inside one reaches the enclosing method as the CALL that received it — a bare `Throwable` where the callee
declares one (`Connection::transaction`), nothing at all where it does not. `FileAnalyzer::closures()`
already holds the closure's own `ClosureReturnStatementsNode` against the same walk — keyed by START
OFFSET, because two closures written on one line are two bodies and a line-keyed map answers the last of
them for both — so the three layers are re-run over its throw points and the status is read exactly where
it is written. Bounded to what the body itself writes: a closure at the argument, or one assignment behind
it, against descent's own depth budget and cycle guard. The one caller with no offset to ask with is the
handler tier, which locates a render callback from `ReflectionFunction`'s file+line
(`FileAnalyzer::callableAtLine()`, closures and arrow functions alike — an arrow function's one return is
its body expression in the scope `InArrowFunctionNode` is walked with); a line carrying two callbacks is
one reflection cannot tell apart, so it answers neither. A closure ROUTE's action is located the same way —
it arrives as `{closure}` with no class and the line reflection gives — and analysed like a method: its
returns, and its throws. For throws an arrow function needs one step more, since `InArrowFunctionNode`
carries no statement result and so no throw points: its body is one expression that can hold no `try`, so
each call and `throw` in it is read as the point it makes where no catch is around it
(`ThrowAnalyzer::pointOutsideTry()`, the grammar a guarded call is already read with) and sent through the
same layers. That holds for an arrow function handed to a callee as for one that is a route's action.

The call is not always there to carry the closure. Inside a `try` whose catch takes every class the callee
declares, PHPStan 2.2 drops the call's point and 2.3 keeps it typed `never` — and the closure runs either
way, its throws untouched by a catch aimed at the callee. So the closure hop also reads every call a `try`
guards that has no point of its own (`EnclosingCatches::guarded()`, off the body's statements), which
answers alike on both — and, like every hop, carries the catches around the call into the closure's body.

The closure runs where the CALLEE calls it, so the catches around that place are on its path too — a helper
that runs its work inside `try { $work(); } catch (\Exception $e) { report($e); }` hands its caller nothing
the work throws, and the hop used to apply only the caller's catches. `CalleeCatches` reads the callee's
declaration off the source with `EnclosingCatches`' grammar, finds every `$parameter(…)` the argument binds
(by position or by name) and takes the catches around each; the closure is read once per place, so a class
leaves if any one place lets it out — a retry from inside the catch, or a catch that rethrows its own
variable, which takes nothing. Where the places cannot all be named — the parameter is passed on, stored,
captured, reassigned, read by position or by `compact()`, or never called — only the caller's catches apply,
which is vague but true. The callee file joins the dependency set, since editing that catch changes what
the route publishes. Only the application's own callees are read, plus the framework functions whose
contract is to catch (`CalleeCatches::CATCHES_BY_CONTRACT`, `rescue()` alone — a fixture guard re-derives the
list from the installed framework's helper files): a package METHOD's catch may hand what it took to another
method that rethrows it (`Connection::transaction()`'s `handleTransactionException()`), which no source read
of the catch can see. The listed function's INSTALLED body is still what is read, so what its catch takes is
the version the application resolved rather than a constant written here.

The callee's OWN signature decides what is left to read after it, and it is a function of the version the
app resolved. `Connection::transaction()` returns `mixed` up to Laravel 12 and is generic over its callback
(`@param (\Closure(static): TReturn) $callback`, `@return TReturn`) from Laravel 13, so a closure that only
ever throws makes the whole call `never` and every statement after it dead code — PHPStan reports no throw
point for any of it, correctly, because the application really cannot reach it. Nothing in the analysis is
owed a change for that; what it means is that a FIXTURE counting this hop has to put the throw it counts
BEFORE the closure it is measuring against, or it counts one answer on Laravel 12 and nothing at all on
Laravel 13. `nestedClosureThrownStatus` is written that way and says so.

Only the APPLICATION's OWN files are read, and that is every source root the adapter primes — `app/` and a
modular `Modules\…` root alike — not the narrower descend scope `project_paths` bounds. PHPStan strips an
unprimed file's bodies, so a vendor subclass's `parent::__construct(409, …)` arrives as an empty statement
list and the read declines anyway — measured against Symfony's own `ConflictHttpException`, whose harvested
`__construct` has zero statements — while asking for it primes that file, grows the analysed set and
discards every walk the replay layer had recorded. That argument is about PRIMING, so it reaches vendor and
stops there: a primed root is already in the analysed set, its bodies intact, and reading one grows nothing.
Measured over one build of the fixture app's throw corpus when it held 58 (it holds 189 throw actions now,
and every one added since depends only on files those already did, but for the nine helper rows, the
seventeen reason-enum rows, the twenty-five assertion rows, the seventeen class rows and the four framework-parent, closure and
private-guard rows, not re-measured), the analysed-file count is the same whether the status reads are scoped to the
application or to the descend paths — so nothing recorded is discarded — and the wider scope costs one extra live file walk, for an exception class nothing else opened. (The
absolute counts this paragraph used to give were taken against a smaller corpus than the one above it, and
two adjacent paragraphs disagreeing about one corpus is what stops a reader trusting either.) Scoping these reads to the descend paths instead published a placeholder 500 for a
modular exception whose 409 was written in a file the build was already holding open, and recorded nothing
for a notice to be actionable about. **How far a walk may go and whose declaration this is are two
questions**: `project_paths` is the knob for the first and has no business answering the second. A folded
value outside `100..599` is refused for the same reason a missing one is (`HttpStatusCode`): it would become
a response key no consumer can read.

That decline is why the ADAPTER carries a table of the framework's `HttpException` subclasses
(`FrameworkExceptionTable`, held to the installed packages by `FrameworkHttpExceptionPinsTest`). The
status such a class pins is a fact about the class rather than about the throw site, so a lookup loses
nothing the fold would have found; without it, the engine's honest "nothing read this" reaches the
document as a 500 the server never sends. The engine still reports nothing for these — the edit that
would make the number readable is in `vendor/`, so nobody owns it — which is the ledger row
`UnplacedStatusReconciliationTest` keeps for `ConflictHttpException`.

Where nothing folds, the status is null — "an HTTP error whose status did not fold", which is neither the
500 that means "not an HTTP error at all" nor evidence of one. A class the build could not read is
therefore not automatically a Signal: `ThrowSignal` demotes a foreign declaration whose status nothing
could read, HttpException subclass or otherwise. Foreign there means a PACKAGE's, on the same reasoning: a
`@throws` the application wrote is it saying what it raises wherever in its own source that is, so the
demotion asks the prime scope too. Asking the descend scope made a modular guard's declared error vanish
from the document altogether — the worst of the three outcomes, since a placeholder at least tells the
consumer an error exists.

**One reading, so the two conditions cannot disagree.** A missing status is produced in exactly one
expression, `ThrowAnalyzer::unread()`: it files an `UnreadStatus` — which fold gave up, where the `throw` is
written, and whether the code the fold read is the application's own — and answers the null. That is the
invariant, and it holds of the ANALYSIS rather than of a type, because nothing else in the class evaluates
to a missing status. A null hint is exactly what the adapter keys at
`FrameworkExceptionTable::UNPLACED_STATUS`, so the condition that PUBLISHES that response and the condition
the build can REPORT on are one fact rather than two readers agreeing. They were two, and they disagreed:
the report was gated on the exception CLASS being declared in the project, which is not the file every fold
reads. `abort($status)` raises the framework's own `HttpException`, so a status chosen at run time published
the unplaced 500 and named nothing, while the expression that would not fold was a line of the application's
own code with the constant it wanted missing from it. The other half of the same rule is which SCOPE the
file is judged against: actionability asks whether the reader owns the file, so it is the prime scope, and a
notice suppressed because the code sits in `Modules/` rather than `app/` is one nobody asked to be spared.

**The reason is what happened at the site; actionability is the file the fold READ.** The two come from two
places on purpose. A `throw new HttpException($chosenAtRunTime)` written in a controller is the same defect
as `abort($chosen)` one line up — a Symfony class either way, an unfoldable expression on the author's own
line either way — so the class the exception happens to belong to may not decide whether anyone hears about
it. What the class decides is the case where nothing at the site could speak: a construction into a class
that forwards no status slot (Symfony's own `ConflictHttpException`, whose number is written in a `vendor/`
constructor PHPStan strips), a factory this build may not read, or a throw point presenting no construction
at all. There the fold really was reading the class's declarations, and `ForeignClass` — the one reason with
no remedy anyone owns — belongs to exactly that branch. Those firings are recorded and not reported.

`UnplacedStatusReconciliationTest` holds the two conditions against each other over the whole of the
fixture's throw corpus, in both directions: nothing published silently, and nothing reported that the
document does not publish. Its denominator is asserted rather than assumed — the actions are read off the
controllers rather than listed, BOTH controllers are swept so a modular action is in the population, and
the throws in neither column (one the document does not publish at all, one demoted to `internal`) are
counted and pinned, because a guard that cannot see a row is not covering it. Its hand-written ledger of the rows nobody can act on is itself checked — an entry is only
excusable while the application does not declare the class, read off the fixture's own autoload map — so a
row cannot be closed by pasting a sentence. Both directions are keyed on (action, class), which is the unit
the DOCUMENT has: the result is deduped on `(fqcn, httpStatusHint)`, so one class thrown at two lines with
neither status folding publishes ONE unplaced response and there is no per-site published fact to hold a
notice against — a per-site key would read the second of two correct notices as reporting something the
document does not carry. The test asserts that collapse rather than assuming it. The ledger's unit is the
class for the same reason: what it proves is a property of the class, which every throw site reaching it
inherits.

**The `inference.http-exception-status-unread` notice.** Where it fires is what earns it its place. The
firing population was measured against one real application's 47 `HttpException` subclasses: reading only
what a class pins on ITSELF left 10 unread, and 9 of those were the static-factory idiom — correct
idiomatic code with nothing for the author to change, which is the shape that trains a reader to ignore the
channel. That is the population the factory hop is written for. The construction read removes another part
of it, the class that defaults its status and is built with the argument left off. The class-agreement read
removes the last non-actionable part: a second application reported six classes named by the notice whose
authors had each written the status exactly once, in the class's only factory, and whose only fault was
being reached by a throw point that carried no construction — nothing they could have changed would have
helped, because the fold was never asked. The declaring-callee read removes the last of it, and it was the
largest: a callee's `@throws` made layer 1 take the declaration and stop, so an application documenting its
guards had every per-factory status replaced by the placeholder — correct code, three factories each naming
their own status, and a notice whose remedy was wrong in both clauses (pinning one status in a class that
has three would make the document lie, and "write the status at each `throw`" cannot be done through a
private constructor, which is the shape that makes named factories worth having). What remains is the part
an author CAN act on: a status chosen at run time, a construction behind an unreadable spread, a factory or
a guard that builds the class two ways. The notice is gated on the code the fold read being the
APPLICATION's — every primed source root, not the descend scope — because the remedy it names is an edit to
that code, and a reader owns a modular root as much as `app/`. Measured over the fixture's throw corpus,
both controllers: 15 unplaced statuses published, 14 reported, 1 silent (Symfony's own
`ConflictHttpException`, whose status is written in a `vendor/` constructor whose body PHPStan strips), and
**no reported firing that nobody can act on**. Three of the firings are `abort($chosen)`,
`abort_if($flag, $chosen)` and `throw new HttpException($chosen, …)` — the same defect at three spellings,
where the constant the notice asks for goes on the line it names — and one more is that third spelling
written in a modular root, which the scope fix stopped suppressing.

`UnstatedByClass` now names one population and one only: nothing on the way to the throw built the
exception — not the site, not a declaring callee — and the class agrees on no status of its own. A rethrow
of a class built two ways is the shape, pinned as `rethrownAgreementStatus`, and its remedy names the edit
that shape actually has: two responses sharing one exception class are two exception classes, or two
`#[Response(status: …)]` declarations. The reason had no member of that population left once the
declaring-callee read landed, which is why the fixture was written with it.

The sentence leaves the engine publishable, through the same `MessagePaths` relativiser every other message
this engine composes goes through: the site comes straight off the analyser as an absolute path, the
adapter scrubs again on the way into a fragment, and an engine is a contract another host can call.

The notice is where the CAUSE lives, because the provenance trail has nowhere to put it: a contribution
records a producer, a rung, a value and one source, so it cannot say which fold gave up. So the notice
names all three — exception, `throw` site, reason — and the site it names is the LAST frame of the
throw's own call chain. `docuccino:explain` prints the operation's diagnostics under its trail, which is
what joins the two halves on one screen.

What the trail CAN say, it now says, and both halves were missing. Its source names the EXCEPTION and
that same last frame (`ErrorResponsesExtension::throwSource()`) — it used to name the action and the
FIRST frame, so a reader was pointed at where the operation is rather than where its status came from,
and given no class at all. That is a dead end with a measured cost: one reader ran six experiments
against a class that was not the source of the status. And the response says whether its status was READ
or STOOD IN for (`ResponseDraft::STATUS_UNPLACED`, an `x-docuccino.facts` member), because a `500` is
three different facts wearing one number — a status the code states, an exception that is no HTTP error
and really renders 500, and a stand-in — and only the third is a placeholder. Without the member the
same reader's planned remedy was to suppress every 500, which would have erased correct ones with no
diagnostic objecting. `FrameworkExceptionTable::place()` answers the status and that flag in ONE
expression, so the key the document publishes and the account of why cannot come apart; the accumulation
onto the response is an `and` over every producer that reached the status
(`ResponseDraft::recordStatusPlacement()`), never a guarded field, because precedence keeps the first
writer at a tie and would make the answer a function of throw order.

The two shapes that end the trace — a `throw` inside a `catch`, and one in a private helper of a
collaborator, which is a hop past where descent goes — are written down for readers on the errors page
of the docs site rather than here, because the reader who needs them is the one looking at an endpoint
that published nothing.

Result model: `ThrownException{exceptionFqcn, httpStatusHint: ?int, callChain: list<Frame>,
confidence: certain|declared|likely, disposition: signal|assertion|internal|dropped,
isExactClass: bool = false}` —
vendor-declared 500-class exceptions are demoted to `internal`, project-declared kept.
**Exception identity = (fqcn, httpStatusHint)**: two aborts (403/404) are two responses;
never dedupe by fqcn alone. Where one identity is met twice the disposition that publishes most wins
before confidence does (`ThrowDisposition::rank()`): a class one site raises as an error and another as an
assertion is an error, whichever the walk met first. `isExactClass` says that what is thrown is the class itself:
a `throw new X`, or an `abort()` at a status the code writes. A `@throws`, a value of a declared type, or a status
that is unread or that only a docblock states (`@param 403 $code`) leaves it false, since a subclass may be
thrown, and one inexact site makes the identity inexact. The adapter then documents both answers, a subclass's and
the class's own, where a renderer tells them apart by `match ($e::class)`. The class's own only ADDS what was read,
one status with one body: where its arm is a choice of two or has no body, the first answer stands alone. An `instanceof` arm, an `if` or a second
callback for a subclass is not read that way yet: `$e instanceof NotFoundHttpException` before a default documents
only the default of an inexact `HttpException`. Engine stops at "exceptions + status hints"; response bodies
are the pipeline's ExceptionToResponse job. Known limitation (accepted): an incomplete
`@throws` docblock suppresses descent, hiding deeper exceptions — the docblock is trusted about WHICH
classes a call raises. It is not trusted about their statuses, which is a separate claim it never makes:
that read goes one hop past the declaration into the callee's own `throw` (`inDeclaringCallee()` above).

### An assertion is not a response

A throw with no status the application raises only where its own guarantees fail is an `assertion`
(`ThrowSignal`, `Assertions`): a class of PHP's `LogicException` family, which PHP defines as a defect in the
program, or a throw reached only past a failed type test — `instanceof`, an `is_*()` type function, a test
for `null` including `??`. No request a correctly wired application receives gets it, so it publishes no
`500`. The rule is about the CLASS and the PATH, never the form: the guards on the way to a throw are read by
the one walk a return's guards are (`ParameterUse::guardsTo()`, short circuits included), a `throw_if()` is
behind its own condition too (`GuardCondition::of()`), and what a helper or a handed closure throws is behind
every guard on the way to the call that reached it, which the analysis carries down. A `never` helper and a
`void` one therefore give one answer, and so do a literal `throw` and the `throw_unless()` spelling it.

The engine only FILES the throw; the adapter decides whether it is sent (`AssertedThrows`), because only the
adapter sees how the application renders it. An assertion rendered at the 500 a status-less exception falls
back to is no response; one the framework or the application renders at a status of its own — Laravel's
`AuthenticationException` at 401, an `InvalidArgumentException` an application's handler answers with 422 —
is, and stands. It is read and rolled back the way an ignored status is, and records no ignore match, so an
`#[IgnoreResponse(500)]` written for one is reported as dropping nothing.

Measured on a real application before it shipped (284 operations; 57 published a `500` before the readers
that reach `never` helpers and `throw_if()`, 110 after): 44 publish one now. Every one of the 66 removed is
an assertion of the two kinds above; two of them are reachable by a request — an `InvalidArgumentException`
a settings service throws for an out-of-range value, and a `null` check meaning "nothing published yet" —
which is the cost of reading the class and the guard rather than the request, and is why the errors page
tells the author to give such a throw a status. The rule adds no `500` of its own: the three operations
publishing one that did not before re-throw a caught database error behind a test of a value, which the
readers above made legible and a literal `throw $e` already published.

### 6c. How far descent goes, and what it says when it stops

The DESCEND scope defaults to every PSR-4 source root the application declares under `autoload`, not to
a fixed `['app']`. `app/` is one application shape's answer: a modular application maps its own
`Modules\…`/`Domain\…` roots, and a throw written a hop below a controller there reaches the document
only if descent may open the callee's file — layer 3 is the bare-`Throwable` path, so declining the hop
drops the throw point altogether and the document publishes NO response for an error the application
really raises. `autoload-dev` is deliberately out: a test root is not the API surface, so walking into it
can document nothing. It stays PRIMED, because a helper a test root declares still has to reflect
(`AnalysisScopes`, one reader with `Psr4Namespaces`).

**Measured before the default moved**, over one build of the fixture app's 115 actions across both throw
controllers and every modular controller, at `['app']` against the derived set:

| | `['app']` | stock derived (`app` + the two database roots) | full derived (+ `modules/`) |
| --- | --- | --- | --- |
| analysed files | 168 | 168 | 168 |
| live file walks | 62 | 62 | 68 |
| peak memory | 176.5 MB | 176.5 MB | 178.5 MB |
| throw signals published | 60 | 60 | 62 |
| actions with no throw at all | 25 | 25 | 22 |

So the common case is not merely unchanged, it is IDENTICAL: a stock Laravel skeleton maps `App\` plus
`Database\Factories\` and `Database\Seeders\`, and descending into the two database roots costs zero
walks, zero bytes of memory and changes no answer, because nothing an action calls is written there. The
whole cost of the change is the modular root: +6 live walks (+10%), +2 MB (+1.1%), no wall-time
difference outside noise (2.1–2.5s either way, both scopes). The benefit is a NUMBER rather than a
principle — 2 error responses that were missing from the document entirely, each with the 404 the
exception class pins rather than a placeholder 500, plus one more throw read and correctly demoted. And a
fully warm build pays none of it: `LazyTypeEngine` is never built when every fragment hits, which
`LazyEngineBuildTest` asserts as `warmBuilds === 0`.

The application's PSR-4 map is therefore a fragment-cache key input (`BuildFingerprint`), and it is the
one input `composer.lock` cannot stand in for: composer's content hash does not cover `autoload`, so
mapping a new root and running `dump-autoload` moves no locked byte while moving both scopes.

**Where a narrowing costs something, the build says so.** `applyDescent` hands every declined callee to
`SkippedDescents::record()`, which keeps the ones the DECLARED scope would have opened — the scope
descent runs with when nothing narrows it, which the adapter passes alongside `descendPaths`
(`TypeEngineBuilder::build(declaredPaths:)`) — and publishes one `inference.descend-scope-narrowed` info
per callee and call site. That yardstick, and not "is this the application's own file", is what makes
every firing actionable: the wider question also holds the roots descent declines BY DESIGN, so an
`autoload-dev` callee would fire it on a build nobody configured and ask the reader to undo a decision
they never made. Removing the setting really does reach every file this names. Sized on the fixture
corpus with descent pinned back to `app/`: **7 firings, 7 where the reader can act, 0 where they cannot** —
and 0 firings at the derived default, which is the number that matters, because a notice an ordinary build
prints is a channel nobody reads. Of the 7, widening recovers 3 throw reads and 2 published responses; the
other 4 callees turn out to raise nothing publishable, which is why the sentence stays in the conditional
("an error response behind that call would be missing") rather than claiming a loss it cannot prove. The
depth bound is checked BEFORE the scope gate, so a hop descent would have stopped at anyway records
nothing. The Tracer's own declines (QB trace, inline rules) are NOT reported: that population is every
unresolvable call on any non-descend file, which would drown the channel.

The population the notice exists for is an install that wrote `project_paths` itself. The shipped
`docuccino.yaml` used to write `project_paths: ['app']` LIVE, so every application that ran
`docuccino:install` has it pinned and a code-default change reaches none of them; the key now ships
commented out, and commenting a template out does not edit anybody's file.

## 7. Bundled PHPStan extensions (BC-stable APIs)

- `ResponseJsonReturnTypeExtension` on `Illuminate\Contracts\Routing\ResponseFactory::json`
  + `JsonResponse<TPayload>` stub → payload ConstantArrayType survives to return harvest
  (proven in Spike A).
- Encoding options handed beside the data (`json($data, 200, [], JSON_FORCE_OBJECT)`, `new JsonResponse(…)`,
  a subclass's parent) are read by `EncodedData`, for the extension and the refiner alike: every array in the
  body is an object. What a class's object holds is not in sight there, so it stands as typed.
- `ResponseFactoryFacadeReturnTypeExtension` on `Illuminate\Support\Facades\Facade`: a facade whose root
  is a response factory (`Response::json()`) is typed as the same call on that root. `FacadeCall` builds that
  call — the root `getFacadeRoot()` resolves in the booted app, as Larastan reads a facade, on a `TypeExpr`
  receiver — and the refiner's factory readers (`MadeResponseCall`, the status and body reads) take it too,
  so a facade call's status binds at a helper's call site as the factory's does.
- `ValidatorMessageBagReturnTypeExtension` on the validator's contract: `getMessageBag()` is typed as the bag
  `errors()` names, the framework's own, where the contract gives it only the bag's contract, whose readers are
  bare arrays. The bag's contract is not stubbed: a stub would speak for an application's own bag too.
- `Data::from/collect` precision; `Resource::collection` → `AnonymousResourceCollection<T>`
  (threading the inner resource type through anonymous collections needs a dedicated
  extension — flagged by Spike A as not-free; Phase 4).
- User's own PHPStan extensions improve their docs with zero Docuccino-specific API — headline
  feature, and the one sanctioned way to teach the analysis about a project's own code (which is
  why §6's registry stays internal). The wiring, end to end:
  `engine.config` (a path relative to the app base path) → `EngineConfigFile::path()` →
  the core `TypeEngineBuilder::build(configFile:)` seam → `RuntimeConfig::$userNeon` → an extra
  entry under `includes:` in the generated neon, after Larastan's. So the file is a normal PHPStan
  config: whatever it registers (dynamic return-type extensions, stub files, parameters) is in play
  for every question the engine answers, and a project usually just points the key at the
  `phpstan.neon` it already has.
  Two consequences the wiring owes: the file's CONTENT joins `BuildFingerprint`, since an edited
  extension changes inferred types with no analysed file moving; and a configured path that names
  no file is skipped by the engine and reported by the adapter as one
  `config.engine-config-missing` warning — the build is honest without it, just vaguer than
  configured, so it degrades rather than failing.

## 8. Determinism

PHPStan's own result cache is CLI-rule-oriented — unusable; we point its temp dirs into our cache
dir and leave it at that. Every engine result is canonically serialized (canonical member ordering
everywhere, no absolute paths in payloads), which is what makes the adapter's fragment cache sound.
CI invariant: cold-vs-warm byte-diff.

**Removed: the engine's own result cache.** A filesystem cache of serialized `ActionAnalysis` per
`ActionRef` and `ClassMetadata` per `ClassRef` — keyed on sha256(engine ver ‖ phpstan ver ‖
larastan ver ‖ generated neon hash ‖ composer.lock hash ‖ action file hash ‖ each descended-file
hash) — was built and never wired in. Its one benefit over the adapter's fragment cache was
surviving a tool upgrade, and that collapsed once the fragment cache's `BuildFingerprint` also
folded the app's `composer.lock` hash: a `composer update` now invalidates both, together. What
survives is narrow — a config edit (or a route rename, which `RouteDescriptor::cacheSignature()`
folds in) drops fragments whose analyses are still valid — but the container boot and the
uncacheable `trace()` calls (live nodes, stateful visitor; the majority of engine calls) are paid
either way, so the win is a fraction of one build for the price of a second on-disk cache with its
own invalidation rules sitting beside the one we do trust. Git history holds it if that changes.

## 9. Risks

| Risk | Mitigation |
|---|---|
| PHPStan internal churn | tested-minor allowlist; adapter-per-minor; CI matrix lowest+highest patch |
| Larastan can't boot user app (env issues) | fatal diagnostic + NullTypeEngine fallback; document a docuccino env |
| Memory growth | scoped entry set; file budget; `engine.memory_limit` + the out-of-memory notice |
| Dynamic chains defeat constant tracking | UnknownT(reason) + diagnostic at exact expression; attribute escape hatch |
| Throw-point noise | drop any-throwable; registry + @throws + bounded project-only descent |
| Determinism regressions | canonical serialization + the two CI diff tests |
| php-parser skew (host on 4.x) | hard require ^5 (composer surfaces at install) |
