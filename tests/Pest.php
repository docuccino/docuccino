<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use Composer\InstalledVersions;
use Composer\Semver\VersionParser;
use Docuccino\Core\Canonical\Canonicalizer;
use Docuccino\Core\Contract\CheckResult;
use Docuccino\Core\Contract\ContractChecker;
use Docuccino\Core\Contract\ContractIndex;
use Docuccino\Core\Contract\ContractOperation;
use Docuccino\Core\Contract\ContractParameter;
use Docuccino\Core\Contract\Exchange;
use Docuccino\Core\Contract\Outcome;
use Docuccino\Core\Diagnostics\Diagnostic;
use Docuccino\Core\Diagnostics\DiagnosticCollector;
use Docuccino\Core\Diff\SchemaComparator;
use Docuccino\Core\Document\BlankAsNull;
use Docuccino\Core\Document\Operation;
use Docuccino\Core\Document\Parameter;
use Docuccino\Core\Document\UirDocument;
use Docuccino\Core\Draft\OperationDraft;
use Docuccino\Core\Draft\SchemaDraft;
use Docuccino\Core\Draft\SchemaKeywords;
use Docuccino\Core\Draft\SchemaNotes;
use Docuccino\Core\Emit\UirEmitter;
use Docuccino\Core\Extensions\BuiltIn\DefaultTypeMappers;
use Docuccino\Core\Extensions\Context\AttributeSet;
use Docuccino\Core\Extensions\Context\DocumentConfig;
use Docuccino\Core\Extensions\Context\DocumentContext;
use Docuccino\Core\Extensions\Context\RepresentationPolicy;
use Docuccino\Core\Extensions\Context\RouteContext;
use Docuccino\Core\Extensions\Context\RouteDescriptor;
use Docuccino\Core\Extensions\Contracts\DocumentTransformer;
use Docuccino\Core\Extensions\Contracts\OperationExtension;
use Docuccino\Core\Extensions\Contracts\OperationPhase;
use Docuccino\Core\Extensions\Document\UirDocumentDraft;
use Docuccino\Core\Extensions\ResolvedExtensions;
use Docuccino\Core\Extensions\Schema\ComponentRegistry;
use Docuccino\Core\Extensions\Schema\SchemaConverter;
use Docuccino\Core\Extensions\Validation\DefaultValidationRulesToSchema;
use Docuccino\Core\Extensions\Validation\RuleSet;
use Docuccino\Core\Extensions\Validation\TaggedVariants;
use Docuccino\Core\Extensions\Validation\ValidationRule;
use Docuccino\Core\Facts\FactsBundle;
use Docuccino\Core\Inference\ActionAnalysis;
use Docuccino\Core\Inference\ActionRef;
use Docuccino\Core\Inference\CallableRef;
use Docuccino\Core\Inference\ClassMetadata;
use Docuccino\Core\Inference\ClassRef;
use Docuccino\Core\Inference\ConstValue;
use Docuccino\Core\Inference\DType\ArrayShapeField;
use Docuccino\Core\Inference\DType\ArrayShapeT;
use Docuccino\Core\Inference\DType\ClassT;
use Docuccino\Core\Inference\DType\DType;
use Docuccino\Core\Inference\DType\ListT;
use Docuccino\Core\Inference\DType\LiteralT;
use Docuccino\Core\Inference\DType\ScalarT;
use Docuccino\Core\Inference\DType\UnknownT;
use Docuccino\Core\Inference\NullTypeEngine;
use Docuccino\Core\Inference\PropertyMetadata;
use Docuccino\Core\Inference\ReturnSite;
use Docuccino\Core\Inference\SourceLocation;
use Docuccino\Core\Inference\TraceReport;
use Docuccino\Core\Inference\TraceVisitor;
use Docuccino\Core\Inference\TypeEngine;
use Docuccino\Core\Packs\PackMiddleware;
use Docuccino\Core\Patch\Contribution;
use Docuccino\Core\Pipeline\Assembler;
use Docuccino\Core\Pipeline\BuildWorkers;
use Docuccino\Core\Pipeline\FragmentCache;
use Docuccino\Core\Pipeline\GenerationResult;
use Docuccino\Core\Pipeline\OperationFragment;
use Docuccino\Core\Reader\DocumentReader;
use Docuccino\Core\Reader\SourcePosition;
use Docuccino\Core\Support\ConfiguredFlag;
use Docuccino\Core\Support\Fqcn;
use Docuccino\Core\Support\Hydrate;
use Docuccino\Core\Support\JsonValue;
use Docuccino\Core\Tests\Support\StubTypeEngine;
use Docuccino\Core\TypeGrammar\TypeStringParser;
use Docuccino\Inference\PhpStan\Metadata\ClassMetadataFactory;
use Docuccino\Inference\PhpStan\Tests\Support\FixtureEdit;
use Docuccino\Inference\PhpStan\Tests\Support\FixtureRunner;
use Docuccino\Laravel\Commands\WatchCommand;
use Docuccino\Laravel\Config\ConfigSplit;
use Docuccino\Laravel\Config\DeclaredSettings;
use Docuccino\Laravel\Config\DocumentConfigFactory;
use Docuccino\Laravel\Config\ViewerConfig;
use Docuccino\Laravel\Extensions\AttributeParametersExtension;
use Docuccino\Laravel\Extensions\EnumerableTypeToSchema;
use Docuccino\Laravel\Integrations\ApiResources\JsonResourceSchema;
use Docuccino\Laravel\Integrations\Eloquent\ModelSchema;
use Docuccino\Laravel\Integrations\InferredHandler\HandlerReflector;
use Docuccino\Laravel\Integrations\InferredHandler\ReceivedException;
use Docuccino\Laravel\Integrations\QueryBuilder\ListValueDescriber;
use Docuccino\Laravel\Integrations\QueryBuilder\ListValueProse;
use Docuccino\Laravel\Integrations\QueryBuilder\QueryBuilderConfig;
use Docuccino\Laravel\Integrations\QueryBuilder\QueryBuilderFacts;
use Docuccino\Laravel\Integrations\QueryBuilder\QueryBuilderParameters;
use Docuccino\Laravel\Integrations\SpatieData\DataSchema;
use Docuccino\Laravel\Integrations\SpatieData\WrapResolver;
use Docuccino\Laravel\Integrations\Support\RuleParsing;
use Docuccino\Laravel\Integrations\Validation\BlankString;
use Docuccino\Laravel\Integrations\Validation\NotInElements;
use Docuccino\Laravel\Integrations\Validation\RuleOrdering;
use Docuccino\Laravel\Integrations\Validation\RuleSetNormalizer;
use Docuccino\Laravel\Integrations\Validation\TaggedRules;
use Docuccino\Laravel\Integrations\Validation\ValidationIntegration;
use Docuccino\Laravel\Pipeline\DocumentGenerator;
use Docuccino\Laravel\Registry\DefaultExtensions;
use Docuccino\Laravel\Registry\ExtensionRegistry;
use Docuccino\Laravel\Routing\LaravelRouteResolver;
use Docuccino\Laravel\Testing\ApiContract;
use Docuccino\Laravel\Tests\Fixtures\ApiResources\MultiShapeResource;
use Docuccino\Laravel\Tests\Fixtures\Authorization\Member;
use Docuccino\Laravel\Tests\Fixtures\Eloquent\Almanac;
use Docuccino\Laravel\Tests\Fixtures\ExcludedFields\StorePaymentRequest;
use Docuccino\Laravel\Tests\Fixtures\SpatieData\AuthorData;
use Docuccino\Laravel\Tests\Fixtures\SpatieData\AuthorPageData;
use Docuccino\Laravel\Tests\Fixtures\SpatieData\NestedWrapItemData;
use Docuccino\Laravel\Tests\Fixtures\SpatieData\PageController;
use Docuccino\Laravel\Tests\Fixtures\SpatieData\PageMetaData;
use Docuccino\Laravel\Tests\Support\BuildSettings;
use Docuccino\Laravel\Tests\Support\BundledBuild;
use Docuccino\Laravel\Tests\Support\BundledTypes;
use Docuccino\Laravel\Tests\Support\CountingTypeEngine;
use Docuccino\Laravel\Tests\Support\FragmentCacheDirs;
use Docuccino\Laravel\Tests\Support\RulesTraceScript;
use Docuccino\Laravel\Tests\Support\ScriptedBuildRunner;
use Docuccino\Laravel\Tests\Support\WorkbenchEngine;
use Docuccino\Laravel\Tests\TestCase;
use Docuccino\Laravel\Watch\BuildRunner;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel as HttpKernelContract;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\ApplicationBuilder;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\MiddlewareNameResolver;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationRuleParser;
use Opis\JsonSchema\Resolvers\SchemaResolver;
use Opis\JsonSchema\Uri;
use Opis\JsonSchema\ValidationResult;
use Opis\JsonSchema\Validator;
use PhpParser\Node;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\FindingVisitor;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionServiceProvider;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use Workbench\App\Http\Requests\SearchFormsRequest;
use Workbench\App\Http\Requests\StoreVersionedFormRequest;

/*
 * Monorepo Pest bootstrap. Test files live alongside their package
 * (php/<pkg>/tests); this root file binds Pest's test case to them and exposes
 * shared fixture helpers.
 */

uses()->in(dirname(__DIR__).'/php/core/tests');
uses(TestCase::class)->in(dirname(__DIR__).'/php/laravel/tests');

// What one test makes loadable must not outlive it in the worker.
uses()->afterEach(function (): void {
    forgetFixtureAppClasses();
})->in(
    dirname(__DIR__).'/php/core/tests',
    dirname(__DIR__).'/php/inference-phpstan/tests',
    dirname(__DIR__).'/php/attributes/tests',
    dirname(__DIR__).'/php/laravel/tests',
    dirname(__DIR__).'/tests/tools',
);

/**
 * Bind the deterministic workbench stub {@see TypeEngine} the Laravel feature tests build against.
 */
function bindStubEngine(): void
{
    app()->instance(TypeEngine::class, WorkbenchEngine::make());
}

/**
 * Set one build setting, addressed the way `docuccino.yaml` nests it — `documents.default.info.title`,
 * `lint.tags.enabled`, `cache.enabled`.
 *
 * The one way a test configures a build. The setting becomes YAML text and goes through the reader
 * the product uses — {@see BuildSettings} states why that seam and not a parsed array, and what
 * scans the other way in.
 */
function setBuild(string $path, mixed $value): void
{
    BuildSettings::set($path, $value);
}

/**
 * Replace the whole `documents` bag, for a suite that declares its own documents rather than changing
 * one setting of the shipped `default`.
 *
 * @param  array<string, mixed>  $documents
 */
function setDocuments(array $documents): void
{
    BuildSettings::documents($documents);
}

/**
 * One document's build settings as they stand, for a test that reads the bag rather than writing it.
 *
 * @return array<string, mixed>
 */
function documentSettings(string $key = 'default'): array
{
    return BuildSettings::document($key);
}

/**
 * Build one workbench document, optionally mutating its raw config first. The one shared build helper
 * the Laravel feature tests use, so none of them re-rolls the config → generator wiring or reaches for
 * a peer test's file-level function. `$key` names the document; a suite declaring its own `documents`
 * bag — several versions of one API, an admin document beside the default — passes the one it wants.
 *
 * The bag comes off the bound `BuildConfig`, so it is the one a build hands the factory, refusals
 * and all. `$mutateConfig` edits it after that read rather than instead of it — for a shape a test
 * wants that no YAML has to carry — so a test whose subject is the SETTING sets it with
 * {@see setBuild()} and gets the reader's answer.
 *
 * @param  callable(array<string, mixed>): array<string, mixed>|null  $mutateConfig
 */
function generateDocument(?callable $mutateConfig = null, string $key = 'default'): GenerationResult
{
    $raw = documentSettings($key);
    if ($mutateConfig !== null) {
        $raw = $mutateConfig($raw);
    }

    $config = app(DocumentConfigFactory::class)->make($key, $raw);

    return app(DocumentGenerator::class)->generate($config, app(TypeEngine::class), assembling: BundledTypes::assembling());
}

/**
 * A {@see TypeEngine} that answers as an empty {@see StubTypeEngine} does and remembers, at every question a
 * route asks it, whether the cycle collector was running.
 */
function collectorObservingEngine(): object
{
    return new class implements TypeEngine
    {
        /** @var list<bool> */
        public array $collecting = [];

        private readonly StubTypeEngine $answers;

        public function __construct()
        {
            $this->answers = new StubTypeEngine;
        }

        public function analyzeAction(ActionRef $action): ActionAnalysis
        {
            $this->collecting[] = gc_enabled();

            return $this->answers->analyzeAction($action);
        }

        public function analyzeCallable(CallableRef $callable): ActionAnalysis
        {
            $this->collecting[] = gc_enabled();

            return $this->answers->analyzeCallable($callable);
        }

        public function classMetadata(ClassRef $class): ClassMetadata
        {
            $this->collecting[] = gc_enabled();

            return $this->answers->classMetadata($class);
        }

        public function trace(ActionRef $action, TraceVisitor $visitor): TraceReport
        {
            $this->collecting[] = gc_enabled();

            return $this->answers->trace($action, $visitor);
        }
    };
}

/**
 * A directory of this process's own under the system temp directory, for a suite to build into. Named for
 * the process as well, so {@see removeTemporaryDirectory()} can only ever take away its own caller's.
 */
function temporaryDirectory(string $slug): string
{
    $directory = sys_get_temp_dir().'/docuccino-'.$slug.'-'.getmypid().'-'.bin2hex(random_bytes(6));
    mkdir($directory, 0700);

    return $directory;
}

/**
 * Remove a {@see temporaryDirectory()} and everything under it, and refuse anything else. A path a suite
 * never got to assign reads as '', whose glob is `/*`, and a sweep pointed at the wrong root is an incident
 * rather than a failure — so only a docuccino directory of this process's own, directly under the temp
 * directory, is taken. `is_link()` is asked before `is_dir()`, which answers true for a link to one.
 */
function removeTemporaryDirectory(?string $directory): void
{
    $own = sys_get_temp_dir().'/docuccino-';

    if ($directory === null
        || ! str_starts_with($directory, $own)
        || ! str_contains($directory, '-'.getmypid().'-')
        || str_contains(substr($directory, strlen($own)), '/')
        || is_link($directory)
        || ! is_dir($directory)) {
        return;
    }

    $remove = static function (string $path) use (&$remove): void {
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $child = $path.'/'.$entry;
            is_dir($child) && ! is_link($child) ? $remove($child) : @unlink($child);
        }

        @rmdir($path);
    };

    $remove($directory);
}

/**
 * Run `$body` — PHP, with no opening tag — in a process of its own, with this repository's autoloader loaded
 * and the process leading a session of its own, so the timeout takes down whatever it forked as well. Hands
 * back its exit code (null when it had to be killed) and everything it printed. `$meanwhile` is handed the
 * process id on every poll until it answers true, and `$settle` is how long what the process forked may take
 * to end by itself once it has gone (`settled` says whether it did) before it is killed. A process limit is
 * the body's to set (`posix_setrlimit()`), since a shell's `ulimit` flags differ from one `sh` to another.
 *
 * @param  list<string>  $arguments  what the body reads from `$argv`, from index 1
 * @param  array<string, string>  $ini
 * @param  (Closure(int): bool)|null  $meanwhile
 * @return array{exit: int|null, output: string, settled: bool}
 */
function runPhp(string $body, array $arguments = [], array $ini = [], float $timeout = 30.0, ?Closure $meanwhile = null, float $settle = 0.0): array
{
    $autoload = dirname((string) (new ReflectionClass(ClassLoader::class))->getFileName(), 2).'/autoload.php';
    $script = sys_get_temp_dir().'/docuccino-script-'.getmypid().'-'.bin2hex(random_bytes(6)).'.php';
    file_put_contents($script, "<?php\n\nposix_setsid();\nrequire ".var_export($autoload, true).";\n\n".$body);

    $php = [PHP_BINARY];
    foreach ($ini as $name => $value) {
        $php[] = '-d';
        $php[] = $name.'='.$value;
    }

    $command = [...$php, $script, ...$arguments];

    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    expect($process)->not->toBeFalse();

    $pid = (int) proc_get_status($process)['pid'];
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $output = '';
    $deadline = microtime(true) + $timeout;
    $exit = null;
    $called = false;

    while (true) {
        $output .= (string) stream_get_contents($pipes[1]).(string) stream_get_contents($pipes[2]);
        $status = proc_get_status($process);

        if (! $status['running']) {
            $exit = $status['exitcode'];
            break;
        }

        if ($meanwhile !== null && ! $called) {
            $called = $meanwhile($pid) === true;
        }

        if (microtime(true) > $deadline) {
            posix_kill(-$pid, SIGKILL);
            break;
        }

        usleep(20000);
    }

    $until = microtime(true) + $settle;
    while (posix_kill(-$pid, 0) && microtime(true) < $until) {
        usleep(20000);
    }
    $settled = ! posix_kill(-$pid, 0);

    // Whatever the script forked goes with it, finished or not: a worker left running would outlive the test.
    posix_kill(-$pid, SIGKILL);
    $output .= (string) stream_get_contents($pipes[1]).(string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    @unlink($script);

    return ['exit' => $exit, 'output' => $output, 'settled' => $settled];
}

/**
 * PHP for a {@see runPhp()} body that leaves the engine's compiler arena with no room for one more function's
 * first call, which is where PHP puts that function's run-time cache. A first call made after that, once the
 * heap has run out, has to grow the arena and cannot. Running out of memory alone leaves that to chance: how
 * full the arena is depends on everything the process did before. Prints `arena: <growths>`, so a test can
 * tell that the fill found the arena's edge rather than passing for want of it.
 */
function fillingTheArena(): string
{
    return <<<'PHP'
        $fills = 40000;
        $code = '';
        for ($i = 0; $i < $fills; $i++) {
            $code .= "function docuccino_fill_{$i}(\$a) { return abs(\$a); }\n";
        }

        eval($code);
        unset($code);

        // Each call is a first call taking the same few bytes, so the calls between two growths fill one block,
        // and that many less one after a third growth leave it short of room for another.
        $calls = 0;
        $grows = static function () use (&$calls): bool {
            $fill = 'docuccino_fill_'.$calls++;
            $before = memory_get_usage();
            $fill(1);

            return memory_get_usage() - $before >= 16384;
        };

        $growths = [];
        while ($calls < $fills && count($growths) < 3) {
            if ($grows()) {
                $growths[] = $calls;
            }
        }

        if (count($growths) === 3) {
            for ($i = 1; $i < $growths[2] - $growths[1] && $calls < $fills; $i++) {
                $grows();
            }
        }

        echo "\narena: ".count($growths)."\n";
        PHP;
}

/**
 * A {@see TypeEngine} answering as `$inner` does that counts every question asked of it in the process that
 * made it. With `$deaths` set, the first forked copy of that process to ask a second question kills itself
 * there, leaving a file in `$deaths` to say so — how a test stands a worker dying with work half done.
 */
function countingEngine(TypeEngine $inner, ?string $deaths = null): object
{
    return new class($inner, $deaths) implements TypeEngine
    {
        public int $asked = 0;

        private int $askedHere = 0;

        private readonly int $parent;

        public function __construct(private readonly TypeEngine $inner, private readonly ?string $deaths)
        {
            $this->parent = (int) getmypid();
        }

        public function analyzeAction(ActionRef $action): ActionAnalysis
        {
            $this->ask();

            return $this->inner->analyzeAction($action);
        }

        public function analyzeCallable(CallableRef $callable): ActionAnalysis
        {
            $this->ask();

            return $this->inner->analyzeCallable($callable);
        }

        public function classMetadata(ClassRef $class): ClassMetadata
        {
            $this->ask();

            return $this->inner->classMetadata($class);
        }

        public function trace(ActionRef $action, TraceVisitor $visitor): TraceReport
        {
            $this->ask();

            return $this->inner->trace($action, $visitor);
        }

        private function ask(): void
        {
            if ((int) getmypid() === $this->parent) {
                $this->asked++;

                return;
            }

            if ($this->deaths !== null && ++$this->askedHere === 2) {
                $claim = @fopen($this->deaths.'/died', 'x');
                if ($claim !== false) {
                    fclose($claim);
                    posix_kill(posix_getpid(), SIGKILL);
                }
            }
        }
    };
}

/**
 * The `default` document with `$mapper` configured under `tags.mapper` — a class-string, or any string
 * the container resolves a tag mapper from.
 */
function generateDocumentWithTagMapper(string $mapper): GenerationResult
{
    return generateDocument(static function (array $raw) use ($mapper): array {
        $raw['tags']['mapper'] = $mapper;

        return $raw;
    });
}

/**
 * The `default` document reading committed example recordings out of `$dir` — for a suite whose only
 * variable is something else entirely, such as the leakage bag that decides whether a recording
 * publishes at all.
 */
function generateDocumentWithRecordings(string $dir): GenerationResult
{
    return generateDocument(static function (array $raw) use ($dir): array {
        $raw['examples'] = ['recordings' => $dir];

        return $raw;
    });
}

/**
 * The full round-trip the feature suites lean on: bind the deterministic stub engine, generate the
 * `default` document (optionally mutating its raw config), and return the emitted array — so no suite
 * re-rolls the bindStubEngine + generate + toArray wiring.
 *
 * @param  callable(array<string, mixed>): array<string, mixed>|null  $mutateConfig
 * @return array<string, mixed>
 */
function stubDocumentArray(?callable $mutateConfig = null): array
{
    bindStubEngine();

    return generateDocument($mutateConfig)->document->toArray();
}

/**
 * The middleware the route resolver hands on for every registered route under `$uriPrefix`, against
 * what the framework's own `Router::gatherRouteMiddleware()` keeps for the same route. The mirror is
 * only worth what it is compared to, so both sides are read back through the framework's OWN resolver —
 * the comparison is in its vocabulary rather than in one of ours — and as a set of class identities,
 * since a leading `\` names the same class and a short form and its class are one middleware.
 *
 * Fails when fewer than `$atLeast` routes were compared: a scan that stopped seeing its routes has to
 * fail rather than pass.
 */
function assertMiddlewareAgreesWithRouter(string $uriPrefix, int $atLeast): void
{
    /** @var Router $router */
    $router = app('router');
    $aliases = $router->getMiddleware();
    $groups = $router->getMiddlewareGroups();

    /**
     * @param  array<array-key, mixed>  $names
     * @return list<string>
     */
    $identities = static function (array $names) use ($aliases, $groups): array {
        $out = [];
        foreach ($names as $name) {
            if (! is_string($name)) {
                continue;
            }

            foreach ((array) MiddlewareNameResolver::resolve($name, $aliases, $groups) as $resolved) {
                if (is_string($resolved)) {
                    $out[] = ltrim($resolved, '\\');
                }
            }
        }
        sort($out);

        return array_values(array_unique($out));
    };

    $document = app(DocumentConfigFactory::class)->make('default', documentSettings());

    $ours = [];
    foreach (app(LaravelRouteResolver::class)->resolve($document) as $descriptor) {
        $ours[$descriptor->uri] = $descriptor->middleware;
    }

    $compared = 0;
    foreach ($router->getRoutes() as $route) {
        $uri = '/'.ltrim($route->uri(), '/');
        if (! str_starts_with($uri, $uriPrefix) || ! array_key_exists($uri, $ours)) {
            continue;
        }

        $compared++;
        expect($identities($ours[$uri]))->toBe($identities($router->gatherRouteMiddleware($route)), $uri);
    }

    expect($compared)->toBeGreaterThanOrEqual($atLeast);
}

/**
 * Rebuild the application the way a documentation build finds it: the HTTP kernel bound and never
 * constructed, so the router holds NEITHER the alias map nor the middleware groups.
 * `Illuminate\Foundation\Http\Kernel::__construct()` is what calls `syncMiddlewareToRouter()`, and a
 * console process resolves no HTTP kernel — while testbench's own boot resolves one before the first
 * test runs, which is why every other suite here reads a fully synced router.
 *
 * That is not an under-covered population, it is an unrepresented one: no route added to the standard
 * harness reaches it, because the standard harness is already synced. Suites that mean to describe what
 * the product publishes for a route INHERITING middleware start here.
 *
 * The premise is asserted rather than assumed, against the state measured on a real provisioned
 * application booted through its console kernel — HTTP kernel bound but unresolved, application
 * bootstrapped, no aliases, no groups, every route present. A harness that quietly stopped reproducing
 * that would let everything built on it pass for the wrong reason.
 *
 * Routes and middleware registrations belong AFTER this call: it replaces the container, so anything
 * written to the previous router is gone with it.
 */
function refreshWithoutHttpKernel(): void
{
    test()->refreshApplication();

    /** @var Router $router */
    $router = app('router');

    expect(app()->bound(HttpKernelContract::class))->toBeTrue()
        ->and(app()->resolved(HttpKernelContract::class))->toBeFalse()
        ->and(app()->hasBeenBootstrapped())->toBeTrue()
        ->and($router->getMiddleware())->toBe([])
        ->and($router->getMiddlewareGroups())->toBe([])
        ->and(count($router->getRoutes()))->toBeGreaterThan(0);
}

/**
 * Register a middleware group the way an application's own `bootstrap/app.php` registers one: as a
 * group on the `Illuminate\Foundation\Configuration\Middleware` object the framework applies when the
 * HTTP kernel resolves ({@see ApplicationBuilder::withMiddleware()}).
 *
 * Writing it straight onto the router with `middlewareGroup()` would put it there without any kernel,
 * which is the one thing a suite standing in this population must not do — the group's absence from an
 * unsynced router is the whole fact under test.
 *
 * @param  list<string>  $middleware
 */
function registerAppMiddlewareGroup(string $name, array $middleware): void
{
    app()->afterResolving(
        HttpKernelContract::class,
        static function (HttpKernel $kernel) use ($name, $middleware): void {
            $configuration = new Middleware;
            $configuration->group($name, $middleware);

            $kernel->setMiddlewareGroups($configuration->getMiddlewareGroups());
        },
    );
}

/**
 * Register middleware aliases the way an application's own `bootstrap/app.php` does — on the
 * `Middleware` configuration object applied when the HTTP kernel resolves, laid over the framework's
 * defaults. The same population {@see registerAppMiddlewareGroup()} stands in for, for the alias map.
 *
 * @param  array<string, string>  $aliases
 */
function registerAppMiddlewareAliases(array $aliases): void
{
    app()->afterResolving(
        HttpKernelContract::class,
        static function (HttpKernel $kernel) use ($aliases): void {
            $configuration = new Middleware;
            $configuration->alias($aliases);

            $kernel->setMiddlewareAliases($configuration->getMiddlewareAliases());
        },
    );
}

/**
 * spatie/laravel-permission booted as an application boots it, its tables created by the package's own
 * migration in an in-memory database, and a signed-in member holding the `writer` role and the `archive`
 * permission. Every test that asks spatie's middleware about this member names something else, so the
 * member is one who lacks what the route names: not a guest, and not a user the check cannot read.
 */
function bootPermissionTables(): Member
{
    config()->set('database.default', 'permission');
    config()->set('database.connections.permission', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    // The application's user provider names its model, which is how spatie finds the guard a role is for.
    config()->set('auth.providers.users.model', Member::class);
    app()->register(PermissionServiceProvider::class);

    $package = dirname((string) (new ReflectionClass(PermissionServiceProvider::class))->getFileName(), 2);
    /** @var Migration $migration */
    $migration = require $package.'/database/migrations/create_permission_tables.php.stub';
    $migration->up();

    $member = (new Member)->forceFill(['id' => 1]);
    $member->exists = true;
    $member->assignRole(Role::create(['name' => 'writer', 'guard_name' => 'web']));
    $member->givePermissionTo(Permission::create(['name' => 'archive', 'guard_name' => 'web']));

    return $member;
}

/**
 * `[the GET /api/forms responses, the whole document, the diagnostics it raised, the whole result]` for
 * one stubbed action return type. The framework-response suites pin a status, a header and — above all
 * — an ABSENT component, so they need the whole response rather than one schema, and the whole document
 * rather than one bucket ({@see typeSchemas()} tells a hoisted type from a shared error shape by where
 * the document uses it).
 *
 * @param  array<string, ClassMetadata>  $classes  what the engine answers `classMetadata()` with, by FQCN
 * @param  ?callable(TraceVisitor): void  $trace  a scripted walk over the action, for the suites whose
 *                                                fact lives at the CALL that built the response rather
 *                                                than in its type
 * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: list<Diagnostic>, 3: GenerationResult}
 */
function documentForReturn(DType $returnType, array $classes = [], ?callable $trace = null): array
{
    $action = 'Workbench\\App\\Http\\Controllers\\FormController::index';

    $engine = new StubTypeEngine(
        analyses: [
            $action => new ActionAnalysis(
                returns: [new ReturnSite($returnType, new SourceLocation(''))],
            ),
        ],
        classes: $classes,
        traces: $trace === null ? [] : [$action => $trace],
    );
    app()->instance(TypeEngine::class, $engine);

    $result = generateDocument();
    $document = $result->document->toArray();

    return [
        $document['paths']['/api/forms']['get']['responses'] ?? [],
        $document,
        $result->diagnostics,
        $result,
    ];
}

/**
 * A schema draft with `$standing` written keyword by keyword, then `$declaration` written as one
 * declared shape ({@see SchemaDraft::declareShape()}), frozen and stripped of its provenance — so a
 * test reads exactly what the document would publish.
 *
 * @param  array<string, mixed>  $standing
 * @param  array<string, mixed>  $declaration
 * @return array<string, mixed>
 */
function frozenShape(array $standing, array $declaration, ?Contribution $standingBy = null, ?Contribution $by = null): array
{
    $draft = new SchemaDraft;

    foreach ($standing as $keyword => $value) {
        $draft->set($keyword, $value, $standingBy ?? Contribution::inference());
    }

    $draft->declareShape($declaration, $by ?? Contribution::attribute());

    $frozen = $draft->freeze()->toArray();
    unset($frozen['x-docuccino']);

    return $frozen;
}

/** The plain type→schema chain the validation suites convert against: the core mappers, no engine. */
function schemaConverter(): SchemaConverter
{
    return new SchemaConverter(DefaultTypeMappers::all(), new NullTypeEngine, new ComponentRegistry, new RepresentationPolicy);
}

/**
 * A schema a conversion handed back as a `$ref`, resolved through that converter's own registry: the
 * name the document would publish it under, and the body. A paginated envelope hoists to a component
 * of its own, so a test asserting on the envelope's SHAPE reads it here rather than off the result.
 *
 * The name is the settled one, never the registration slot — a slot is first-come and a test pinned to
 * one would pass while the document published something else.
 *
 * @param  array<string, mixed>  $schema
 * @return array{string, array<string, mixed>}
 */
function convertedComponent(SchemaConverter $converter, array $schema): array
{
    $prefix = '#/components/schemas/';
    expect($schema['$ref'] ?? null)->toBeString()->toStartWith($prefix);

    $slot = substr((string) $schema['$ref'], strlen($prefix));
    $registry = $converter->components();

    expect($registry->schemas())->toHaveKey($slot);

    return [$registry->schemaRenames()[$slot] ?? $slot, $registry->schemas()[$slot]];
}

/**
 * A validated field's schema as a nullable one publishes it: unchanged, beside the fact that the default
 * middleware reads a blank string there as the null it takes ({@see BlankString}).
 *
 * @param  array<string, mixed>  $schema
 * @return array<string, mixed>
 */
function blankAsNull(array $schema): array
{
    return BlankAsNull::onto($schema, BlankString::PATTERN);
}

/** The normaliser as the recoverers build it: asking the installed Laravel what `not_in` refuses. */
function ruleSetNormalizer(): RuleSetNormalizer
{
    return new RuleSetNormalizer([NotInElements::class, 'refusesAny']);
}

/**
 * A rule set through the shared validation chain, as a JSON Schema object — the same normalise → order →
 * convert sequence {@see DataRequestExtension} runs. `normalize: false` gives the un-normalised set, which
 * is what {@see RuleSetNormalizer} exists to prevent reaching the chain.
 *
 * @return array<string, mixed>
 */
function validationSchema(RuleSet $rules, SchemaConverter $context, bool $normalize = true): array
{
    $ordered = (new RuleOrdering)->order($normalize ? ruleSetNormalizer()->normalize($rules) : $rules);

    // Rendered as the document publishes it: the notes a field carries, beneath its description.
    return SchemaNotes::rendered((new DefaultValidationRulesToSchema(ValidationIntegration::transformers()))->convert($ordered, $context)->schema);
}

/**
 * A route context for the validation recoverers and the notes they raise: the rules arrays `$traces`
 * scripts onto the stub engine, the parameter declarations the action carries, and the verb that decides
 * whether those rules become a request body or query parameters.
 *
 * One builder for every suite that measures a validation note, because the reading those notes share —
 * what the author already declared, at the layer the rules actually reach — is the thing under test, and
 * a second builder is where one suite's cases quietly stop being the other's.
 *
 * @param  array<string, string>  $traces  `Class::method` → the PHP its visitor walks
 * @param  list<object>  $declarations  the attributes on the action
 */
function validationRulesContext(array $traces = [], array $declarations = [], string $verb = 'POST'): RouteContext
{
    return new RouteContext(
        route: new RouteDescriptor([$verb], 'api/listings'),
        actionRef: new ActionRef('', 'App\\ListingController', 'store'),
        attributes: new AttributeSet($declarations),
        engine: new StubTypeEngine(traces: array_map(
            static fn (string $php): callable => RulesTraceScript::forPhp($php),
            $traces,
        )),
        document: new DocumentConfig('default', []),
        extensions: new ResolvedExtensions(
            typeToSchema: DefaultTypeMappers::all(),
            ruleTransformers: ValidationIntegration::transformers(),
        ),
    );
}

/**
 * The query parameters a Query Builder's facts are published as, in the order they are met: each with its name, its
 * schema without provenance, how it is sent, and the notes that hold under any description.
 *
 * @return list<object{name: string, schema: array<string, mixed>, description: ?string, style: ?string, explode: ?bool, example: mixed, notes: string}>
 */
function publishedQueryBuilder(QueryBuilderFacts $facts, RepresentationPolicy $policy = new RepresentationPolicy, QueryBuilderConfig $config = new QueryBuilderConfig, ?ListValueProse $describer = null): array
{
    $operation = new OperationDraft($policy);
    $notes = [];
    foreach ((new QueryBuilderParameters)->build($facts, Contribution::integration('query-builder'), $config, $describer) as $fact) {
        $operation->state($fact);
        $notes[$fact->parameterName()] = implode(' ', $fact->paraphrased);
    }

    $bare = static function (array $schema) use (&$bare): array {
        unset($schema['x-docuccino']);

        return array_map(static fn (mixed $value): mixed => is_array($value) ? $bare($value) : $value, $schema);
    };

    return array_map(static function (Parameter $parameter) use ($bare, $notes): object {
        $published = $parameter->toArray();

        return (object) [
            'name' => $published['name'],
            'schema' => $bare($published['schema'] ?? []),
            'description' => $published['description'] ?? null,
            'style' => $published['style'] ?? null,
            'explode' => $published['explode'] ?? null,
            'example' => $published['example'] ?? null,
            'notes' => $notes[$published['name']] ?? '',
        ];
    }, $operation->freeze()->parameters);
}

/**
 * Index a list of parameters by name.
 *
 * @param  list<object{name: string}>  $specs
 * @return array<string, object>
 */
function specsByName(array $specs): array
{
    return array_column($specs, null, 'name');
}

/**
 * The Almanac fixture's model-prose lookups — its relation docblocks and the `@property` summaries an
 * engine would have recovered. Shared by the describer's own suite and the parameter suite that reads
 * through it, so both ask exactly the same model the same questions.
 */
function almanacDescriber(): ListValueDescriber
{
    return new ListValueDescriber(Almanac::class, new ClassMetadata(Almanac::class, [
        new PropertyMetadata('title', new UnknownT('test'), 'The almanac\'s display title.'),
        new PropertyMetadata('issued_at', new UnknownT('test')),
    ]));
}

/**
 * Run {@see AttributeParametersExtension} over a set of parameter attributes and index what it froze by
 * name. `$seed` writes whatever a lower layer is meant to have recovered first, so a test can ask what
 * the attribute layer does ON TOP of an integration rather than only what it mints from nothing.
 *
 * @param  list<object>  $attributes
 * @return array<string, array<string, mixed>>
 */
function attributeParameters(array $attributes, ?callable $seed = null, RepresentationPolicy $representation = new RepresentationPolicy): array
{
    $context = new RouteContext(
        route: new RouteDescriptor(['GET'], 'api/things/{thing}'),
        actionRef: new ActionRef('', null, 'index'),
        attributes: new AttributeSet($attributes),
        engine: new NullTypeEngine,
        document: new DocumentConfig('default', []),
        extensions: new ResolvedExtensions(
            typeToSchema: DefaultTypeMappers::all(),
        ),
        // The template's own segment, which the builder fills in for a real route: a `#[PathParameter]`
        // is only applied where the URI has somewhere to put it.
        pathParameters: ['thing'],
    );

    $operation = new OperationDraft($representation);
    if ($seed !== null) {
        $seed($operation);
    }
    (new AttributeParametersExtension(new TypeStringParser))->handle($operation, $context);

    $byName = [];
    foreach ($operation->freeze()->parameters as $parameter) {
        $byName[$parameter->name] = $parameter->toArray();
    }

    return $byName;
}

/**
 * Seeds a `filter` deepObject container onto an operation the way the Query Builder integration recovers
 * one, with `status` already on the schema's `required` list — the standing fact a bracketed
 * `#[QueryParameter('filter[...]')]` is then measured against.
 */
function deepObjectFilterContainer(OperationDraft $operation): void
{
    $by = Contribution::integration('query-builder');
    $filter = $operation->parameter('query', 'filter');
    $filter->set('style', 'deepObject', $by);
    $filter->set('explode', true, $by);
    $filter->schema()->set('type', 'object', $by);
    $filter->schema()->set('required', ['status'], $by);
    foreach (['status', 'since'] as $member) {
        $filter->schema()->property($member)->set('type', 'string', $by);
    }
}

/**
 * Index an emitted operation's parameters by name — the shape every parameter-asserting feature test
 * needs.
 *
 * @return array<string, array<string, mixed>>
 */
function paramsByName(array $operation): array
{
    $byName = [];
    foreach ($operation['parameters'] ?? [] as $parameter) {
        $byName[$parameter['name']] = $parameter;
    }

    return $byName;
}

/**
 * A response as documented, following a `$ref` into `components.responses`. An error body repeated across
 * operations is hoisted to a shared component (see {@see SharedErrorResponses}), so a test asserting on the
 * body has to resolve the reference; the operation's own `x-docuccino` wins over the component's, since
 * provenance stays per-route.
 *
 * @param  array<string, mixed>  $document  the emitted document
 * @return array<string, mixed>
 */
function resolveResponse(array $document, mixed $response): array
{
    if (! is_array($response)) {
        return [];
    }

    $prefix = '#/components/responses/';
    $ref = $response['$ref'] ?? null;
    if (! is_string($ref) || ! str_starts_with($ref, $prefix)) {
        return $response;
    }

    $component = $document['components']['responses'][substr($ref, strlen($prefix))] ?? null;

    return is_array($component) ? $response + $component : $response;
}

/**
 * A schema as documented, following a `$ref` into `components.schemas`. An error SHAPE repeated across
 * operations is hoisted to a shared component (see {@see SharedErrorResponses}), so a test asserting on
 * the shape has to resolve the reference; members stated beside the `$ref` win.
 *
 * @param  array<string, mixed>  $document  the emitted document
 * @return array<string, mixed>
 */
function resolveSchema(array $document, mixed $schema): array
{
    if (! is_array($schema)) {
        return [];
    }

    $prefix = '#/components/schemas/';
    $ref = $schema['$ref'] ?? null;
    if (! is_string($ref) || ! str_starts_with($ref, $prefix)) {
        return $schema;
    }

    $component = $document['components']['schemas'][substr($ref, strlen($prefix))] ?? null;

    return is_array($component) ? $schema + $component : $schema;
}

/**
 * One media type of the workbench form route's response at `$status`, through {@see resolveResponse()} —
 * the shape most error-response assertions want. Its `schema` is left as documented, so a test that
 * cares which component it points at can still see the `$ref`; {@see errorSchemaOf()} reads through it.
 *
 * @param  array<string, mixed>  $document
 * @return array<string, mixed>
 */
function mediaOf(array $document, string $status, string $mediaType, string $path = '/api/forms/{form}', string $method = 'get'): array
{
    $response = $document['paths'][$path][$method]['responses'][$status] ?? [];
    $media = resolveResponse($document, $response)['content'][$mediaType] ?? [];

    return is_array($media) ? $media : [];
}

/**
 * The body shape one operation's error response states, with both hoists resolved — the shared error
 * shape may sit in `components.schemas` and the response itself in `components.responses`.
 *
 * @param  array<string, mixed>  $document
 * @return array<string, mixed>
 */
function errorSchemaOf(array $document, string $status, string $mediaType, string $path = '/api/forms/{form}', string $method = 'get'): array
{
    return resolveSchema($document, mediaOf($document, $status, $mediaType, $path, $method)['schema'] ?? null);
}

/**
 * The schema components a document hoisted for the types its routes name, with the shared error shapes
 * {@see SharedErrorResponses} lifts out of a repeated 4xx excluded — those belong to the error contract
 * rather than to whatever a route returns.
 *
 * Told apart by where the document USES them and never by what they are called: a shared error shape is
 * one reached only through an error response. Filtering on the name instead would hide an application
 * class genuinely called `NotFound` or `Conflict` from every assertion built on this helper, which is
 * exactly the hoist those assertions exist to catch.
 *
 * @param  array<string, mixed>  $document
 * @return array<string, mixed>
 */
function typeSchemas(array $document): array
{
    $errors = [];
    $elsewhere = $document;

    foreach ($document['paths'] ?? [] as $path => $operations) {
        foreach (is_array($operations) ? $operations : [] as $method => $operation) {
            foreach ((is_array($operation) ? $operation['responses'] ?? [] : []) as $status => $response) {
                if (ctype_digit((string) $status) && (int) $status >= 400) {
                    $errors[] = $response;
                    unset($elsewhere['paths'][$path][$method]['responses'][$status]);
                }
            }
        }
    }

    // A shared error RESPONSE is reached only through those, and the shape it points at only through it.
    foreach (componentRefsIn($errors, 'responses') as $name) {
        $errors[] = $document['components']['responses'][$name] ?? [];
        unset($elsewhere['components']['responses'][$name]);
    }

    $used = componentRefsIn($elsewhere, 'schemas');

    return array_filter(
        $document['components']['schemas'] ?? [],
        static fn (string $name): bool => ! in_array($name, componentRefsIn($errors, 'schemas'), true)
            || in_array($name, $used, true),
        ARRAY_FILTER_USE_KEY,
    );
}

/**
 * Every `#/components/{$bucket}/…` name referenced anywhere under `$node`.
 *
 * @return list<string>
 */
function componentRefsIn(mixed $node, string $bucket): array
{
    if (! is_array($node)) {
        return [];
    }

    $prefix = '#/components/'.$bucket.'/';

    $out = [];
    foreach ($node as $key => $value) {
        if ($key === '$ref' && is_string($value) && str_starts_with($value, $prefix)) {
            $out[] = substr($value, strlen($prefix));

            continue;
        }

        $out = [...$out, ...componentRefsIn($value, $bucket)];
    }

    return $out;
}

/**
 * The components a document publishes that nothing in it reaches, as `section/name`: the roots are every
 * `$ref` and `discriminator.mapping` value outside `components`, closed over the components they name —
 * and the old value of an overridden `$ref`, which a provenance trail records as a bare pointer. A
 * pointer INTO a component reaches the component. Security schemes are named by `security`, never by a
 * `$ref`, so they are not read. Every member is read wherever it sits, so a pointer an example states
 * reaches too — the error this can make is calling an orphan reached, never the reverse.
 *
 * @param  array<array-key, mixed>  $document
 * @return list<string>
 */
function unreachableComponents(array $document): array
{
    $components = is_array($document['components'] ?? null) ? $document['components'] : [];
    unset($document['components']);

    $pointers = static function (mixed $node) use (&$pointers): array {
        if (! is_array($node)) {
            return [];
        }

        $out = [];
        foreach ($node as $key => $value) {
            if ($key === '$ref' && is_string($value)) {
                $out[] = $value;
            } elseif ($key === 'mapping' && is_array($value)) {
                $out = [...$out, ...array_values(array_filter($value, is_string(...)))];
            } elseif ($key === 'value' && is_string($value) && ($node['field'] ?? null) === '$ref') {
                $out[] = $value;
            }
            $out = [...$out, ...$pointers($value)];
        }

        return $out;
    };

    $reached = [];
    $pending = $pointers($document);
    while ($pending !== []) {
        $segments = explode('/', (string) array_pop($pending));
        if (count($segments) < 4 || $segments[0] !== '#' || $segments[1] !== 'components') {
            continue;
        }

        $name = str_replace(['~1', '~0'], ['/', '~'], $segments[3]);
        if (isset($reached[$segments[2]][$name])) {
            continue;
        }

        $reached[$segments[2]][$name] = true;
        $pending = [...$pending, ...$pointers($components[$segments[2]][$name] ?? null)];
    }

    $unreached = [];
    foreach ($components as $section => $bucket) {
        if ($section === 'securitySchemes' || ! is_array($bucket)) {
            continue;
        }

        foreach (array_keys($bucket) as $name) {
            if (! isset($reached[$section][$name])) {
                $unreached[] = $section.'/'.$name;
            }
        }
    }

    return $unreached;
}

/**
 * A committed fixture document, read the way the product reads one.
 *
 * Through {@see JsonValue}, never `json_decode(…, true)`: the harness is a READER of documents, so an
 * associative decode here is the same wrong answer it is anywhere else — a fixture holding `example: {}`
 * loads as `[]` and re-emits as `[]`, and every assertion downstream agrees with itself about the wrong
 * document. The canonicaliser rescues the structural positions, because a keyword contract knows they
 * are maps; an example is free-form data and the loss is permanent.
 *
 * @return array<string, mixed>
 */
function loadFixture(string $name): array
{
    return loadDocument(dirname(__DIR__).'/php/core/tests/Fixtures/'.$name);
}

/**
 * Every UIR document in the packages' fixture trees, as absolute paths, sorted.
 *
 * This is the DOMAIN the two meta-schema oracles divide between them — core's file takes the half
 * under `php/core`, the adapter's the half under `php/laravel` — and `MetaSchemaCoverageTest` holds
 * the two halves to it. Discovered rather than listed, because a document added tomorrow has to reach
 * an oracle without anyone remembering it exists: five recorded UIR goldens sat outside both globs
 * with the whole suite green.
 *
 * A UIR document is an OpenAPI document carrying the Docuccino extension at its root: `openapi`,
 * `info` and `x-docuccino` together. The extension member is what names it, because from UIR 2.0 on
 * everything else about it IS an OpenAPI document — and an artifact written before 2.0 carries the
 * member too, so one rule covers both. Recursive and per package, so a fixture directory that grows a
 * subdirectory, or a package that grows a fixture tree, is inside the domain the moment it exists
 * rather than the moment somebody widens a glob.
 *
 * @return list<string>
 */
function uirDocuments(): array
{
    $found = [];

    foreach (['core', 'laravel', 'inference-phpstan'] as $package) {
        $directory = dirname(__DIR__).'/php/'.$package.'/tests/Fixtures';

        if (! is_dir($directory)) {
            continue;
        }

        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            $directory,
            FilesystemIterator::SKIP_DOTS,
        ));

        foreach ($entries as $entry) {
            if (! $entry instanceof SplFileInfo || ! $entry->isFile() || $entry->getExtension() !== 'json') {
                continue;
            }

            $decoded = json_decode((string) file_get_contents($entry->getPathname()), true);

            if (is_array($decoded) && isset($decoded['openapi'], $decoded['info'], $decoded['x-docuccino'])) {
                $found[] = $entry->getPathname();
            }
        }
    }

    sort($found);

    return $found;
}

/**
 * Every OpenAPI document in the packages' fixture trees — UIR artifacts, exports and plain descriptions,
 * JSON and YAML — as absolute paths, sorted. Picked by an `openapi` member at the root, decoded without
 * the reader under test, so a reader that stopped reading one fails on it rather than shrinking the set.
 *
 * @return list<string>
 */
function openApiDocuments(): array
{
    $found = [];

    foreach (['core', 'laravel', 'inference-phpstan'] as $package) {
        $directory = dirname(__DIR__).'/php/'.$package.'/tests/Fixtures';

        if (! is_dir($directory)) {
            continue;
        }

        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            $directory,
            FilesystemIterator::SKIP_DOTS,
        ));

        foreach ($entries as $entry) {
            if (! $entry instanceof SplFileInfo || ! $entry->isFile() || ! in_array($entry->getExtension(), ['json', 'yaml', 'yml'], true)) {
                continue;
            }

            $text = (string) file_get_contents($entry->getPathname());

            try {
                $decoded = $entry->getExtension() === 'json' ? json_decode($text, true) : Yaml::parse($text);
            } catch (ParseException) {
                continue;
            }

            if (is_array($decoded) && isset($decoded['openapi'])) {
                $found[] = $entry->getPathname();
            }
        }
    }

    sort($found);

    return $found;
}

/**
 * Every UIR version the repository publishes, read off the authoring directory rather than listed.
 *
 * A published `$id` is served forever, so the guards over the family have to cover the versions that
 * are no longer newest — listing them by hand is how the second one goes unguarded the day a third
 * ships.
 *
 * @return list<string>
 */
function publishedSchemaVersions(): array
{
    return array_keys(schemaVersionsUnder(dirname(__DIR__).'/spec/uir'));
}

/** The version a fresh build validates against: the newest the repository publishes. */
function defaultSchemaVersion(): string
{
    $versions = publishedSchemaVersions();

    return $versions[count($versions) - 1];
}

/**
 * Every schema FILE a version publishes, keyed `<version>/<name>` and valued as a dataset row.
 *
 * Read off the directory for the reason the versions are: the family is two files from 2.0 on — the
 * document schema and the extension schema it references — and a guard naming `schema.json` alone
 * would have left the second one to drift in silence.
 *
 * It lives here rather than in a test file because it is the ONE statement of what counts as a
 * published schema, and three guards plus both sync tools turn on it. It was two reads of one
 * directory before, in two files, and they had already parted on that very question — one enumerated
 * `.json` and the other took whatever `is_file()` said yes to, which is how a stray file left beside
 * a schema would have shipped inside the composer package unseen.
 *
 * @return array<string, array{string, string}>
 */
function publishedSchemaFiles(): array
{
    return schemaFilesUnder(dirname(__DIR__).'/spec/uir');
}

/**
 * The same read against any of the three copy roots — `spec/uir`, `php/core/resources/spec/uir`,
 * `website/public/uir` — so the drift guard can compare SETS rather than only look each canonical
 * file up in turn. A copy holding a file the source no longer authors is drift the other way, and a
 * one-way presence check is blind to it.
 *
 * @return array<string, array{string, string}>
 */
function schemaFilesUnder(string $root): array
{
    $files = [];

    foreach (schemaVersionsUnder($root) as $version => $names) {
        foreach ($names as $name) {
            $files[$version.'/'.$name] = [$version, $name];
        }
    }

    return $files;
}

/**
 * The `.json` files of each version directory under a uir root, sorted both ways. `.json` is what a
 * schema file IS, spelled here once for `tools/sync-schema.php`, `website/scripts/sync-schema.mjs`
 * and every guard over them.
 *
 * @return array<string, list<string>>
 */
function schemaVersionsUnder(string $root): array
{
    if (! is_dir($root)) {
        return [];
    }

    $versions = array_values(array_filter(
        scandir($root) ?: [],
        static fn (string $entry): bool => $entry !== '.' && $entry !== '..' && is_dir($root.'/'.$entry),
    ));
    sort($versions);

    $found = [];
    foreach ($versions as $version) {
        $names = array_values(array_filter(
            scandir($root.'/'.$version) ?: [],
            static fn (string $entry): bool => str_ends_with($entry, '.json') && is_file($root.'/'.$version.'/'.$entry),
        ));
        sort($names);

        $found[$version] = $names;
    }

    return $found;
}

/**
 * Every file under a copy root, `.json` or not, as `<version>/<name>` — what a packaged directory
 * ACTUALLY holds. The drift guard needs this beside {@see schemaFilesUnder()} because the two answer
 * different questions: one says which schemas are there, the other says whether anything else is.
 *
 * @return list<string>
 */
function everyFileUnder(string $root): array
{
    if (! is_dir($root)) {
        return [];
    }

    $found = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $entry) {
        if ($entry instanceof SplFileInfo && $entry->isFile()) {
            $found[] = substr($entry->getPathname(), strlen(rtrim($root, '/')) + 1);
        }
    }

    sort($found);

    return $found;
}

/**
 * Every JSON Schema document in the repository, as absolute paths, sorted.
 *
 * This is the DOMAIN the pinning guards divide between them, and `VendoredSchemaCoverageTest` holds
 * them to it. Discovered rather than listed, for the reason the list would fail: the Postman collection
 * schema sat vendored and unpinned from the day it arrived, because the sweep that would have found it
 * was a person remembering, and every other schema in the tree was pinned.
 *
 * A JSON Schema document is one declaring a `json-schema.org` dialect in `$schema`. That is a fact
 * about the file rather than about where it sits, so a schema added under a new directory is inside
 * the domain the moment it exists.
 *
 * Which files are IN the repository is git's answer rather than a skip list's. A vendored schema is
 * a committed file by definition, so everything generated is out for free — the provisioned fixture
 * app, and the docs site's build output, which publishes a collection schema of its own and was
 * counted as a third-party one owing a pin on any tree where the site had been built.
 *
 * @return list<string>
 */
function schemaDocuments(): array
{
    $root = dirname(__DIR__);

    $listed = shell_exec(sprintf('git -C %s ls-files -z -- %s', escapeshellarg($root), escapeshellarg('*.json')));

    $found = [];

    foreach (explode("\0", (string) $listed) as $relative) {
        if ($relative === '') {
            continue;
        }

        $path = $root.'/'.$relative;

        if (! is_file($path)) {
            continue;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (is_array($decoded) && is_string($decoded['$schema'] ?? null) && str_contains($decoded['$schema'], 'json-schema.org')) {
            $found[] = $path;
        }
    }

    sort($found);

    return $found;
}

/**
 * The subset of {@see uirDocuments()} under $directory, named relative to it.
 *
 * @return list<string>
 */
function uirDocumentsUnder(string $directory): array
{
    $prefix = rtrim($directory, '/').'/';

    $names = [];
    foreach (uirDocuments() as $path) {
        if (str_starts_with($path, $prefix)) {
            $names[] = substr($path, strlen($prefix));
        }
    }

    return $names;
}

/**
 * The Schema Object member order the canonicalizer publishes, read out of its source. That list is the
 * one thing about a keyword still stated by hand — order is a normative choice rather than a fact — so
 * three guards hold it against something else: the classification, the object-valued set, and what
 * OpenAPI 3.0 defines. They read it from here rather than each scanning for themselves.
 *
 * @return list<string>
 */
function canonicalizerSchemaOrder(): array
{
    // The constant itself, not a pattern over the lines that spell it: a member in the other quote
    // style, or the last one written without a trailing comma, simply left the universe — and a sweep
    // over a shorter universe reports no unanswered keyword just as loudly as a complete one.
    $constant = (new ReflectionClass(Canonicalizer::class))->getReflectionConstant('SCHEMA_ORDER');

    /** @var list<string> $order */
    $order = $constant === false ? [] : $constant->getValue();

    return $order;
}

/**
 * Every DECLARATION in one PHP source that names $members as string literals three or more times over,
 * as `declaration name => hit count`.
 *
 * The scan behind "one copy of a keyword set, in one place". It reads PHP's own grammar for the two
 * halves rather than one spelling of each, because both spellings drifted: a set can be enumerated by
 * a `const`, a static property or a `match`, and a member can be written in either quote style.
 * Tokenising settles all of it at once — `T_CONSTANT_ENCAPSED_STRING` is both quote styles and neither
 * a comment nor a docblock, and a declaration is whatever `const`, `function` or a property names,
 * whether or not it carries a type.
 *
 * A `match` is not a declaration of its own, so a copy spelled as one is reported against the method
 * holding it — which is the name a reader needs anyway.
 *
 * @param  list<string>  $members
 * @return array<string, int>
 */
function literalSetDeclarations(string $source, array $members, int $threshold = 3): array
{
    $tokens = significantTokens($source);

    $found = [];
    $name = null;
    $expect = null;

    foreach ($tokens as $index => $token) {
        if ($token->is([T_CONST, T_FUNCTION])) {
            $expect = 'name';

            continue;
        }

        // A property: `$members` after a modifier, with or without a type in between.
        if ($token->is(T_VARIABLE) && ($tokens[$index + 1] ?? null)?->text === '=') {
            foreach (array_slice($tokens, max(0, $index - 4), 4) as $before) {
                if ($before->is([T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_READONLY])) {
                    $name = ltrim($token->text, '$');

                    break;
                }
            }

            continue;
        }

        if ($expect === 'name' && $token->is(T_STRING)) {
            $name = $token->text;
            $expect = null;

            continue;
        }

        if ($token->is(T_CONSTANT_ENCAPSED_STRING) && $name !== null) {
            $literal = stripcslashes(substr($token->text, 1, -1));

            if (in_array($literal, $members, true) && literalEnumerates($tokens, $index)) {
                $found[$name][$literal] = true;
            }
        }
    }

    $out = [];
    foreach ($found as $declaration => $hits) {
        if (count($hits) >= $threshold) {
            $out[$declaration] = count($hits);
        }
    }

    return $out;
}

/**
 * Every subschema-carrying keyword one PHP source NAMES, sorted.
 *
 * The mirror of {@see literalSetDeclarations()}, and the opposite question: that one asks whether a set
 * is being COPIED, and so walks past a subscript; this asks which keywords a reader actually reads, and
 * a subscript is the commonest way to read one. Which keywords count comes from {@see SchemaKeywords},
 * so a reader taught a new position is a reader whose coverage dataset has gone short.
 *
 * @return list<string>
 */
function subschemaKeywordsNamedIn(string $source): array
{
    $found = [];

    foreach (PhpToken::tokenize($source) as $token) {
        if (! $token->is(T_CONSTANT_ENCAPSED_STRING)) {
            continue;
        }

        $literal = stripcslashes(substr($token->text, 1, -1));

        if (SchemaKeywords::positionOf($literal) !== null) {
            $found[$literal] = true;
        }
    }

    $keywords = array_keys($found);
    sort($keywords, SORT_STRING);

    return $keywords;
}

/**
 * Whether the string literal at $index is LISTING a keyword rather than using one. A copy of a set
 * enumerates its members; two other things name a member and are not copies at all:
 *
 *   - a subscript. `$schema['items']` dereferences one keyword. Code that reads three keywords in
 *     three places is code doing its job, not a table going stale.
 *   - a schema literal. `'properties' => [...]` keyed to more structure is a schema being BUILT, and a
 *     schema is data. The real tables map a keyword to a scalar (`'items' => self::POSITION_SCHEMA`),
 *     so the nested value is what tells the two apart.
 *
 * @param  list<PhpToken>  $tokens
 */
function literalEnumerates(array $tokens, int $index): bool
{
    $before = $tokens[$index - 2] ?? null;
    $opens = ($tokens[$index - 1] ?? null)?->text === '[';

    // `$x['items']`, `foo()['items']`, `self::MAP['items']` — anything subscriptable before the bracket.
    if ($opens && ($before?->is([T_VARIABLE, T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) === true
        || in_array($before?->text, [']', ')'], true))) {
        return false;
    }

    return ! (($tokens[$index + 1] ?? null)?->text === '=>'
        && in_array(($tokens[$index + 2] ?? null)?->text, ['[', 'new'], true));
}

/**
 * Every schema keyword the product knows: the canonicaliser's member order and
 * {@see SchemaKeywords::classification()} unioned, sorted.
 *
 * Two tables, because neither alone is the vocabulary. Order is a normative choice about how to
 * PUBLISH a keyword, so a keyword nothing mints can be absent from it and still arrive in a schema
 * the product was handed; the classification is what the product knows a keyword MEANS. A guard
 * sweeping only one of them leaves the difference unguarded, which is where four keywords the 3.0
 * emitter drops managed to sit outside every sweep at once.
 *
 * @return list<string>
 */
function schemaKeywordVocabulary(): array
{
    $keywords = array_values(array_unique([
        ...canonicalizerSchemaOrder(),
        ...array_keys(SchemaKeywords::classification()),
    ]));
    sort($keywords);

    return $keywords;
}

/**
 * Any committed document on disk, read the same way. {@see loadFixture} for why it is not a plain
 * associative decode.
 *
 * @return array<string, mixed>
 */
function loadDocument(string $path): array
{
    $contents = file_get_contents($path);

    if ($contents === false) {
        throw new RuntimeException('Document not found: '.$path);
    }

    $decoded = JsonValue::decode($contents);

    if (! is_array($decoded)) {
        throw new RuntimeException('Not a JSON object: '.$path);
    }

    /** @var array<string, mixed> $decoded */
    return $decoded;
}

/**
 * @return array<string, mixed>
 */
function workedExample(): array
{
    return loadFixture('worked-example.json');
}

/**
 * A maximal valid UIR document exercising every modelled surface (requestBody, securitySchemes +
 * operation-level security, servers with variables, webhooks, path/header/cookie params, the 3.2
 * `query` method, multiple media types, examples, externalDocs, deprecated, content pages, floats
 * and unicode keys).
 *
 * @return array<string, mixed>
 */
function kitchenSink(): array
{
    return loadFixture('kitchen-sink.uir.json');
}

/**
 * A UIR document holding an empty collection at every position an emitter can reach, map and
 * sequence both. The distinction is carried by the PHP type alone — `stdClass` is a map, `array` is
 * a sequence — so a writer that collapses the two is only visible in the emitted bytes.
 *
 * @return array<string, mixed>
 */
function emptyCollectionPositions(): array
{
    return [
        'openapi' => '3.2.0',
        'info' => ['title' => 'Empty collection positions', 'version' => '1.0.0'],
        'servers' => [['url' => 'https://example.com', 'variables' => []]],
        'security' => [['apiKey' => []]],
        'tags' => [],
        'paths' => [
            '/things' => [
                'get' => [
                    'operationId' => 'things.index',
                    'parameters' => [],
                    'requestBody' => ['content' => []],
                    'responses' => [
                        '200' => [
                            'description' => 'OK',
                            'content' => [
                                'application/json' => [
                                    'schema' => ['type' => 'object'],
                                    'encoding' => [],
                                    'examples' => [],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'webhooks' => [],
        'components' => [
            'schemas' => [
                'FreeForm' => [
                    'type' => 'object',
                    'properties' => [],
                    'additionalProperties' => [],
                    'required' => [],
                    'enum' => [],
                    'allOf' => [],
                ],
            ],
            'responses' => [],
            'parameters' => [],
            'examples' => [],
            'requestBodies' => [],
            'headers' => [],
            'securitySchemes' => [],
            'links' => [],
            'callbacks' => [],
            'pathItems' => [],
        ],
    ];
}

/**
 * Assemble one document over a filled component registry and hand back `components.schemas` as the
 * document publishes it — the published names, the bodies, and the node id stamped on each. The one
 * operation refers to every registered schema, since the build publishes only what an operation reaches.
 *
 * @return array<string, array<string, mixed>>
 */
function assembledComponentSchemas(ComponentRegistry $components): array
{
    $refs = array_map(static fn (string|int $slot): array => ['$ref' => '#/components/schemas/'.$slot], array_keys($components->schemas()));
    $operation = Operation::fromArray(['responses' => ['200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => ['anyOf' => $refs]]]]]]);

    $result = (new Assembler('docuccino'))->assemble(
        [new OperationFragment('/api/reports', 'get', $operation, 'GET /api/reports')],
        new DocumentConfig('default', ['title' => 'T', 'version' => '1.0.0']),
        'doc:default',
        $components,
        [],
        [],
        '1.0.0',
    );

    $schemas = $result->document['components']['schemas'] ?? null;

    if (! is_array($schemas)) {
        return [];
    }

    /** @var array<string, array<string, mixed>> $schemas */
    return $schemas;
}

/**
 * The node id each entry of a document's `components.schemas` carries, by published name — read off the
 * document rather than asked of the code that minted it.
 *
 * @param  array<string, mixed>  $document
 * @return array<string, string>
 */
function componentSchemaIds(array $document): array
{
    $components = $document['components'] ?? null;
    $schemas = is_array($components) ? ($components['schemas'] ?? null) : null;

    if (! is_array($schemas)) {
        return [];
    }

    $ids = [];
    foreach ($schemas as $name => $body) {
        $docuccino = is_array($body) ? ($body['x-docuccino'] ?? null) : null;
        $id = is_array($docuccino) ? ($docuccino['id'] ?? null) : null;
        $ids[(string) $name] = is_string($id) ? $id : '';
    }

    return $ids;
}

/**
 * Reads a committed golden artifact byte-for-byte.
 */
function loadGolden(string $name): string
{
    $path = dirname(__DIR__).'/php/core/tests/Fixtures/golden/'.$name;
    $contents = file_get_contents($path);

    if ($contents === false) {
        throw new RuntimeException('Golden not found: '.$path);
    }

    return $contents;
}

/**
 * Expects each pointer of the document read from $text placed at its [line, column], or nowhere.
 *
 * @param  array<string, ?array{int, int}>  $expected
 */
function expectPositions(string $text, ?string $mediaType, array $expected): void
{
    $document = (new DocumentReader)->read($text, $mediaType);

    $actual = [];
    foreach (array_keys($expected) as $pointer) {
        $position = $document->position($pointer);
        $actual[$pointer] = $position === null ? null : [$position->line, $position->column];
    }

    expect($actual)->toBe($expected);
}

/**
 * Every pointer a decoded document holds: the root as `/`, and each node before what it holds, which is the
 * order its text writes them in.
 *
 * @return list<string>
 */
function everyPointerIn(mixed $node, string $pointer = ''): array
{
    $pointers = [$pointer === '' ? '/' : $pointer];
    $members = $node instanceof stdClass ? get_object_vars($node) : (is_array($node) ? $node : []);
    foreach ($members as $name => $member) {
        array_push($pointers, ...everyPointerIn($member, $pointer.'/'.str_replace(['~', '/'], ['~0', '~1'], (string) $name)));
    }

    return $pointers;
}

/**
 * What $text holds from $position to the end of its line, counted as a {@see SourcePosition} counts: lines
 * broken at LF, CR or CRLF, columns in characters, no byte order mark.
 */
function textAt(string $text, SourcePosition $position): string
{
    $lines = (array) preg_split('/\r\n|\r|\n/', str_starts_with($text, "\u{FEFF}") ? substr($text, 3) : $text);

    return mb_substr((string) ($lines[$position->line - 1] ?? ''), $position->column - 1);
}

/**
 * Path of a committed Laravel-adapter golden (shared by ExportTest/ContentTest).
 */
function golden(string $name): string
{
    return dirname(__DIR__).'/php/laravel/tests/Fixtures/golden/'.$name;
}

/**
 * The bytes `x-docuccino.generator.version` occupies in a rendered document, captured as prefix and
 * value. ONE pattern, deliberately: the rule below has two sides — a comparison that looks past the
 * version and a regeneration that carries the recorded one forward — and a pattern each is how the
 * two come to disagree about which bytes they are talking about.
 */
const GOLDEN_GENERATOR_VERSION_PATTERN = '/("generator"\s*:\s*\{[^{}]*"version"\s*:\s*)"([^"]*)"/';

/**
 * The rendered document with `x-docuccino.generator.version` set to $version.
 */
function withGeneratorVersion(string $document, string $version): string
{
    return (string) preg_replace_callback(
        GOLDEN_GENERATOR_VERSION_PATTERN,
        static fn (array $matches): string => $matches[1].'"'.$version.'"',
        $document,
    );
}

/**
 * The `x-docuccino.generator.version` a rendered document records, or null when it records none —
 * a document without the member, and equally a file too mangled or truncated to read one out of.
 */
function generatorVersionOf(string $document): ?string
{
    return preg_match(GOLDEN_GENERATOR_VERSION_PATTERN, $document, $matches) === 1 ? $matches[2] : null;
}

/**
 * Replaces `x-docuccino.generator.version` with a placeholder — the ONE member of an emitted document
 * that tracks the release rather than the application it documents.
 *
 * Byte-locking it would make bumping `DocuccinoServiceProvider::VERSION` a mass golden regeneration,
 * and a regeneration diff nobody reads is exactly where a real drift hides.
 * So the version travels honestly into every emitted document (and into the fragment cache's tool
 * version, which is why an upgrade cannot serve an older release's fragments) and the golden
 * COMPARISON looks past it, on both sides. The other side of that rule lives in
 * {@see assertGoldenAt()}, which substitutes the version a golden already records into the bytes it
 * writes: skipping the version on the way IN while writing it on the way OUT is what silently moved
 * every touched golden to the current release, whatever else the regeneration was for. Nothing else
 * is normalised — `info.version`, `specVersion` and `contentHash` are all still byte-locked.
 */
function withoutGeneratorVersion(string $document): string
{
    return withGeneratorVersion($document, '@generator-version@');
}

/**
 * Reads a golden, or (under DOCUCCINO_UPDATE_GOLDEN=1) writes the freshly generated bytes over it
 * first. {@see assertGoldenAt()} is the whole of it; this only names the path.
 */
function assertGolden(string $name, string $actual): void
{
    assertGoldenAt(golden($name), $actual);
}

/**
 * As {@see assertGolden()}, for a golden addressed by path — which is what lets the regeneration
 * itself be put under test ({@see regenerateGolden()}) without a scratch file in a byte-locked tree.
 */
function assertGoldenAt(string $path, string $actual): void
{
    if (getenv('DOCUCCINO_UPDATE_GOLDEN') === '1') {
        @mkdir(dirname($path), 0777, true);
        $existing = @file_get_contents($path);
        $recorded = is_string($existing) ? generatorVersionOf($existing) : null;

        // A regeneration re-records CONTENT, not the release that happened to run it: the golden keeps
        // the version it already records, so one whose content did not move does not move at all.
        // Recording none — a new golden, or bytes no version could be read out of — takes the current
        // version, which is both the honest answer and a visible one, since it lands in the diff.
        // Deleting a golden is therefore how you deliberately re-record its version.
        file_put_contents($path, $recorded === null ? $actual : withGeneratorVersion($actual, $recorded));
    }

    expect(withoutGeneratorVersion($actual))->toBe(withoutGeneratorVersion((string) file_get_contents($path)));
}

/**
 * Drives the regeneration path — {@see assertGoldenAt()} under DOCUCCINO_UPDATE_GOLDEN=1 — over a
 * scratch golden holding $recorded (or absent, when null), and hands back the bytes it wrote.
 *
 * The flag is put back to whatever it was, always: leaking it would turn every later golden assertion
 * in the same worker into a silent re-record of a real golden.
 */
function regenerateGolden(string $actual, ?string $recorded): string
{
    $path = sys_get_temp_dir().'/docuccino-regenerate-'.getmypid().'-'.uniqid().'.uir.json';

    if ($recorded !== null) {
        file_put_contents($path, $recorded);
    }

    $was = getenv('DOCUCCINO_UPDATE_GOLDEN');
    putenv('DOCUCCINO_UPDATE_GOLDEN=1');

    try {
        assertGoldenAt($path, $actual);

        return (string) file_get_contents($path);
    } finally {
        putenv($was === false ? 'DOCUCCINO_UPDATE_GOLDEN' : 'DOCUCCINO_UPDATE_GOLDEN='.$was);
        @unlink($path);
    }
}

/**
 * A rich base document (extends the design §11 worked example): one operation with a path param,
 * a query param carrying an enum, a JSON response with an object schema, an error response, a
 * named component schema, and a content page — enough surface to exercise every diff rule.
 *
 * @return array<string, mixed>
 */
function diffBase(): array
{
    return [
        'openapi' => '3.2.0',
        'info' => ['title' => 'Forms API', 'version' => '1.0.0'],
        'paths' => [
            '/api/v1/forms/{id}' => [
                'get' => [
                    'x-docuccino' => ['id' => 'op:v1:aaaaaaaaaaaaaaaa'],
                    'operationId' => 'forms.show',
                    'summary' => 'Show a form',
                    'tags' => ['Forms'],
                    'parameters' => [
                        [
                            'x-docuccino' => ['id' => 'par:v1:bbbbbbbbbbbbbbbb'],
                            'name' => 'id', 'in' => 'path', 'required' => true,
                            'schema' => ['type' => 'integer'],
                        ],
                        [
                            'x-docuccino' => ['id' => 'par:v1:cccccccccccccccc'],
                            'name' => 'status', 'in' => 'query', 'required' => false,
                            'schema' => ['type' => 'string', 'enum' => ['draft', 'published', 'archived']],
                        ],
                    ],
                    'responses' => [
                        '200' => [
                            'x-docuccino' => ['id' => 'res:v1:dddddddddddddddd'],
                            'description' => 'The form',
                            'content' => [
                                'application/json' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'properties' => [
                                            'id' => ['type' => 'integer'],
                                            'title' => ['type' => 'string'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        '404' => ['description' => 'Not found'],
                    ],
                ],
            ],
        ],
        'components' => [
            'schemas' => [
                'FormData' => [
                    'x-docuccino' => ['id' => 'sch:v1:eeeeeeeeeeeeeeee'],
                    'type' => 'object',
                    'properties' => ['id' => ['type' => 'integer']],
                ],
            ],
        ],
        'x-docuccino' => [
            'content' => [
                'pages' => [
                    ['id' => 'page:v1:ffffffffffffffff', 'slug' => 'getting-started', 'title' => 'Getting started', 'content' => 'Welcome.'],
                ],
            ],
        ],
    ];
}

/**
 * Recursively strips every `x-docuccino` member, so the remainder is exactly what a lossless OAS 3.2
 * transcode must equal. That is the whole of it from UIR 2.0 on: the root `$schema`/`uir` pair the
 * emitter also drops is carried by no document this version builds, and a subject that has one is
 * written for the test that needs it rather than reached through here.
 *
 * @param  array<string, mixed>  $node
 * @return array<string, mixed>
 */
function stripDocuccino(array $node): array
{
    unset($node['x-docuccino']);

    $out = [];
    foreach ($node as $key => $value) {
        $key = (string) $key;
        $out[$key] = str_starts_with($key, 'x-') ? $value : stripDocuccinoRecursive($value);
    }

    return $out;
}

function stripDocuccinoRecursive(mixed $value): mixed
{
    if (! is_array($value)) {
        return $value;
    }

    if (array_is_list($value)) {
        return array_map(stripDocuccinoRecursive(...), $value);
    }

    return stripDocuccino($value);
}

/**
 * The controllers the throw corpus covers, by relative path => FQCN. Two of them are the point: one in
 * `app/` and one in a `Modules\…` root the application maps separately, which is where a modular
 * application writes most of its actions. A corpus of the first alone cannot see anything the second does
 * differently, and every throw-path defect found here has had a modular spelling. The third writes the
 * throws that assert what the application guarantees, every way one is written, and the fourth the errors a
 * renderer tells apart by class.
 *
 * Shared rather than file-local because two guards read it — what the document publishes for each action
 * ({@see UnplacedStatusReconciliationTest}) and what a narrowed descend scope stops reading of it — and a
 * corpus the two disagreed about would let a defect fall between them.
 *
 * @return array<string, string>
 */
function throwCorpusControllers(): array
{
    return [
        'app/Http/Controllers/AssertionGuardController.php' => 'App\\Http\\Controllers\\AssertionGuardController',
        'app/Http/Controllers/ThrownClassController.php' => 'App\\Http\\Controllers\\ThrownClassController',
        'app/Http/Controllers/ThrowsController.php' => 'App\\Http\\Controllers\\ThrowsController',
        'modules/Billing/LedgerThrowsController.php' => 'Modules\\Billing\\LedgerThrowsController',
    ];
}

/**
 * Which column one swept action lands in. A function rather than an inline `match` so the classification
 * can be executed on rows the corpus does not currently contain — a column nothing lands in is a column
 * nothing has checked.
 *
 * @param  array{unplaced: array<string, list<string>>, demotedThrows: int, assertedThrows: int, surfaced: int}  $sides
 */
function unplacedColumn(array $sides): string
{
    return match (true) {
        $sides['surfaced'] === 0 => 'unsurfaced',
        $sides['unplaced'] !== [] => 'unplaced',
        $sides['demotedThrows'] === $sides['surfaced'] => 'demoted',
        // Some throws demoted and some not. No ledger row describes that, so it gets a column of its
        // own and has to stay empty: absorbed into `placed` it would be an action publishing fewer
        // responses than it raises with nothing written down about the difference.
        $sides['demotedThrows'] > 0 => 'mixed',
        // Every throw an assertion, so the document carries no error for it unless the application renders
        // one at a status — a column with a ledger, as `demoted` is. An assertion beside an error that IS
        // placed leaves the action placed: the disposition on the throw is what says why it is not published.
        $sides['assertedThrows'] === $sides['surfaced'] => 'asserted',
        default => 'placed',
    };
}

/**
 * The five columns the reconciliation guards divide the sweep into. Anything else is a gap.
 *
 * @return list<string>
 */
function unplacedColumnNames(): array
{
    return ['placed', 'unplaced', 'demoted', 'asserted', 'unsurfaced'];
}

/**
 * Every action one controller declares, read off the file rather than listed here: a new action whose
 * unplaced status goes unreported has to fail the guards that read this, and it cannot if they only know
 * the actions somebody remembered to add.
 *
 * @return list<string>
 */
function throwActionMethods(string $relPath): array
{
    $methods = controllerActionNames((string) file_get_contents(FixtureRunner::path($relPath)));

    // A scan that matched nothing must fail rather than pass forever — both files are real and hold
    // actions, so a pattern that stopped seeing them is the defect, not an empty corpus.
    expect($methods)->not->toBeEmpty();

    return $methods;
}

/**
 * The action names one controller SOURCE declares, taking the text rather than a path so a reader of the
 * provisioned app and a reader of the tracked overlay cannot disagree about what an action is.
 *
 * One grammar, and a forgiving one: `final public function` and `public static function` are actions too,
 * and a pattern that saw only the plainest spelling made them invisible to every guard that counts the
 * corpus. Nothing here matches a non-public method, which is not an action.
 *
 * @return list<string>
 */
function controllerActionNames(string $source): array
{
    return array_keys(controllerActions($source));
}

/**
 * The same actions, name => the source text of each, sliced at the next declaration the one grammar
 * above recognises. A sweep that saw a declaration the slicer did not would hand a row an empty body to
 * judge its own excuse against, and the row would pass on nothing — so both answers come from here.
 *
 * @return array<string, string>
 */
function controllerActions(string $source): array
{
    preg_match_all(
        '/^    (?:final\s+|abstract\s+)?public(?:\s+static)?\s+function\s+(\w+)\s*\(/m',
        $source,
        $matches,
        PREG_OFFSET_CAPTURE,
    );

    $actions = [];
    foreach ($matches[1] as $index => $name) {
        $start = (int) $matches[0][$index][1];
        $end = isset($matches[0][$index + 1]) ? (int) $matches[0][$index + 1][1] : strlen($source);
        $actions[(string) $name[0]] = substr($source, $start, $end - $start);
    }

    return $actions;
}

/**
 * The one PHP grammar the source-reading guards read declarations and references through, and the
 * reason there is one: a scan keyed on a single spelling — `final class`, `'Vendor\Class'`, `Table::` —
 * is silent about every other spelling of the same construct, and its silence looks exactly like a pass.
 * So the answer comes off a parsed AST with names resolved the way PHP would resolve them, and an
 * unparseable source answers null rather than an empty set somebody could read as agreement.
 *
 * @return list<Node\Stmt>|null
 */
function phpParsedSource(string $source): ?array
{
    /** @var array<string, list<Node\Stmt>|null> $parsed */
    static $parsed = [];

    $key = md5($source);
    if (array_key_exists($key, $parsed)) {
        return $parsed[$key];
    }

    try {
        $ast = (new ParserFactory)->createForNewestSupportedVersion()->parse($source);
    } catch (Throwable) {
        $ast = null;
    }

    return $parsed[$key] = $ast === null ? null : array_values((new NodeTraverser(new NameResolver))->traverse($ast));
}

/**
 * Every named class one PHP source DECLARES, fully qualified. `new class {}` is not a declaration and
 * neither is `Foo::class`; every modifier PHP lets sit in front of one — `final readonly`, `abstract` —
 * is ordinary here, which is the half a pattern keeps forgetting.
 *
 * @return list<string>
 */
function phpDeclaredClasses(string $source): array
{
    $ast = phpParsedSource($source);
    if ($ast === null) {
        return [];
    }

    $finder = new FindingVisitor(
        static fn (Node $node): bool => $node instanceof Node\Stmt\Class_ && $node->name !== null,
    );
    (new NodeTraverser($finder))->traverse($ast);

    $names = [];
    foreach ($finder->getFoundNodes() as $node) {
        if ($node instanceof Node\Stmt\Class_) {
            $names[] = $node->namespacedName?->toString() ?? (string) $node->name;
        }
    }

    sort($names);

    return array_values(array_unique($names));
}

/**
 * Every class-like name one PHP source REFERENCES, resolved through the file's own imports: an alias, a
 * qualified name, a fully-qualified one and a `Foo::class` all answer with the same FQCN. Function and
 * constant names come back too — a caller that cares filters on `class_exists`.
 *
 * @return list<string>
 */
function phpReferencedClasses(string $source): array
{
    $ast = phpParsedSource($source);
    if ($ast === null) {
        return [];
    }

    $finder = new FindingVisitor(static fn (Node $node): bool => $node instanceof Node\Name);
    (new NodeTraverser($finder))->traverse($ast);

    $names = [];
    foreach ($finder->getFoundNodes() as $node) {
        if (! $node instanceof Node\Name) {
            continue;
        }

        $resolved = $node->getAttribute('resolvedName');
        $names[] = $resolved instanceof Node\Name ? $resolved->toString() : $node->toString();
    }

    sort($names);

    return array_values(array_unique($names));
}

/**
 * Every named type one PHP source DECLARES — class, interface, trait or enum — fully qualified.
 *
 * @return list<string>
 */
function phpDeclaredTypes(string $source): array
{
    $ast = phpParsedSource($source);
    if ($ast === null) {
        return [];
    }

    $finder = new FindingVisitor(static fn (Node $node): bool => $node instanceof Node\Stmt\ClassLike && $node->name !== null);
    (new NodeTraverser($finder))->traverse($ast);

    $names = [];
    foreach ($finder->getFoundNodes() as $node) {
        if ($node instanceof Node\Stmt\ClassLike) {
            $names[] = $node->namespacedName?->toString() ?? (string) $node->name;
        }
    }

    sort($names);

    return array_values(array_unique($names));
}

/**
 * Whether one PHP source raises a throw of any shape. `throw new X`, `throw $e`, `throw X::for(…)`,
 * `throw static::make()` and the expression form are all one throw — a pattern that knew only the first
 * two read straight past the rest, and reported the file as raising none.
 */
function phpRaisesThrow(string $source): bool
{
    $ast = phpParsedSource($source);
    if ($ast === null) {
        return false;
    }

    $finder = new FindingVisitor(
        static fn (Node $node): bool => $node instanceof Node\Stmt\Throw_ || $node instanceof Node\Expr\Throw_,
    );
    (new NodeTraverser($finder))->traverse($ast);

    return $finder->getFoundNodes() !== [];
}

/**
 * Whether one PHP source raises an ERROR: a throw of any shape ({@see phpRaisesThrow()}) bar one that hands the
 * framework a response to send as it is rather than an error to render — a `new` of `HttpResponseException` or
 * of a class extending it, or a static factory on such a class. `$parentOf` names a class's parent, and by
 * default reads the fixture overlay, where every class a fixture throws is written.
 *
 * @param  (callable(string): ?string)|null  $parentOf
 */
function phpRaisesError(string $source, ?callable $parentOf = null): bool
{
    $ast = phpParsedSource($source);
    if ($ast === null) {
        return false;
    }

    $parentOf ??= fixtureOverlayParent(...);
    $finder = new FindingVisitor(static function (Node $node) use ($parentOf): bool {
        if (! $node instanceof Node\Stmt\Throw_ && ! $node instanceof Node\Expr\Throw_) {
            return false;
        }

        $thrown = $node->expr;
        $class = ($thrown instanceof Node\Expr\New_ || $thrown instanceof Node\Expr\StaticCall) && $thrown->class instanceof Node\Name
            ? $thrown->class->toString()
            : null;

        return $class === null || ! phpExtendsResponseException($class, $parentOf);
    });
    (new NodeTraverser($finder))->traverse($ast);

    return $finder->getFoundNodes() !== [];
}

/**
 * Whether a class is Laravel's `HttpResponseException` or extends it, up the parents `$parentOf` names.
 *
 * @param  callable(string): ?string  $parentOf
 */
function phpExtendsResponseException(string $class, callable $parentOf): bool
{
    for ($seen = []; $class !== null && ! isset($seen[$class]); $class = $parentOf($class)) {
        if ($class === 'Illuminate\\Http\\Exceptions\\HttpResponseException') {
            return true;
        }

        $seen[$class] = true;
    }

    return false;
}

/** The parent a class written in the fixture overlay declares, or null for one the overlay does not hold. */
function fixtureOverlayParent(string $class): ?string
{
    foreach (['App\\' => 'app/', 'Modules\\' => 'modules/'] as $namespace => $root) {
        $path = fixtureSourcePath($root.str_replace('\\', '/', substr($class, strlen($namespace))).'.php');
        if (! str_starts_with($class, $namespace) || ! is_file($path)) {
            continue;
        }

        $finder = new FindingVisitor(static fn (Node $node): bool => $node instanceof Node\Stmt\Class_
            && $node->namespacedName?->toString() === $class);
        (new NodeTraverser($finder))->traverse(phpParsedSource((string) file_get_contents($path)) ?? []);
        $declaration = $finder->getFoundNodes()[0] ?? null;

        return $declaration instanceof Node\Stmt\Class_ ? $declaration->extends?->toString() : null;
    }

    return null;
}

/**
 * How many times one PHP source CALLS the named method, whatever the receiver and whatever surrounds
 * the call. A count matched as text answers for one spelling of the call site and silently omits the
 * rest, which is a branch nobody is holding the mirror to.
 */
function phpMethodCallCount(string $source, string $method): int
{
    $ast = phpParsedSource($source);
    if ($ast === null) {
        return 0;
    }

    $finder = new FindingVisitor(static function (Node $node) use ($method): bool {
        if (! $node instanceof Node\Expr\MethodCall
            && ! $node instanceof Node\Expr\NullsafeMethodCall
            && ! $node instanceof Node\Expr\StaticCall) {
            return false;
        }

        return $node->name instanceof Node\Identifier && $node->name->toString() === $method;
    });
    (new NodeTraverser($finder))->traverse($ast);

    return count($finder->getFoundNodes());
}

/**
 * The FQCNs handed as a `Something::class` argument to the named method, resolved through the file's own
 * imports — so `getAttributes(Hidden::class)`, `getAttributes(Concealed::class)` behind an alias and
 * `getAttributes(name: \Vendor\Hidden::class)` all answer with the same class.
 *
 * @return list<string>
 */
function phpClassConstArguments(string $source, string $method): array
{
    $ast = phpParsedSource($source);
    if ($ast === null) {
        return [];
    }

    $finder = new FindingVisitor(static function (Node $node) use ($method): bool {
        if (! $node instanceof Node\Expr\MethodCall
            && ! $node instanceof Node\Expr\NullsafeMethodCall
            && ! $node instanceof Node\Expr\StaticCall
            && ! $node instanceof Node\Expr\FuncCall) {
            return false;
        }

        $name = $node instanceof Node\Expr\FuncCall ? $node->name : $node->name;

        return $name instanceof Node\Identifier
            ? $name->toString() === $method
            : $name instanceof Node\Name && $name->getLast() === $method;
    });
    (new NodeTraverser($finder))->traverse($ast);

    $classes = [];
    foreach ($finder->getFoundNodes() as $node) {
        if (! $node instanceof Node\Expr\CallLike) {
            continue;
        }

        foreach ($node->getArgs() as $argument) {
            $value = $argument->value;
            if (! $value instanceof Node\Expr\ClassConstFetch
                || ! $value->name instanceof Node\Identifier
                || strtolower($value->name->toString()) !== 'class'
                || ! $value->class instanceof Node\Name) {
                continue;
            }

            $resolved = $value->class->getAttribute('resolvedName');
            $classes[] = $resolved instanceof Node\Name ? $resolved->toString() : $value->class->toString();
        }
    }

    sort($classes);

    return array_values(array_unique($classes));
}

/**
 * The string-literal arms of every `match ($variable)` in one PHP source, the default arm excluded. A
 * pattern anchored on one quote style and one indentation answers for the arms somebody happened to
 * write that way, and a keyword added in the other style joins one table while the guard says both
 * agree.
 *
 * @return list<string>
 */
function phpMatchArmLiterals(string $source, string $variable): array
{
    $ast = phpParsedSource($source);
    if ($ast === null) {
        return [];
    }

    $finder = new FindingVisitor(static function (Node $node) use ($variable): bool {
        return $node instanceof Node\Expr\Match_
            && $node->cond instanceof Node\Expr\Variable
            && $node->cond->name === $variable;
    });
    (new NodeTraverser($finder))->traverse($ast);

    $arms = [];
    foreach ($finder->getFoundNodes() as $node) {
        if (! $node instanceof Node\Expr\Match_) {
            continue;
        }

        foreach ($node->arms as $arm) {
            foreach ($arm->conds ?? [] as $condition) {
                if ($condition instanceof Node\Scalar\String_) {
                    $arms[] = $condition->value;
                }
            }
        }
    }

    sort($arms, SORT_STRING);

    return array_values(array_unique($arms));
}

/**
 * Every `{{ … }}` placeholder a stub carries, in either spelling. The name is whatever PHP would accept
 * as an identifier plus the dotted form: a pattern reading only lowercase letters was blind to
 * `{{ className }}`, which then shipped unrendered into somebody's class with both sides of the guard
 * agreeing they had seen six.
 *
 * @return list<string>
 */
function stubPlaceholderNames(string $text): array
{
    preg_match_all('/\{\{\s*([A-Za-z0-9_.]+)\s*\}\}/', $text, $matches);

    $names = array_values(array_unique($matches[1]));
    sort($names, SORT_STRING);

    return $names;
}

/** The same placeholders, read out of the stub at $path. @return list<string> */
function stubPlaceholders(string $path): array
{
    return stubPlaceholderNames((string) file_get_contents($path));
}

/**
 * Every string literal in one PHP source that begins with $prefix, read off the token stream and
 * unescaped. Quoting is not part of the question: a pattern anchored on `'…'` is blind to the same
 * literal written with double quotes, and a code that moved between the two would go uncatalogued with
 * the whole suite green.
 *
 * @return list<string>
 */
function phpStringLiterals(string $source, string $prefix = ''): array
{
    $found = [];

    foreach (PhpToken::tokenize($source) as $token) {
        if (! $token->is(T_CONSTANT_ENCAPSED_STRING)) {
            continue;
        }

        $value = stripcslashes(substr($token->text, 1, -1));

        if ($prefix === '' || str_starts_with($value, $prefix)) {
            // A list rather than a keyed set: PHP turns a numeric-string key into an int, and a literal
            // like '404' would come back as one.
            $found[] = $value;
        }
    }

    $found = array_values(array_unique($found));
    sort($found, SORT_STRING);

    return $found;
}

/**
 * Every class a shipped package DECLARES, whichever package and directory, as FQCN => the file declaring it.
 * Read off a parsed AST ({@see phpDeclaredClasses()}), so a population derived from it reaches past the
 * directory its members happen to sit in today.
 *
 * @return array<class-string, string>
 */
function shippedDeclaredClasses(): array
{
    static $found = null;
    if (is_array($found)) {
        return $found;
    }

    $found = [];
    foreach (glob(dirname(__DIR__).'/php/*/src', GLOB_ONLYDIR) ?: [] as $root) {
        /** @var iterable<SplFileInfo> $entries */
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($entries as $entry) {
            if ($entry->isFile() && $entry->getExtension() === 'php') {
                foreach (phpDeclaredClasses((string) file_get_contents($entry->getPathname())) as $fqcn) {
                    /** @var class-string $fqcn */
                    $found[$fqcn] = $entry->getPathname();
                }
            }
        }
    }

    ksort($found);

    return $found;
}

/**
 * Every class the Laravel adapter DECLARES, as FQCN => the source of the file declaring it. Read off a
 * parsed AST rather than matched as text: two guards derive populations from this, and each spelling one
 * of them could not recognise was a class silently outside it.
 *
 * @return array<class-string, string>
 */
function adapterDeclaredClasses(): array
{
    $root = dirname(__DIR__).'/php/laravel/src';
    $found = [];

    /** @var iterable<SplFileInfo> $entries */
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($entries as $entry) {
        if (! $entry->isFile() || $entry->getExtension() !== 'php') {
            continue;
        }

        $source = (string) file_get_contents($entry->getPathname());
        foreach (phpDeclaredClasses($source) as $fqcn) {
            /** @var class-string $fqcn */
            $found[$fqcn] = $source;
        }
    }

    ksort($found);

    return $found;
}

/**
 * Every static call one PHP source makes, as `FQCN::method` with the class resolved through the file's
 * own imports — so `Table::reason()`, `Alias::reason()` and `\Vendor\Table::reason()` all answer alike.
 * `self`, `static` and `parent` are left as written: they name no class a reader outside the file knows.
 *
 * @return list<string>
 */
function phpStaticCalls(string $source): array
{
    $ast = phpParsedSource($source);
    if ($ast === null) {
        return [];
    }

    $finder = new FindingVisitor(static fn (Node $node): bool => $node instanceof Node\Expr\StaticCall);
    (new NodeTraverser($finder))->traverse($ast);

    $calls = [];
    foreach ($finder->getFoundNodes() as $node) {
        if (! $node instanceof Node\Expr\StaticCall || ! $node->name instanceof Node\Identifier || ! $node->class instanceof Node\Name) {
            continue;
        }

        $resolved = $node->class->getAttribute('resolvedName');
        $class = $resolved instanceof Node\Name ? $resolved->toString() : $node->class->toString();
        $calls[] = $class.'::'.$node->name->toString();
    }

    sort($calls);

    return array_values(array_unique($calls));
}

/**
 * Every method name one PHP source CALLS, whatever the receiver: `$a->m()`, `$a?->m()`, `A::m()` and
 * `$this->reader->m()` all answer the same. A guard keyed on one receiver spelling cannot see the rest.
 *
 * @return list<string>
 */
function phpCalledMethods(string $source): array
{
    $ast = phpParsedSource($source);
    if ($ast === null) {
        return [];
    }

    $finder = new FindingVisitor(static fn (Node $node): bool => $node instanceof Node\Expr\MethodCall
        || $node instanceof Node\Expr\NullsafeMethodCall
        || $node instanceof Node\Expr\StaticCall);
    (new NodeTraverser($finder))->traverse($ast);

    $names = [];
    foreach ($finder->getFoundNodes() as $node) {
        if (($node instanceof Node\Expr\MethodCall
            || $node instanceof Node\Expr\NullsafeMethodCall
            || $node instanceof Node\Expr\StaticCall)
            && $node->name instanceof Node\Identifier) {
            $names[] = $node->name->toString();
        }
    }

    sort($names);

    return array_values(array_unique($names));
}

/**
 * Whether descent may enter a file, read off the application's own autoload map rather than spelled as a
 * directory: the roots it declares under `autoload` are the descend default, and `autoload-dev` is not.
 * A scan that matched no root at all would call every file undescendable and excuse any silence, so the
 * roots are asserted non-empty first.
 */
function fixtureDescends(string $relPath): bool
{
    /** @var array{autoload?: array{psr-4?: array<string, string|list<string>>}} $composer */
    $composer = json_decode((string) file_get_contents(FixtureRunner::path('composer.json')), true, flags: JSON_THROW_ON_ERROR);

    return pathUnderShippedRoot($relPath, $composer['autoload']['psr-4'] ?? []);
}

/**
 * The predicate behind {@see fixtureDescends()}, split out so both of its answers can be executed: a
 * guard whose only exercised direction is "true" passes just as happily written `return true`, and the
 * fact both callers lean on is the FALSE one — a root the application does not ship is not descended
 * into. `FixtureCorpusTest` holds it to both.
 *
 * Deliberately an independent restatement of `AnalysisScopes`, not a call into it: a guard that asks the
 * code for its own rule agrees with whatever the code does.
 *
 * @param  array<string, string|list<string>>  $psr4  a `psr-4` map's prefixes against their roots
 */
function pathUnderShippedRoot(string $relPath, array $psr4): bool
{
    $roots = [];
    foreach ($psr4 as $directories) {
        foreach ((array) $directories as $directory) {
            $root = trim((string) $directory, '/');
            $roots[] = str_starts_with($root, './') ? substr($root, 2) : $root;
        }
    }

    // A scan that matched no root at all would call every file undescendable and excuse any silence.
    expect($roots)->not->toBeEmpty();

    foreach ($roots as $root) {
        if ($root !== '' && str_starts_with($relPath, $root.'/')) {
            return true;
        }
    }

    return false;
}

/** A path inside the tracked fixture OVERLAY (`tests/fixture-app/src`), which needs no provisioned app. */
function fixtureSourcePath(string $relative = ''): string
{
    return dirname(__DIR__).'/tests/fixture-app/src'.($relative === '' ? '' : '/'.ltrim($relative, '/'));
}

/**
 * Gate for the fixture-app-dependent integration tests. Normally a missing
 * fixture app skips the test (contributors without it still get a green local
 * run). Under `DOCUCCINO_REQUIRE_FIXTURE=1` — the CI fixture job — a missing
 * fixture app is instead a hard FAILURE, so the suite can never silently pass by
 * skipping the very tests the job exists to run.
 */
function ensureFixtureAvailable(bool $available): void
{
    if ($available) {
        return;
    }

    if (getenv('DOCUCCINO_REQUIRE_FIXTURE') === '1') {
        throw new RuntimeException(
            'Fixture app required (DOCUCCINO_REQUIRE_FIXTURE=1) but absent — provision per tests/fixture-app/setup.md',
        );
    }

    test()->markTestSkipped('fixture app absent — recreate per tests/fixture-app/setup.md');
}

/**
 * Makes the fixture app's own version-change classes loadable in THIS process.
 *
 * A version change is discovered by scanning a directory and then asked for its attributes by
 * reflection, so the class has to load — which in a real application is composer's `App\` autoloader
 * doing what it does for every other class under `app/`. The fixture app's autoloader cannot be
 * registered here (its Laravel and this process's clash), and nothing else about the change classes
 * needs it: their attribute arguments are literal constants, and a `::class` naming an analysis-only
 * class is a string rather than a load.
 */
function loadFixtureAppVersionChanges(): void
{
    loadFixtureAppClasses('Versioning');
}

/**
 * Makes the fixture app's classes under `App\<directory>\` loadable for the rest of THIS test, for a test
 * that reflects the very class the real engine analysed rather than a twin of it. Only for classes whose
 * dependencies this process also has, for the reason {@see loadFixtureAppVersionChanges()} gives.
 *
 * The loader is removed after the test ({@see forgetFixtureAppClasses()}), because a Pest worker runs many
 * test files and one reflecting a scripted `App\…` class must not find it loadable because of whichever
 * file ran before it. A class the test did load stays defined: PHP cannot unload one.
 */
function loadFixtureAppClasses(string $directory): void
{
    $loaders = &fixtureAppClassLoaders();

    if (isset($loaders[$directory])) {
        return;
    }

    $prefix = 'App\\'.$directory.'\\';
    $root = FixtureRunner::appRoot().'/app/'.$directory.'/';

    $loaders[$directory] = static function (string $class) use ($prefix, $root): void {
        if (! str_starts_with($class, $prefix)) {
            return;
        }

        $file = $root.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

        if (is_file($file)) {
            require_once $file;
        }
    };

    spl_autoload_register($loaders[$directory]);
}

/** Removes every loader {@see loadFixtureAppClasses()} registered; run after each test. */
function forgetFixtureAppClasses(): void
{
    $loaders = &fixtureAppClassLoaders();

    foreach ($loaders as $loader) {
        spl_autoload_unregister($loader);
    }

    $loaders = [];
}

/** @return array<string, Closure(string): void> the loaders registered in this process, by directory */
function &fixtureAppClassLoaders(): array
{
    static $loaders = [];

    return $loaders;
}

/**
 * One `ThrowsController` action analysed by the real engine. The exception-flow suites split by
 * subject and each runs in its own Pest worker, so these four helpers are shared here rather than
 * redeclared per file.
 *
 * @return array<string, mixed>
 */
function throwsAnalysis(string $method): array
{
    return FixtureRunner::analyze(
        'app/Http/Controllers/ThrowsController.php',
        'App\\Http\\Controllers\\ThrowsController',
        $method,
    );
}

/**
 * The exceptions the analysis hands the document, as "ShortName@status" — an assertion with " (assertion)"
 * after it, since the document carries one only at a status the application renders it with. Plumbing it
 * demotes is left out.
 *
 * @return list<string>
 */
function reportedThrows(string $method): array
{
    $analysis = throwsAnalysis($method);

    $out = [];
    /** @var list<array<string, mixed>> $throws */
    $throws = $analysis['throws'];
    foreach ($throws as $throw) {
        $disposition = $throw['disposition'] ?? null;
        if ($disposition !== 'signal' && $disposition !== 'assertion') {
            continue;
        }
        $fqcn = (string) $throw['exceptionFqcn'];
        $pos = strrpos($fqcn, '\\');
        $short = $pos !== false ? substr($fqcn, $pos + 1) : $fqcn;
        $out[] = $short.'@'.($throw['httpStatusHint'] ?? 'null').($disposition === 'assertion' ? ' (assertion)' : '');
    }
    sort($out);

    return $out;
}

/**
 * @return list<string> the messages of every unread-HTTP-status notice the analysis raised
 */
function unreadStatusDiagnostics(string $method): array
{
    /** @var list<array<string, mixed>> $diagnostics */
    $diagnostics = throwsAnalysis($method)['diagnostics'];

    $out = [];
    foreach ($diagnostics as $diagnostic) {
        if (($diagnostic['code'] ?? null) === 'inference.http-exception-status-unread') {
            $out[] = (string) $diagnostic['message'];
        }
    }

    return $out;
}

/**
 * The basenames one action's analysis reported as its dependency set.
 *
 * @return list<string>
 */
function throwDependencyNames(string $method): array
{
    /** @var list<string> $files */
    $files = throwsAnalysis($method)['dependencyFiles'];

    return array_map(static fn (string $file): string => basename($file), $files);
}

/**
 * Whether a fragment built on $dependencies is warm to begin with, and then stale once one file the
 * analysis named is edited — driven through the real {@see FragmentCache}.
 *
 * Both halves are reported rather than asserted, because either alone proves nothing: an entry that
 * was never warm goes stale with the whole dependency list dropped, and an entry that stays warm is
 * the defect. Three suites ask this of three different producers, so the dance lives here — and with
 * it the one place that edits the tree the rest of the suite is analysing ({@see FixtureEdit}).
 *
 * @param  list<string>  $dependencies  the dependency files the analysis reported
 * @return array{warm: bool, staleAfterEdit: bool}
 */
function fragmentAcrossDependencyEdit(array $dependencies, string $editedRelative): array
{
    $path = FixtureRunner::path($editedRelative);
    $dir = sys_get_temp_dir().'/docuccino-dependency-edit-'.uniqid('', true);
    $key = 'dependency-edit';

    try {
        return FixtureEdit::exclusively(static function () use ($dependencies, $path, $dir, $key): array {
            $cache = static fn (): FragmentCache => new FragmentCache(true, $dir, 't', 's', 'i');
            $fragment = new OperationFragment('/subject', 'get', (new OperationDraft)->freeze(), 'GET /subject');
            $cache()->put($key, $fragment, $dependencies);

            $warm = $cache()->get($key) !== null;
            $before = (string) file_get_contents($path);

            try {
                FixtureEdit::write($path, $before."\n// edited\n");

                return ['warm' => $warm, 'staleAfterEdit' => $cache()->get($key) === null];
            } finally {
                FixtureEdit::write($path, $before);
            }
        });
    } finally {
        removeFragmentCacheDir($dir);
    }
}

/**
 * The object published for a resource of the fixture app, by what the real engine reads of its `toArray()`.
 *
 * @return array<string, mixed>
 */
function conditionalResource(string $resource): array
{
    ensureFixtureAvailable(FixtureRunner::available());
    $analysis = ActionAnalysis::fromArray(FixtureRunner::analyze(
        'app/Http/Resources/'.$resource.'.php',
        'App\\Http\\Resources\\'.$resource,
        'toArray',
    ));
    $components = new ComponentRegistry;
    $converter = new SchemaConverter([new JsonResourceSchema, new EnumerableTypeToSchema, ...DefaultTypeMappers::all()], new StubTypeEngine(analyses: [MultiShapeResource::class.'::toArray' => $analysis]), $components);
    $converter->toSchema(new ClassT(MultiShapeResource::class));

    return $components->schemas()['MultiShapeResource'];
}

/**
 * One named path parameter of an emitted operation, or null when the operation has no such parameter.
 *
 * @param  array<string, mixed>  $operation
 * @return array<string, mixed>|null
 */
function pathParameter(array $operation, string $name): ?array
{
    /** @var list<array<string, mixed>> $parameters */
    $parameters = $operation['parameters'] ?? [];

    foreach ($parameters as $parameter) {
        if (($parameter['in'] ?? null) === 'path' && ($parameter['name'] ?? null) === $name) {
            return $parameter;
        }
    }

    return null;
}

/**
 * A generation result's diagnostics with one code, in order — the shape every diagnostic-asserting
 * suite needs.
 *
 * @param  list<Diagnostic>  $diagnostics
 * @return list<Diagnostic>
 */
function diagnosticsCoded(array $diagnostics, string $code): array
{
    return array_values(array_filter(
        $diagnostics,
        static fn (Diagnostic $diagnostic): bool => $diagnostic->code === $code,
    ));
}

/** What `route.build-failed` tells the author: why, where, what was running, and what to try. */
function buildFailureOf(string $signature): Diagnostic
{
    $failed = array_values(array_filter(
        diagnosticsCoded(generateDocument()->diagnostics, 'route.build-failed'),
        static fn (Diagnostic $d): bool => $d->routeSignature === $signature,
    ));
    expect($failed)->toHaveCount(1);

    return $failed[0];
}

/**
 * A package's `src/` references matching a pattern, as `relative/path.php: FQCN` strings.
 *
 * The boundary escape hatch for dependencies Pest's arch layers cannot see: a layer is resolved
 * through composer's PSR-4 prefixes, so phpstan/phpstan — a phar with no prefix — is invisible to
 * `not->toUse('PHPStan')`, which then passes vacuously. Scanning the source is the honest test.
 *
 * @return list<string>
 */
function importsMatching(string $package, string $pattern): array
{
    return referencesIn(dirname(__DIR__).'/php/'.$package.'/src', $pattern);
}

/**
 * The source's tokens with whitespace, comments and the tags around them dropped, so a token's
 * neighbour is the neighbour PHP reads.
 *
 * Every scan here that reads PHP's own grammar rather than a spelling of it starts from this — a set
 * enumerated by a `const` or a `match`, an associative `json_decode`, a type string read with the
 * analyser's parser. Doc comments go with the rest, which is why a `@param` naming a symbol is never
 * a call and an example in a docblock is never a declaration.
 *
 * @return list<PhpToken>
 */
function significantTokens(string $source): array
{
    return array_values(array_filter(
        PhpToken::tokenize($source),
        static fn (PhpToken $token): bool => ! $token->isIgnorable(),
    ));
}

/**
 * Every PHP source under a directory, as `relative path => absolute path`, in byte order.
 *
 * @param  string|null  $relativeTo  what the keys are relative to; the directory itself by default
 * @return array<string, string>
 */
function phpSourcesIn(string $directory, ?string $relativeTo = null): array
{
    $found = [];
    $base = rtrim($relativeTo ?? $directory, '/').'/';

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }

        $found[str_replace($base, '', $file->getPathname())] = $file->getPathname();
    }

    ksort($found);

    return $found;
}

/**
 * What a per-source line scan finds across a directory of PHP sources, as sorted `relative/path.php:LINE`
 * strings — the shape every "nothing in here does X" arch test asserts against.
 *
 * @param  callable(string): list<int>  $lines
 * @return list<string>
 */
/**
 * The function a token sits in — what a scan's findings are keyed on, so an allow-list entry survives
 * an edit anywhere above it.
 *
 * A line number does not: it moves whenever anything above it does, and an entry that fails for having
 * drifted teaches the next reader to bump a number rather than ask why the entry is there. A closure is
 * transparent — a read belongs to the method that wrote it, not to the callback.
 *
 * @param  list<PhpToken>  $tokens
 */
function enclosingFunction(array $tokens, int $index): string
{
    for ($i = $index; $i >= 0; $i--) {
        if (! $tokens[$i]->is(T_FUNCTION)) {
            continue;
        }

        // An anonymous function names nothing, so keep walking: the read is the enclosing method's.
        $name = $tokens[$i + 1] ?? null;
        if ($name !== null && $name->is(T_STRING)) {
            return $name->text;
        }
    }

    return '{file}';
}

/**
 * As {@see sourceLinesIn}, but each finding is keyed `relative/path.php::function` — stable against an
 * edit above it, which is what an allow-list of explained findings needs.
 *
 * @param  callable(string): list<string>  $sites
 * @return list<string>
 */
function sourceSitesIn(string $directory, callable $sites, ?string $relativeTo = null): array
{
    $found = [];

    foreach (phpSourcesIn($directory, $relativeTo) as $relative => $path) {
        foreach ($sites((string) file_get_contents($path)) as $site) {
            $found[] = $relative.'::'.$site;
        }
    }

    sort($found);

    return $found;
}

function sourceLinesIn(string $directory, callable $lines, ?string $relativeTo = null): array
{
    $found = [];

    foreach (phpSourcesIn($directory, $relativeTo) as $relative => $path) {
        foreach ($lines((string) file_get_contents($path)) as $line) {
            $found[] = $relative.':'.$line;
        }
    }

    sort($found);

    return $found;
}

/**
 * The same scan over any directory of PHP sources: every namespaced name they NAME IN CODE, matched
 * against $pattern without its leading backslash, as sorted `relative/path.php: FQCN` strings.
 *
 * It tokenises rather than greps because a guard must read the same grammar as the thing it guards,
 * and `^use …` over lines reads a narrower one than PHP does — a fully-qualified reference in an
 * expression, an attribute or a type position (`\PHPStan\Foo::class`, `new \Larastan\Bar`) walks
 * straight past it. Tokenising also draws the string/comment line for free, which is the point:
 * naming a class in a STRING is the sanctioned way to probe for an optional package
 * (`EnginePackage::BUILDER`), so it must not be flagged. Doc-comment types are out of scope for the
 * same reason — they load nothing, and PHPStan already fails on one it cannot resolve.
 *
 * @return list<string>
 */
function referencesIn(string $directory, string $pattern): array
{
    $found = [];

    foreach (phpSourcesIn($directory) as $relative => $path) {
        foreach (namesInSource((string) file_get_contents($path)) as $name) {
            if (preg_match($pattern, $name) === 1) {
                $found[$relative.': '.$name] = true;
            }
        }
    }

    $names = array_keys($found);
    sort($names);

    return $names;
}

/**
 * Every call one source makes to one of $functions, as `function called in enclosingFunction` strings.
 *
 * Tokenised for the reason {@see referencesIn} tokenises, and the reason matters more here than usual:
 * the names being looked for are ordinary English words as well as functions, so a grep flags every
 * docblock that discusses one. A method or constant of the same name is somebody else's, and so is a
 * declaration of one.
 *
 * @param  list<string>  $functions
 * @return list<string>
 */
function globalCallSites(string $source, array $functions): array
{
    $tokens = significantTokens($source);
    $found = [];

    foreach ($tokens as $index => $token) {
        foreach ($functions as $function) {
            if (! namesGlobalSymbol($token, $function)) {
                continue;
            }

            $previous = $tokens[$index - 1] ?? null;
            if ($previous !== null && $previous->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION])) {
                continue;
            }

            if (($tokens[$index + 1] ?? null)?->text !== '(') {
                continue;
            }

            $found[] = $function.' called in '.enclosingFunction($tokens, $index);
        }
    }

    return $found;
}

/**
 * Every place a directory of PHP sources reads a value AS A SWITCH, as sorted
 * `relative/path.php::function` strings — the scan behind the one-reading rule
 * ({@see ConfiguredFlag}).
 *
 * Two shapes, because those are the two a switch read is written in: a boolean DEFAULT coalesced off a
 * lookup (`$bag['k'] ?? false`, whatever boolean test follows it), and a `(bool)` CAST, which is the
 * coercion the one reading exists to forbid. `ConfiguredFlag` uses neither — it asks
 * `array_key_exists()` and `is_bool()` — so it never appears in its own scan, which is what makes the
 * counter-proof in `SwitchReaderArchTest` possible.
 *
 * Tokenised rather than grepped, for the reason {@see associativeJsonDecodesIn} tokenises: it draws the
 * string-and-comment line for free, so a `?? false` written inside a message or a docblock example is
 * not a read.
 *
 * @return list<string>
 */
function switchReadsIn(string $directory): array
{
    return sourceSitesIn($directory, switchReadSites(...), dirname($directory, 3));
}

/**
 * Every switch read in one source, as the line it sits on and the function it sits in.
 *
 * @return list<array{line: int, site: string}>
 */
function switchReads(string $source): array
{
    $tokens = significantTokens($source);
    $found = [];

    foreach ($tokens as $index => $token) {
        if ($token->is(T_BOOL_CAST)) {
            $found[] = ['line' => $token->line, 'site' => enclosingFunction($tokens, $index)];

            continue;
        }

        if (! $token->is(T_COALESCE) && ! $token->is(T_COALESCE_EQUAL)) {
            continue;
        }

        $next = $tokens[$index + 1] ?? null;
        if ($next !== null && (namesGlobalSymbol($next, 'true') || namesGlobalSymbol($next, 'false'))) {
            $found[] = ['line' => $token->line, 'site' => enclosingFunction($tokens, $index)];
        }
    }

    return $found;
}

/**
 * The line each switch read sits on. {@see switchReads}.
 *
 * @return list<int>
 */
function switchReadLines(string $source): array
{
    return array_column(switchReads($source), 'line');
}

/**
 * The function each switch read sits in. {@see switchReads}.
 *
 * @return list<string>
 */
function switchReadSites(string $source): array
{
    return array_column(switchReads($source), 'site');
}

/**
 * The string functions that answer a question about PART of a string: the ones a caller reaches for
 * when they mean to test an id's shape rather than the id itself. {@see formatIdPrefixTests}.
 *
 * @return list<string>
 */
function prefixMatchers(): array
{
    return [
        'str_starts_with', 'str_ends_with', 'str_contains', 'strpos', 'stripos', 'strrpos', 'strripos',
        'strstr', 'stristr', 'strncmp', 'strncasecmp', 'substr_compare', 'substr_count', 'fnmatch',
        'preg_match', 'preg_match_all', 'preg_split', 'preg_replace', 'preg_quote',
    ];
}

/**
 * Every prefix- or substring-matching call in one source, paired with each string literal sitting
 * directly in its argument list — one scan, with the two projections below over it.
 *
 * Tokenised for the reason {@see referencesIn} tokenises: it draws the string-and-comment line for
 * free, so `str_starts_with($id, 'openapi-')` written inside a message or a docblock is not a call. A
 * literal nested inside an INNER call is left to that call, which the same scan reaches on its own.
 *
 * @return list<array{line: int, site: string, literal: string}>
 */
function prefixMatchCalls(string $source): array
{
    $tokens = significantTokens($source);
    $total = count($tokens);
    $matchers = prefixMatchers();
    $found = [];

    foreach ($tokens as $index => $token) {
        $matched = false;
        foreach ($matchers as $matcher) {
            $matched = $matched || namesGlobalSymbol($token, $matcher);
        }

        $previous = $tokens[$index - 1] ?? null;
        if (! $matched
            || ($previous !== null && $previous->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION]))
            || ($tokens[$index + 1] ?? null)?->text !== '(') {
            continue;
        }

        $depth = 0;
        for ($i = $index + 1; $i < $total; $i++) {
            $text = $tokens[$i]->text;

            if ($text === '(' || $text === '[' || $text === '{') {
                $depth++;

                continue;
            }

            if ($text === ')' || $text === ']' || $text === '}') {
                $depth--;

                if ($depth === 0) {
                    break;
                }

                continue;
            }

            if ($depth === 1 && $tokens[$i]->is(T_CONSTANT_ENCAPSED_STRING)) {
                $found[] = [
                    'line' => $token->line,
                    'site' => enclosingFunction($tokens, $index),
                    'literal' => stripcslashes(substr($tokens[$i]->text, 1, -1)),
                ];
            }
        }
    }

    return $found;
}

/**
 * Every place one source tests a FORMAT ID by its SHAPE — the scan behind {@see Formats}'s table
 * columns, as the line the call opens on and the function it sits in.
 *
 * A format id is a name, never a family. A reader spelling a question about the ARTIFACT as a test on
 * the id gets a confident wrong answer the day a name joins the family without the fact — which is
 * what happened in three places at once while the full artifact was called `openapi-3.2-full`, one of
 * them deciding what a published Arazzo description points consumers at. The question a prefix test
 * is reaching for is a column on the table, and asking the table is the only way to get it right.
 *
 * So: a matching call ({@see prefixMatchCalls}) whose literal is a STRICT prefix of an id in $ids. A
 * whole id is not one — comparing against a name is the correct thing to do — and four characters is
 * the floor, because shorter than that the literal is likelier to be somebody else's word than a
 * format's. The literal is read through its regex punctuation too, so `'/^openapi-/'` is the same
 * question asked with a different tool; `'openapi:'` is not, the colon making it a YAML key.
 *
 * **It therefore says nothing about an id of four characters or fewer**, and `full` is one: every
 * strict prefix of it is under the floor, and `'full'` itself is a whole id. That is a gap and not a
 * subtlety, so `FormatIdReaderArchTest` carries a ROW per id saying what each one's reach is, with
 * `full`'s reading zero. Lowering the floor was measured rather than argued and does not close it —
 * the reach it would buy is `'ful'` and `'fu'`, which nobody writes; what a reader reaching for a
 * family question about `full` writes is `str_contains($id, 'full')`, a WHOLE id, exempt here and
 * equivalent to `===` for as long as `full` is the only id carrying that word.
 *
 * @param  list<string>  $ids
 * @return list<array{line: int, site: string, literal: string}>
 */
function formatIdPrefixTests(string $source, array $ids): array
{
    return array_values(array_filter(
        prefixMatchCalls($source),
        static function (array $call) use ($ids): bool {
            $needle = trim($call['literal'], '/\\^$|()[]{}*+?# \'"');

            if (strlen($needle) < 4 || in_array($needle, $ids, true)) {
                return false;
            }

            foreach ($ids as $id) {
                if ($needle !== $id && str_starts_with($id, $needle)) {
                    return true;
                }
            }

            return false;
        },
    ));
}

/**
 * {@see formatIdPrefixTests} over a directory, as sorted `relative/path.php::function` strings.
 *
 * @param  list<string>  $ids
 * @return list<string>
 */
function formatIdPrefixTestsIn(string $directory, array $ids, string $relativeTo): array
{
    return sourceSitesIn(
        $directory,
        static fn (string $source): array => array_column(formatIdPrefixTests($source, $ids), 'site'),
        $relativeTo,
    );
}

/**
 * Every ASSOCIATIVE `json_decode` a directory of PHP sources performs, as sorted `relative/path.php::function`
 * strings — the scan behind the one-reader rule ({@see JsonValue}).
 *
 * Associative means any spelling that asks for arrays rather than objects, because a guard must read the
 * same grammar as the thing it guards: a positional `true`, a named `associative: true`, and the
 * `JSON_OBJECT_AS_ARRAY` flag that means the same thing without the argument. `null` and a missing second
 * argument are not it — those honour the flags and default to objects respectively.
 *
 * Tokenised rather than grepped, for the reason {@see referencesIn} tokenises: it draws the
 * string-and-comment line for free, so `'json_decode($x, true)'` inside a message or a doc example is
 * not a call. The counter-file in `JsonReaderArchTest` is that claim proved rather than asserted.
 *
 * @return list<string>
 */
function associativeJsonDecodesIn(string $directory): array
{
    return sourceSitesIn($directory, associativeJsonDecodeSites(...), dirname($directory, 3));
}

/**
 * Every associative `json_decode` call in one source, as the line it opens on and the function it sits
 * in. One scan with two projections below, rather than two scans that would have to agree — the line is
 * what the scanner's own counter-proof pins, the function is what an allow-list is keyed on.
 *
 * @return list<array{line: int, site: string}>
 */
function associativeJsonDecodes(string $source): array
{
    $tokens = significantTokens($source);

    $found = [];

    foreach ($tokens as $index => $token) {
        // A method or constant of the same name is somebody else's function, not this one.
        if (! namesGlobalSymbol($token, 'json_decode')) {
            continue;
        }

        $previous = $tokens[$index - 1] ?? null;
        if ($previous !== null && $previous->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION])) {
            continue;
        }

        if (($tokens[$index + 1] ?? null)?->text !== '(') {
            continue;
        }

        if (jsonDecodeAsksForArrays(array_slice($tokens, $index + 2))) {
            $found[] = ['line' => $token->line, 'site' => enclosingFunction($tokens, $index)];
        }
    }

    return $found;
}

/**
 * The line each associative `json_decode` opens on. {@see associativeJsonDecodes}.
 *
 * @return list<int>
 */
function associativeJsonDecodeLines(string $source): array
{
    return array_column(associativeJsonDecodes($source), 'line');
}

/**
 * The function each associative `json_decode` sits in. {@see associativeJsonDecodes}.
 *
 * @return list<string>
 */
function associativeJsonDecodeSites(string $source): array
{
    return array_column(associativeJsonDecodes($source), 'site');
}

/**
 * Whether one token names the GLOBAL symbol `$symbol` — a function, a constant or a keyword-like
 * literal alike.
 *
 * A leading `\` is inert to PHP: `\json_decode` and `json_decode` are the same function, `\true` and
 * `true` the same literal. PHP 8 tokenises the qualified spelling as one `T_NAME_FULLY_QUALIFIED`
 * rather than the `T_STRING` of the bare one, so a scan keying on `T_STRING` reads a narrower
 * grammar than the language and misses the spelling that means exactly the same thing. Comparing the
 * qualified text against `\$symbol` whole is what keeps `\Foo\json_decode` out: that one names a
 * namespaced function which merely shares a short name.
 */
function namesGlobalSymbol(PhpToken $token, string $symbol): bool
{
    if ($token->is(T_STRING)) {
        return strcasecmp($token->text, $symbol) === 0;
    }

    return $token->is(T_NAME_FULLY_QUALIFIED) && strcasecmp($token->text, '\\'.$symbol) === 0;
}

/**
 * Whether the argument list starting at $tokens (just past the opening paren) asks for arrays.
 *
 * @param  list<PhpToken>  $tokens
 */
function jsonDecodeAsksForArrays(array $tokens): bool
{
    $depth = 0;
    $argument = 0;
    $named = null;

    foreach ($tokens as $index => $token) {
        if (in_array($token->text, ['(', '[', '{'], true)) {
            $depth++;

            continue;
        }

        if (in_array($token->text, [')', ']', '}'], true)) {
            if ($depth === 0) {
                return false;
            }
            $depth--;

            continue;
        }

        if ($depth > 0) {
            continue;
        }

        if ($token->text === ',') {
            $argument++;
            $named = null;

            continue;
        }

        // `associative:` / `flags:` — a named argument fixes the slot whatever its position.
        if ($token->is(T_STRING) && ($tokens[$index + 1] ?? null)?->text === ':') {
            $named = strtolower($token->text);

            continue;
        }

        // The flag spelling of the same request, wherever it sits in a `|` chain.
        if (namesGlobalSymbol($token, 'JSON_OBJECT_AS_ARRAY')) {
            return true;
        }

        $isSecondSlot = $named === 'associative' || ($named === null && $argument === 1);

        if ($isSecondSlot && namesGlobalSymbol($token, 'true')) {
            return true;
        }
    }

    return false;
}

/**
 * Every namespaced name one PHP source names in code, once each and without a leading backslash:
 * `use` imports (grouped ones expanded) and inline references alike. The `namespace` declaration is
 * not one of them — a file does not import itself.
 *
 * @return list<string>
 */
function namesInSource(string $source): array
{
    $tokens = token_get_all($source);
    $count = count($tokens);
    $names = [];
    $declaringNamespace = false;

    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];
        if (! is_array($token)) {
            continue;
        }

        if ($token[0] === T_NAMESPACE) {
            $declaringNamespace = true;

            continue;
        }

        if (! in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
            continue;
        }

        // `use Prefix\{A, B\C};` — the prefix is a name token followed by `\{`, and each member is a
        // name token of its own. Nothing else in PHP puts a brace there.
        if (($tokens[$i + 1][0] ?? null) === T_NS_SEPARATOR && ($tokens[$i + 2] ?? null) === '{') {
            $prefix = ltrim((string) $token[1], '\\').'\\';
            $alias = false;

            for ($i += 3; $i < $count && $tokens[$i] !== '}'; $i++) {
                $member = $tokens[$i];
                if (! is_array($member)) {
                    continue;
                }

                if ($member[0] === T_AS) {
                    $alias = true;
                } elseif (! in_array($member[0], [T_STRING, T_NAME_QUALIFIED], true)) {
                    continue;
                } elseif ($alias) {
                    $alias = false;
                } else {
                    $names[$prefix.$member[1]] = true;
                }
            }

            continue;
        }

        if ($declaringNamespace) {
            $declaringNamespace = false;

            continue;
        }

        // A bare `Foo` is a method, function or constant name far more often than a root-namespace
        // class, and a one-segment name is never the boundary violation these scans look for.
        if ($token[0] !== T_STRING) {
            $names[ltrim((string) $token[1], '\\')] = true;
        }
    }

    return array_keys($names);
}

/**
 * One schema's claim on a component name, as ComponentNames reads it: the name it asked for,
 * the identity behind it, and the bytes it publishes — the last standing in for the identity a schema
 * that names none doesn't have. Its namespace is the PHP class name's, unless another language's is given.
 *
 * @param  list<string>|null  $namespace
 * @return array{base: string, identity: string|null, namespace: list<string>, content: string}
 */
function claim(string $base, ?string $identity, string $content = '{"type":"object"}', ?array $namespace = null): array
{
    $namespace ??= array_slice(explode('\\', trim(explode('#', (string) $identity)[0], '\\')), 0, -1);

    return ['base' => $base, 'identity' => $identity, 'namespace' => $namespace, 'content' => $content];
}

/*
 * ---------------------------------------------------------------------------
 * Locality harnesses
 * ---------------------------------------------------------------------------
 *
 * Determinism — the same code emits the same bytes — is only half the promise. The other half is
 * LOCALITY: adding, removing or reordering one route may add and remove operations, and may never
 * change the emitted representation of a route it did not touch. A build can be perfectly repeatable
 * and still fail that, and a build that fails it is green.
 *
 * The two harnesses below are the guard. They own their route set — the workbench's is the goldens',
 * so a harness that added to it would move a golden to prove a point about something else.
 */

/**
 * Reset the router to exactly the routes a row declares, and bind the analyser it builds against.
 *
 * Container-`scoped` services are forgotten first, because the build these harnesses compare against is
 * the one a SECOND `docuccino:generate` gets — a fresh process, where every per-build collector starts
 * empty. Leaving one populated from the previous build lets a warm build pass on state the cold build
 * next door put there, which is exactly the degradation the comparison exists to catch.
 *
 * @param  callable(Router): void  $routes
 * @param  callable(): TypeEngine|null  $engine  a FRESH engine per build (the harnesses count calls)
 */
function localityBuild(callable $routes, ?callable $engine = null, ?TypeEngine &$bound = null): GenerationResult
{
    app()->forgetScopedInstances();

    /** @var Router $router */
    $router = app('router');
    $router->setRoutes(new RouteCollection);
    $routes($router);

    $bound = new CountingTypeEngine(($engine ?? static fn (): TypeEngine => WorkbenchEngine::make())());
    app()->instance(TypeEngine::class, $bound);

    return generateDocument();
}

/**
 * A generation result as CANONICAL bytes, decoded back to an array.
 *
 * Read through the emitter rather than `toArray()` on purpose: `components.schemas` keeps INSERTION
 * order there, which legitimately differs between two builds and is sorted away only by the
 * canonicalizer. Comparing `toArray()` would fail on order alone.
 *
 * @return array<string, mixed>
 */
function emittedArray(GenerationResult $result): array
{
    /** @var array<string, mixed> $document */
    $document = json_decode((new UirEmitter)->emit($result->document), true, flags: JSON_THROW_ON_ERROR);

    return $document;
}

/**
 * Every `#/components/...` pointer a node reaches, transitively. A locality break usually shows up as
 * a component moving under an operation's feet rather than in the operation node itself, so "this
 * route's emitted representation" has to mean the closure, not just the node.
 *
 * @param  array<string, mixed>  $document
 * @param  array<string, mixed>  $seen
 * @return array<string, mixed> pointer => component node, sorted
 */
function referencedComponents(array $document, mixed $node, array $seen = []): array
{
    foreach (pointersIn($node) as $pointer) {
        if (array_key_exists($pointer, $seen)) {
            continue;
        }

        [, , $bucket, $name] = explode('/', $pointer);
        $components = $document['components'][$bucket] ?? [];

        // A dangling reference is a defect in its own right, and silently recording null for one
        // would let two builds agree by both being broken.
        expect($components)->toBeArray()->toHaveKey($name);

        $seen[$pointer] = $components[$name];
        $seen = referencedComponents($document, $components[$name], $seen);
    }

    ksort($seen);

    return $seen;
}

/**
 * The `#/components/...` pointers stated anywhere under a node.
 *
 * A `security` requirement names its scheme as a KEY and not through a `$ref`, so a `$ref`-only walk
 * leaves both the scheme definition and every change to it outside the subject's projection — and a
 * first-come `components.securitySchemes` name goes uncaught. It is a component the operation depends
 * on by name, so it is collected as one.
 *
 * @return list<string>
 */
function pointersIn(mixed $node): array
{
    if (! is_array($node)) {
        return [];
    }

    $found = [];
    foreach ($node as $key => $value) {
        if ($key === '$ref' && is_string($value) && str_starts_with($value, '#/components/')) {
            $found[] = $value;

            continue;
        }

        if ($key === 'security' && is_array($value)) {
            foreach ($value as $requirement) {
                foreach (is_array($requirement) ? array_keys($requirement) : [] as $scheme) {
                    $found[] = '#/components/securitySchemes/'.$scheme;
                }
            }

            continue;
        }

        $found = array_merge($found, pointersIn($value));
    }

    return $found;
}

/**
 * Every `x-docuccino.id` stated anywhere under a node, keyed by the JSON pointer that carries it.
 *
 * Pointers are RFC 6901 escaped, so a failure names the same location the schema validator would.
 *
 * @return array<string, string>
 */
function nodeIdsIn(mixed $node, string $pointer = ''): array
{
    if (! is_array($node)) {
        return [];
    }

    $found = [];

    $meta = $node['x-docuccino'] ?? null;
    if (is_array($meta) && isset($meta['id']) && is_string($meta['id'])) {
        $found[$pointer] = $meta['id'];
    }

    foreach ($node as $key => $value) {
        $token = str_replace(['~', '/'], ['~0', '~1'], (string) $key);
        $found = array_merge($found, nodeIdsIn($value, $pointer.'/'.$token));
    }

    return $found;
}

/**
 * One operation's emitted representation as bytes: its own canonical node plus every component it
 * transitively `$ref`s. `$subject` is a `METHOD /path` pair.
 */
function operationBytes(GenerationResult $result, string $subject): string
{
    [$method, $path] = explode(' ', $subject, 2);
    $method = strtolower($method);

    $document = emittedArray($result);
    $paths = $document['paths'] ?? [];

    // The subject has to BE there — a projection of a missing operation compares equal to itself.
    expect($paths)->toBeArray()->toHaveKey($path);
    expect($paths[$path])->toBeArray()->toHaveKey($method);

    $operation = $paths[$path][$method];

    return (string) json_encode(
        ['operation' => $operation, 'components' => referencedComponents($document, $operation)],
        JSON_THROW_ON_ERROR,
    );
}

/**
 * Diagnostics as comparable data. Codes alone would miss a message that names the wrong class, and
 * the list is already deterministically ordered.
 *
 * @param  list<Diagnostic>  $diagnostics
 * @return list<array<string, mixed>>
 */
function diagnosticRecords(array $diagnostics): array
{
    return array_map(static fn (Diagnostic $d): array => $d->toArray(), $diagnostics);
}

/**
 * LOCALITY. Build `$baseline`, then `$baseline` + `$extra`, and hold `$subject` — an operation the
 * extra route has nothing to do with — to byte-identical output across the two.
 *
 * @param  callable(Router): void  $baseline
 * @param  callable(Router): void  $extra  routes added beside the baseline, never touching the subject
 * @param  string  $subject  `METHOD /path` of the operation that must not move
 * @param  callable(): TypeEngine|null  $engine
 */
function assertUnaffectedByUnrelatedRoute(callable $baseline, callable $extra, string $subject, ?callable $engine = null): void
{
    $before = localityBuild($baseline, $engine);
    $after = localityBuild(static function (Router $router) use ($baseline, $extra): void {
        $baseline($router);
        $extra($router);
    }, $engine);

    // A row whose extra route changes nothing at all is decoration: it would stay green with the
    // whole naming layer deleted. The extra route must reach the build somehow — as output, or as a
    // diagnostic when OpenAPI has no slot for what it asked for.
    expect([(new UirEmitter)->emit($after->document), diagnosticRecords($after->diagnostics)])
        ->not->toBe([(new UirEmitter)->emit($before->document), diagnosticRecords($before->diagnostics)]);

    expect(operationBytes($after, $subject))->toBe(operationBytes($before, $subject));
}

/**
 * Point the fragment cache at a fresh directory and return it. Enables the cache too — a row that set
 * only the path would document itself against a disabled store and prove nothing.
 */
function fragmentCacheDir(string $slug): string
{
    $dir = sys_get_temp_dir().'/docuccino-'.$slug.'-'.uniqid('', true);
    FragmentCacheDirs::record($slug, $dir);

    setBuild('cache.enabled', true);
    setBuild('cache.path', $dir);

    return $dir;
}

/**
 * Builds a document from its own facts written as a bundle and read back, with no cache, into an empty one, out
 * of a full one and in workers, and holds each to the direct build's bytes and diagnostics. The caller sweeps
 * `$slug` ({@see removeFragmentCacheDirs()}).
 */
function expectSameFromBundle(string $key, string $slug): void
{
    [$json, $direct] = BundledBuild::collect($key);

    // Both a winner and what it overruled, or the trail would have nothing to lose.
    expect($direct[0])->toContain('"overrode"')
        ->and(BundledBuild::from($json, $key))->toBe($direct);

    fragmentCacheDir($slug);
    expect(BundledBuild::from($json, $key))->toBe($direct)
        ->and(BundledBuild::from($json, $key))->toBe($direct);

    expectSameInWorkers($slug, static fn (): array => BundledBuild::from($json, $key), $direct);
}

/**
 * Holds what `$build` answers to `$expected` where three workers build its operations, and where they have
 * nothing left to build. A worker is started for the lints either way, so the difference is the operations'.
 *
 * @param  Closure(): mixed  $build
 */
function expectSameInWorkers(string $slug, Closure $build, mixed $expected): void
{
    if (! BuildWorkers::forkable()) {
        return;
    }

    $directory = fragmentCacheDir($slug);
    [$cold, $building] = inWorkers(3, $build);
    $operations = count(glob($directory.'/*.json') ?: []);
    [$warm, $others] = inWorkers(3, $build);

    expect($operations)->toBeGreaterThanOrEqual(3)
        ->and($cold)->toBe($expected)
        ->and($warm)->toBe($expected)
        ->and($building - $others)->toBe(3);
}

/**
 * What `$build` answers with `$limit` workers at most, however few operations it has, and how many it started.
 *
 * @template T
 *
 * @param  Closure(): T  $build
 * @return array{T, int}
 */
function inWorkers(int $limit, Closure $build): array
{
    $count = (string) tempnam(sys_get_temp_dir(), 'docuccino-workers-');
    $bound = app()->getBindings()[BuildWorkers::class];
    // Bound rather than put there, or a build that starts by forgetting what is scoped would forget these too.
    app()->singleton(BuildWorkers::class, static fn (): BuildWorkers => new BuildWorkers(
        static fn (): int => $limit,
        inWorker: static fn () => file_put_contents($count, '.', FILE_APPEND),
        minOperations: 1,
    ));

    try {
        return [$build(), strlen((string) file_get_contents($count))];
    } finally {
        app()->bind(BuildWorkers::class, $bound['concrete'], $bound['shared']);
        unlink($count);
    }
}

/**
 * The extensions a document runs in one phase, in order, before and after stand-ins take their places.
 *
 * @return array{list<class-string>, list<class-string>}
 */
function operationExtensionsBesideStandIns(string $key, OperationPhase $phase): array
{
    $document = app(DocumentConfigFactory::class)->make($key, documentSettings($key));
    $order = static fn (): array => array_map(
        static fn (object $extension): string => $extension::class,
        app(ExtensionRegistry::class)->resolve(app(), DefaultExtensions::all($document), [])->operationExtensionsFor($phase),
    );
    $direct = $order();
    BundledBuild::standIn(FactsBundle::read('{"facts":"0.1","adapter":{},"packages":{},"types":{},"operations":[]}'));

    return [$direct, $order()];
}

/** Take a fragment-cache directory away again, whether or not the row that used it passed. */
function removeFragmentCacheDir(string $dir): void
{
    array_map('unlink', glob($dir.'/*') ?: []);
    @unlink($dir.'/.gitignore');
    @rmdir($dir);
}

/**
 * The same for every directory a slug produced IN THIS PROCESS — for a suite sweeping up in `afterEach`.
 * Never the slug's whole glob: two suites share the `warm`/`cold` slugs, and under Paratest that would
 * be one worker deleting a directory another is mid-build against ({@see FragmentCacheDirs}).
 */
function removeFragmentCacheDirs(string $slug): void
{
    foreach (FragmentCacheDirs::take($slug) as $dir) {
        removeFragmentCacheDir($dir);
    }
}

/**
 * What the fragments in $dir recorded, read back as the cache stored it: the operation each entry holds
 * (`method /path`) → the cache key it is filed under, and the dependency manifest freshness is checked
 * against. A suite asserting WHICH fragments an input keys reads this rather than counting rebuilds.
 *
 * @return array<string, array{key: string, dependencies: list<string>}>
 */
function fragmentEntries(string $dir): array
{
    $entries = [];

    foreach (glob($dir.'/*.json') ?: [] as $file) {
        /** @var array{fragment: array{method: string, path: string}, dependencies: list<array{file: string, hash: string}>} $decoded */
        $decoded = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

        $entries[$decoded['fragment']['method'].' '.$decoded['fragment']['path']] = [
            'key' => basename($file, '.json'),
            'dependencies' => array_column($decoded['dependencies'], 'file'),
        ];
    }

    return $entries;
}

/**
 * Every cache key $dir currently holds an entry for, sorted. What a row needs when the input it changed
 * keys the fragment rather than joining its dependency manifest: an entry the key no longer addresses
 * stays on disk and goes on reading fresh forever, so `array_diff(after, before)` is what says which
 * fragments a build had to write again.
 *
 * @return list<string>
 */
function fragmentKeys(string $dir): array
{
    $keys = array_map(static fn (string $file): string => basename($file, '.json'), glob($dir.'/*.json') ?: []);
    sort($keys);

    return $keys;
}

/**
 * Whether the entry filed under $key in $dir still reads FRESH — the cache's own answer, over a
 * digest memo made now, so a row can ask which fragments an edit retired rather than inferring it
 * from a rebuild count. Only the stored manifest decides freshness, so the version strings a key
 * would be minted from are irrelevant here.
 */
function fragmentEntryFresh(string $dir, string $key): bool
{
    return (new FragmentCache(true, $dir, '', '', ''))->get($key) !== null;
}

/**
 * Every position where two document graphs disagree, one line each — `===` in every respect except
 * that two `stdClass` standing for the same JSON object are the same value however they were minted.
 *
 * That exception is the whole reason this exists rather than a `toBe`. A JSON object a PHP array cannot
 * hold (`{}`, `{"0":"a","1":"b"}`) is minted fresh wherever it is produced, so `===` reads two builds of
 * ONE application as different documents. Everything else stays strict, deliberately: key order, key
 * type, and an integer-valued float against the int — which is exactly what a `==` walk would lose and
 * what the caller below is looking for.
 *
 * @return list<string>
 */
function graphDifferences(mixed $a, mixed $b, string $pointer = ''): array
{
    $at = $pointer === '' ? '/' : $pointer;
    $describe = static fn (mixed $v): string => get_debug_type($v).' '.(is_scalar($v) ? var_export($v, true) : '');

    if ($a instanceof stdClass || $b instanceof stdClass) {
        return $a instanceof stdClass && $b instanceof stdClass
            ? graphDifferences(get_object_vars($a), get_object_vars($b), $pointer)
            : [sprintf('%s: a is %s, b is %s', $at, $describe($a), $describe($b))];
    }

    if (is_array($a) || is_array($b)) {
        if (! is_array($a) || ! is_array($b)) {
            return [sprintf('%s: a is %s, b is %s', $at, $describe($a), $describe($b))];
        }

        if (array_keys($a) !== array_keys($b)) {
            return [sprintf(
                '%s: a is keyed [%s], b is keyed [%s]',
                $at,
                implode(', ', array_map(strval(...), array_keys($a))),
                implode(', ', array_map(strval(...), array_keys($b))),
            )];
        }

        $differences = [];
        foreach ($a as $key => $value) {
            $differences = [
                ...$differences,
                ...graphDifferences($value, $b[$key], $pointer.'/'.str_replace(['~', '/'], ['~0', '~1'], (string) $key)),
            ];
        }

        return $differences;
    }

    return $a === $b ? [] : [sprintf('%s: a is %s, b is %s', $at, $describe($a), $describe($b))];
}

/**
 * WARM == COLD. Warm the fragment cache on `$before`, document `$after` against that warm cache, then
 * document `$after` again in a fresh cache directory, and hold the two to the same bytes AND the same
 * diagnostics.
 *
 * Both directions of the diagnostic comparison matter: a warm build reporting FEWER diagnostics is
 * the silent-degradation form, and one reporting MORE is just as wrong.
 *
 * Hands back the WARM result, so a caller can go on to pin what that build actually published —
 * equal-and-both-empty is equality that proves nothing.
 *
 * @param  callable(Router): void  $before  the route set the cache is warmed on
 * @param  callable(Router): void  $after  the route set both builds document
 * @param  callable(): TypeEngine|null  $engine
 */
function assertWarmEqualsCold(callable $before, callable $after, ?callable $engine = null): GenerationResult
{
    $warmDir = fragmentCacheDir('warm');
    $coldDir = null;

    try {
        localityBuild($before, $engine);

        // An unwritten cache makes the "warm" build a second cold one, and the row proves nothing.
        expect(glob($warmDir.'/*.json') ?: [])->not->toBeEmpty();

        $warm = localityBuild($after, $engine, $warmEngine);

        $coldDir = fragmentCacheDir('cold');
        $cold = localityBuild($after, $engine, $coldEngine);

        // A build that documented nothing would agree with any other build that documented nothing.
        expect($warm->document->toArray())->toHaveKey('paths')
            ->and($warm->document->toArray()['paths'])->not->toBeEmpty()
            ->and((new UirEmitter)->emit($warm->document))->toBe((new UirEmitter)->emit($cold->document))
            // The emitted bytes are a canonical PROJECTION of the document — component maps sorted, an
            // integer-valued float indistinguishable from the int — so equal bytes are not equal builds.
            // Overlays, transformers, lints and the differ all read the document in the shape below,
            // which is where a value restored in another type, or a bucket restored in another order,
            // actually shows. Not `toBe`: `===` reads two independently minted `{}` as different values
            // ({@see graphDifferences}, which keeps every distinction `===` makes but that one).
            ->and(graphDifferences($warm->document->toArray(), $cold->document->toArray()))->toBe([])
            ->and(diagnosticRecords($warm->diagnostics))->toBe(diagnosticRecords($cold->diagnostics));

        // …and the warm build really was warm. Every row shares at least one route with `$before`, so
        // it must reach the engine strictly less often than the cold build does.
        expect($warmEngine)->toBeInstanceOf(CountingTypeEngine::class)
            ->and($coldEngine)->toBeInstanceOf(CountingTypeEngine::class)
            ->and($warmEngine->analyzeCount)->toBeLessThan($coldEngine->analyzeCount);

        return $warm;
    } finally {
        removeFragmentCacheDir($warmDir);
        if ($coldDir !== null) {
            removeFragmentCacheDir($coldDir);
        }
    }
}

/**
 * Register a render callback on the booted exception handler and return the `CallableRef::symbol()` the
 * inferred-handler tier will analyse it under for a throw of `$exceptionType`, so a stub engine can be
 * scripted for exactly that key.
 */
function registerRenderCallback(Closure $callback, string $exceptionType): string
{
    /** @var object $handler */
    $handler = app(ExceptionHandler::class);
    $handler->renderable($callback);

    $function = new ReflectionFunction($callback);

    return (new CallableRef(
        (string) $function->getFileName(),
        null,
        null,
        $function->getStartLine(),
        $function->getParameters()[0]->getName(),
        ReceivedException::byRenderCallbacks($exceptionType),
    ))->symbol();
}

/**
 * Register a `respond()` callback on the booted exception handler and return the `CallableRef::symbol()` the
 * finalizer analyses it under for `$exceptionType`, so a stub engine can be scripted for exactly that key.
 */
function registerRespondCallback(callable $callback, string $exceptionType): string
{
    /** @var Handler $handler */
    $handler = app(ExceptionHandler::class);
    $handler->respondUsing($callback);

    return (new HandlerReflector($handler))->respondCallback()?->ref($exceptionType)->symbol() ?? '';
}

/**
 * Register an exception-map entry on the booted exception handler — `map($from, $to)` exactly as an
 * application writes it — and return the `CallableRef::symbol()` the translator analyses its mapper under
 * for a throw of `$thrown`, so a stub engine can be scripted for exactly that key. Empty for an entry with
 * nothing to analyse: a class-string target, or a mapper with no source.
 */
function registerExceptionMap(Closure|string $from, Closure|string|null $to, string $thrown): string
{
    /** @var Handler $handler */
    $handler = app(ExceptionHandler::class);
    $handler->map($from, $to);

    return (new HandlerReflector($handler))->mappingFor($thrown)?->ref($thrown)?->symbol() ?? '';
}

/**
 * Run one document lint over a raw document array and hand back what it reported. The completeness
 * lints share it rather than each re-rolling the draft → context wiring.
 *
 * @param  array<string, mixed>  $document
 * @return list<Diagnostic>
 */
function lintDiagnostics(DocumentTransformer $rule, array $document): array
{
    $collector = new DiagnosticCollector;
    $context = new DocumentContext(new DocumentConfig(key: 'd', info: ['title' => 'T', 'version' => '1']), 'doc:d', $collector);

    $rule->transform(new UirDocumentDraft($document), $context);

    return $collector->all();
}

/**
 * A minimal assembled document: operations keyed `METHOD /path`, webhooks keyed `METHOD name`, plus
 * the top-level tag declarations.
 *
 * @param  array<string, array<string, mixed>>  $operations
 * @param  list<array<string, mixed>>  $tags
 * @param  array<string, array<string, mixed>>  $webhooks
 * @return array<string, mixed>
 */
function lintDocument(array $operations, array $tags = [], array $webhooks = []): array
{
    $keyed = static function (array $nodes): array {
        $out = [];
        foreach ($nodes as $signature => $node) {
            [$method, $name] = explode(' ', $signature, 2);
            $out[$name][strtolower($method)] = $node;
        }

        return $out;
    };

    $document = ['info' => ['title' => 'T', 'version' => '1'], 'paths' => $keyed($operations)];
    if ($tags !== []) {
        $document['tags'] = $tags;
    }
    if ($webhooks !== []) {
        $document['webhooks'] = $keyed($webhooks);
    }

    return $document;
}

/**
 * Point the `default` document at the lint webhook fixtures, the way the shipped config documents it —
 * a directory relative to the application base path — by basing the app on the adapter package, so the
 * fixtures sit inside it exactly as `app/Webhooks` sits inside a real application.
 *
 * @param  callable(array<string, mixed>): array<string, mixed>|null  $then  further config to mutate
 * @return callable(array<string, mixed>): array<string, mixed>
 */
function withLintWebhooks(?callable $then = null): callable
{
    app()->setBasePath(dirname(__DIR__).'/php/laravel');

    return static function (array $raw) use ($then): array {
        $raw['webhooks'] = ['dir' => 'tests/Fixtures/Webhooks/Lint'];

        return $then === null ? $raw : $then($raw);
    };
}

/**
 * Wire `docuccino:watch` for a test: a scripted {@see BuildRunner} standing in for the subprocess, and
 * a command instance the runner can stop after `$builds` builds — so no test depends on delivering a
 * real interrupt to the worker it runs in.
 *
 * `$onBuild` runs before that check, with the 1-based build number, for a row that has to move a
 * watched file between builds.
 *
 * @param  (callable(int): void)|null  $onBuild
 */
function scriptWatch(int $builds, ?callable $onBuild = null): ScriptedBuildRunner
{
    $command = new WatchCommand;
    app()->instance(WatchCommand::class, $command);

    $runner = new ScriptedBuildRunner(static function (int $call) use ($builds, $command, $onBuild): void {
        if ($onBuild !== null) {
            $onBuild($call);
        }

        if ($call >= $builds) {
            // The loop's own stop flag, which only a signal handler otherwise writes.
            (function (): void {
                $this->stopping = true;
            })->call($command);
        }
    });

    app()->instance(BuildRunner::class, $runner);

    return $runner;
}

/**
 * The contract fixture with path items moved into `components.pathItems` and `$ref`ed from where they
 * stood. OAS permits that spelling at every path-item position, this repo's own downlevel emitter
 * inlines documents that use it, and a reader which does not follow it sees a path publishing nothing
 * at all — so the two spellings are held to producing one index.
 *
 * @param  list<string>  $keys  which entries to hoist; every one when empty
 * @param  'paths'|'webhooks'  $member
 * @return array<string, mixed>
 */
function contractWithReferencedPathItems(array $keys = [], string $member = 'paths'): array
{
    $document = loadFixture('contract.uir.json');

    /** @var array<string, mixed> $map */
    $map = $document[$member];
    $keys = $keys === [] ? array_map(strval(...), array_keys($map)) : $keys;

    foreach ($keys as $key) {
        $name = 'Shared'.preg_replace('/[^A-Za-z0-9]/', '', $key);

        $document['components']['pathItems'][$name] = $map[$key];
        $document[$member][$key] = ['$ref' => '#/components/pathItems/'.$name];
    }

    return $document;
}

/**
 * How a test names what an index holds, without naming a pointer: an operation's label, its stable id,
 * the parameters it inherited and the responses it documents. Everything a `$ref` must not change.
 *
 * @return array<string, mixed>
 */
function contractIndexShape(ContractIndex $index): array
{
    $shape = ['operations' => [], 'webhooks' => []];

    foreach ($index->operations() as $operation) {
        $shape['operations'][] = [
            $operation->label(),
            $operation->id,
            array_map(static fn (ContractParameter $p): string => $p->in.':'.$p->name, $operation->parameters),
            $operation->responseKeys(),
        ];
    }

    foreach ($index->webhooks() as $webhook) {
        $shape['webhooks'][] = [$webhook->label(), $webhook->id];
    }

    return $shape;
}

/**
 * A document whose one response schema is `$subject`, beside a chain Middle → Leaf that fails on a
 * string `n`, and a component nothing reaches.
 *
 * @param  array<string, mixed>  $subject
 * @param  array<string, mixed>  $extra  more components, by name
 */
function reachableDefsDocument(array $subject, array $extra = []): ContractIndex
{
    return ContractIndex::fromArray([
        'openapi' => '3.2.0',
        'info' => ['title' => 't', 'version' => '1'],
        'paths' => ['/things' => ['get' => ['responses' => ['200' => [
            'description' => 'ok',
            'content' => ['application/json' => ['schema' => $subject]],
        ]]]]],
        'components' => ['schemas' => [
            'Middle' => ['type' => 'object', 'properties' => ['leaf' => ['$ref' => '#/components/schemas/Leaf']]],
            'Leaf' => ['type' => 'object', 'properties' => ['n' => ['type' => 'integer']], 'required' => ['n']],
            'Unreached' => ['type' => 'object', 'properties' => ['z' => ['type' => 'string']]],
            ...$extra,
        ]],
    ]);
}

/** A validator that remembers the root schema of every check it is handed, and every document it resolves. */
function recordingSchemaValidators(): object
{
    return new class
    {
        /** @var list<mixed> */
        public array $roots = [];

        /** @var list<string> every document a validator had to go and find, in the order it did */
        public array $resolved = [];

        /** @var list<Validator> every validator the checks asked for, in the order they did */
        public array $validators = [];

        /** How many validators the checks asked for. */
        public int $created = 0;

        public function factory(): Closure
        {
            return function (): Validator {
                $this->created++;

                return $this->validators[] = new class($this) extends Validator
                {
                    public function __construct(private readonly object $recorder)
                    {
                        parent::__construct();

                        $this->setResolver(new class($recorder) extends SchemaResolver
                        {
                            public function __construct(private readonly object $recorder) {}

                            public function resolve(Uri $uri)
                            {
                                $this->recorder->resolved[] = (string) $uri;

                                return parent::resolve($uri);
                            }
                        });
                    }

                    public function validate($data, $schema, ?array $globals = null, ?array $slots = null): ValidationResult
                    {
                        $this->recorder->roots[] = $schema;

                        return parent::validate($data, $schema, $globals, $slots);
                    }
                };
            };
        }
    };
}

/**
 * The pointer segments of {@see reachableDefsDocument()}'s response schema.
 *
 * @return list<string>
 */
function reachableDefsSubject(): array
{
    return ['paths', '/things', 'get', 'responses', '200', 'content', 'application/json', 'schema'];
}

/**
 * Where the validator follows a `$ref`, stated from the validator rather than from anything that walks a
 * schema here: for every keyword that can hold one, a schema with `REF` standing where a reference would,
 * an instance that makes the validator read that place, and what it does with a reference there — true
 * where it follows it, false where it is part of a value, null where the validator reads no schema there
 * at all. Every map is entered through a name spelled like a keyword, which is where readers go wrong.
 *
 * @return array<string, array{mixed, mixed, bool|null}>
 */
function validatorReferencePositions(): array
{
    return [
        '$ref' => ['REF', 1, true],
        'contains' => [['contains' => 'REF'], [1], true],
        'prefixItems' => [['prefixItems' => ['REF']], [1], true],
        'items' => [['items' => 'REF'], [1], true],
        // Kept for 2019-09, and read only beside an `items` list, which 2020-12 no longer allows.
        'additionalItems' => [['prefixItems' => [true], 'additionalItems' => 'REF'], [1, 2], null],
        // Decoded only for draft-06 and draft-07.
        'contentSchema' => [['type' => 'string', 'contentMediaType' => 'application/json', 'contentSchema' => 'REF'], '{}', null],
        'dependencies' => [['dependencies' => ['default' => 'REF']], (object) ['default' => 1], true],
        'dependentSchemas' => [['dependentSchemas' => ['default' => 'REF']], (object) ['default' => 1], true],
        'propertyNames' => [['propertyNames' => 'REF'], (object) ['a' => 1], true],
        'properties' => [['properties' => ['default' => 'REF']], (object) ['default' => 1], true],
        'patternProperties' => [['patternProperties' => ['default' => 'REF']], (object) ['default' => 1], true],
        'additionalProperties' => [['additionalProperties' => 'REF'], (object) ['a' => 1], true],
        'if' => [['if' => 'REF', 'then' => false], 1, true],
        'then' => [['if' => true, 'then' => 'REF'], 1, true],
        'else' => [['if' => false, 'else' => 'REF'], 1, true],
        'anyOf' => [['anyOf' => ['REF']], 1, true],
        'allOf' => [['allOf' => ['REF']], 1, true],
        'oneOf' => [['oneOf' => ['REF']], 1, true],
        'not' => [['not' => 'REF'], 1, true],
        'unevaluatedProperties' => [['unevaluatedProperties' => 'REF'], (object) ['a' => 1], true],
        'unevaluatedItems' => [['unevaluatedItems' => 'REF'], [1], true],
        '$defs' => [['$ref' => '#/$defs/default', '$defs' => ['default' => 'REF']], 1, true],
        'definitions' => [['$ref' => '#/definitions/default', 'definitions' => ['default' => 'REF']], 1, true],
        // The validator's own vocabulary: a fallback schema per slot, and the slots a pragma sets for it.
        '$slots' => [['$slots' => ['default' => 'REF']], 1, true],
        '$pragma' => [['$pragma' => ['slots' => ['default' => 'REF']], '$slots' => ['default' => true]], 1, true],
        'const' => [['const' => 'REF'], 1, false],
        'enum' => [['enum' => ['REF']], 1, false],
        'default' => [['properties' => ['a' => ['default' => 'REF']]], (object) [], false],
        'example' => [['example' => 'REF'], 1, false],
        'examples' => [['examples' => ['REF']], 1, false],
        'x-extension' => [['x-extension' => 'REF'], 1, false],
    ];
}

/**
 * {@see ReachableDefs::closure()}'s lookup over a table of each def's references, answering false for a
 * name the table does not hold.
 *
 * @param  array<array-key, list<string>|null>  $reaches
 * @return Closure(string): (list<string>|false|null)
 */
function reachesFrom(array $reaches): Closure
{
    return static fn (string $name): array|false|null => array_key_exists($name, $reaches) ? $reaches[$name] : false;
}

/**
 * One of {@see validatorReferencePositions()}'s schemas, with a reference to `$pointer` standing at `REF`.
 */
function atReferencePosition(mixed $schema, string $pointer): mixed
{
    return json_decode(str_replace('"REF"', (string) json_encode(['$ref' => $pointer]), (string) json_encode($schema)), false);
}

/**
 * The contract-testing fixture: a small, provenance-carrying UIR document covering the shapes the
 * checker has to get right (a `$ref`'d component, a recursive one, a status range, a `default`, a
 * literal path beating a placeholder, a media type JSON Schema cannot check) — and, under `webhooks`,
 * the outbound half in the shape the producer emits, with one entry per way a delivery can only be
 * answered with a note.
 *
 * @param  callable(array<string, mixed>): array<string, mixed>|null  $mutate
 */
function contractIndex(?callable $mutate = null): ContractIndex
{
    $document = loadFixture('contract.uir.json');

    return ContractIndex::fromArray($mutate === null ? $document : $mutate($document));
}

/**
 * The ways one document can write `type: integer` without the word appearing on the node a reader
 * lands on: behind a component reference, behind either composition, and behind the `allOf` wrapper
 * the 3.0 downlevel emitter hoists a `$ref`'s siblings into. Each expects `#/components/schemas/PerPage`
 * to be an integer schema in the document under test.
 *
 * @return array<string, array{array<string, mixed>}>
 */
function contractSchemaSpellings(): array
{
    return [
        'a $ref' => [['$ref' => '#/components/schemas/PerPage']],
        'an anyOf' => [['anyOf' => [['type' => 'integer'], ['type' => 'null']]]],
        'a oneOf' => [['oneOf' => [['type' => 'integer'], ['type' => 'null']]]],
        'an allOf' => [['allOf' => [['type' => 'integer']]]],
        'a $ref hoisted into an allOf beside its siblings' => [['allOf' => [['$ref' => '#/components/schemas/PerPage']]]],
        'a $ref inside an anyOf' => [['anyOf' => [['$ref' => '#/components/schemas/PerPage'], ['type' => 'null']]]],
    ];
}

/**
 * The component schemas the parameter-coercion tests resolve against: one of each spelling a `type`
 * can hide behind — a plain component, an alias chain, an untyped enum, a list, an object, and a
 * composition that references its way back to itself.
 *
 * @return array<string, mixed>
 */
function contractSchemaDocument(): array
{
    return ['components' => ['schemas' => [
        'PerPage' => ['type' => 'integer', 'minimum' => 1],
        'PerPageAlias' => ['$ref' => '#/components/schemas/PerPage'],
        'UntypedSizes' => ['enum' => [10, 25, 1000]],
        'SizeList' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/PerPage']],
        'SizeFilter' => ['type' => 'object', 'properties' => ['size' => ['$ref' => '#/components/schemas/PerPage']]],
        'Cycle' => ['allOf' => [['$ref' => '#/components/schemas/Cycle']]],
    ]]];
}

/**
 * One operation documenting exactly the `responses` map given — the smallest thing that can be asked
 * which response a status resolves to.
 *
 * @param  array<array-key, mixed>  $responses
 */
function contractOperationDocumenting(array $responses): ContractOperation
{
    return ContractIndex::fromArray(['paths' => ['/a' => ['get' => ['responses' => $responses]]]])->operations()[0];
}

/**
 * One exchange, spelled the way a test reads best: everything optional but the three things that
 * decide which operation it is.
 *
 * @param  array<string, mixed>  $query
 * @param  array<string, list<string>>  $headers
 * @param  array<string, list<string>>  $responseHeaders
 * @param  array<array-key, mixed>|null  $requestForm
 */
function contractExchange(
    string $method,
    string $path,
    int $status = 200,
    string $responseBody = '',
    ?string $responseContentType = 'application/json',
    array $query = [],
    array $headers = [],
    string $requestBody = '',
    ?string $requestContentType = 'application/json',
    array $responseHeaders = [],
    bool $ambiguousEmptyRequestBody = false,
    ?array $requestForm = null,
    ?string $requestBodyUnread = null,
): Exchange {
    return new Exchange(
        method: $method,
        path: $path,
        status: $status,
        query: $query,
        headers: $headers,
        requestBody: $requestBody,
        requestContentType: $requestContentType,
        requestForm: $requestForm,
        requestBodyUnread: $requestBodyUnread,
        ambiguousEmptyRequestBody: $ambiguousEmptyRequestBody,
        responseBody: $responseBody,
        responseContentType: $responseContentType,
        responseHeaders: $responseHeaders,
    );
}

/**
 * Check one exchange against the contract fixture, optionally mutating the document first.
 *
 * @param  callable(array<string, mixed>): array<string, mixed>|null  $mutate
 */
function checkContract(Exchange $exchange, ?callable $mutate = null): CheckResult
{
    return (new ContractChecker(contractIndex($mutate)))->check($exchange);
}

/**
 * The contract whose request bodies are FORMS: a required `multipart/form-data` upload, an optional
 * `application/x-www-form-urlencoded` replace, and a JSON operation beside them so one check can be
 * asked the same question about all three.
 *
 * A fixture of its own rather than two more operations in the shared contract document: that one is the
 * source of truth for a dozen counted assertions, and a population added to it moves every one of them
 * without saying anything about forms.
 *
 * @param  callable(array<string, mixed>): array<string, mixed>|null  $mutate
 */
function formContractIndex(?callable $mutate = null): ContractIndex
{
    $document = loadFixture('contract-forms.uir.json');

    return ContractIndex::fromArray($mutate === null ? $document : $mutate($document));
}

/**
 * Check one exchange against {@see formContractIndex()}.
 *
 * @param  callable(array<string, mixed>): array<string, mixed>|null  $mutate
 */
function checkFormContract(Exchange $exchange, ?callable $mutate = null): CheckResult
{
    return (new ContractChecker(formContractIndex($mutate)))->check($exchange);
}

/**
 * A document stating `$openapi` whose `GET /a` responds with `$schema`, beside `$components`.
 *
 * @param  array<string, mixed>  $schema
 * @param  array<string, mixed>  $components
 * @return array<string, mixed>
 */
function versionedContract(string $openapi, array $schema, array $components = []): array
{
    return [
        'openapi' => $openapi,
        'info' => ['title' => 'API', 'version' => '1.0.0'],
        'paths' => ['/a' => ['get' => ['responses' => ['200' => [
            'description' => 'OK',
            'content' => ['application/json' => ['schema' => $schema]],
        ]]]]],
        'components' => ['schemas' => $components === [] ? new stdClass : $components],
    ];
}

/**
 * `$body` as the response to `GET /a` in `$document`, read from its JSON text as an artifact is.
 *
 * @param  array<string, mixed>  $document
 */
function checkVersionedResponse(array $document, string $body): Outcome
{
    $index = ContractIndex::fromJson((string) json_encode($document));

    return (new ContractChecker($index))->check(contractExchange('GET', '/a', responseBody: $body))->response
        ?? throw new RuntimeException('GET /a matched no operation.');
}

/**
 * Check one dispatched payload against the fixture's webhook of that name — its first documented
 * method, which is the only one for every name but `invoice.voided`.
 *
 * @param  callable(array<string, mixed>): array<string, mixed>|null  $mutate
 */
function checkDelivery(string $name, string $payload, ?callable $mutate = null): Outcome
{
    $index = contractIndex($mutate);

    return (new ContractChecker($index))->delivery($index->webhooksNamed($name)[0], $payload);
}

/**
 * Two documents over the one versioned workbench route: the version the code IS, and the version before
 * the rename shipped. Shared because the document suite and the contract suite have to be looking at
 * exactly the same pair — a contract test asserting against a bag the document test never built would
 * prove nothing about the documents anyone ships.
 *
 * The version is `info.version` and nothing else: `api_version` declares only that the document IS one.
 *
 * @return array<string, array<string, mixed>>
 */
function versionedFormDocuments(): array
{
    $shared = [
        'routes' => ['include' => ['api/versioned-forms']],
        'error_responses' => 'none',
        'api_version' => ['changes' => ['workbench/app/Api/Versions']],
    ];

    return [
        'v2026-09-01' => [...$shared, 'info' => ['title' => 'Forms API', 'version' => '2026-09-01']],
        'v2026-06-01' => [...$shared, 'info' => ['title' => 'Forms API', 'version' => '2026-06-01']],
    ];
}

/**
 * One document's `FormData`, built with the changes in `$dir` applied.
 *
 * @return array<string, mixed>
 */
function versionedFormSchema(string $dir): array
{
    versioningDiagnostics($dir);

    /** @var array<string, mixed> $schema */
    $schema = generateDocument(key: 'v')->document->toArray()['components']['schemas']['FormData'];

    return $schema;
}

/**
 * The two shapes `POST /api/articles` publishes for one class: the body a client sends, and the
 * article it gets back — the honest fixture for anything that has to resolve one of a class's two
 * published shapes, since the two carry different identities and spell the same field differently.
 *
 * @return array{request: array<string, mixed>, response: array<string, mixed>}
 */
function versionedArticleSchemas(string $dir): array
{
    versioningDiagnostics($dir, route: 'api/articles');

    /** @var array<string, array<string, mixed>> $schemas */
    $schemas = generateDocument(key: 'v')->document->toArray()['components']['schemas'];

    return ['request' => $schemas['ArticleRequest'], 'response' => $schemas['Article']];
}

/**
 * The parameters `GET /api/versioned-search` declares ITSELF, with the changes in `$dir` applied — the
 * version header is published as a `$ref` into `components.parameters`, and a parameter rename can only
 * address the ones written on the operation.
 *
 * @return list<array<string, mixed>>
 */
function versionedSearchParameters(?string $dir): array
{
    versioningDiagnostics($dir, route: 'api/versioned-*');

    /** @var list<array<string, mixed>> $parameters */
    $parameters = generateDocument(key: 'v')->document->toArray()['paths']['/api/versioned-search']['get']['parameters'];

    return array_values(array_filter($parameters, static fn (array $parameter): bool => isset($parameter['name'])));
}

/**
 * The parameters `GET /api/versioned-forms/{formId}` declares, as `<in>:<name>` in the order the
 * document states them. That operation carries one parameter in every location OpenAPI has, so a verb
 * that moves three of them and refuses the fourth is read against a document rather than against its
 * own idea of a location. The version header is a `$ref` and states no name, so it is not one of these.
 *
 * @return list<string>
 */
function versionedLocateParameters(?string $dir): array
{
    versioningDiagnostics($dir, route: 'api/versioned-forms/*');

    /** @var list<array<string, mixed>> $parameters */
    $parameters = generateDocument(key: 'v')->document->toArray()['paths']['/api/versioned-forms/{formId}']['get']['parameters'];

    $declared = [];
    foreach ($parameters as $parameter) {
        $name = $parameter['name'] ?? null;
        $in = $parameter['in'] ?? null;

        if (is_string($name) && is_string($in)) {
            $declared[] = $in.':'.$name;
        }
    }

    return $declared;
}

/**
 * The stub engine plus the two versioned FormRequests' `rules()` as it would recover them — constant
 * array shapes, never executed.
 *
 * Shared because three suites need the same two: the rename verbs over a REQUEST body and over a QUERY
 * parameter are the same recovery read at two positions (a GET verb's rules land as parameters, a POST
 * verb's as a body), and a suite that scripted only its own half would be asserting against a document
 * the other half never built.
 */
function bindVersionedRequestEngine(): void
{
    $location = new SourceLocation('');

    app()->instance(TypeEngine::class, WorkbenchEngine::make(analysisOverrides: [
        SearchFormsRequest::class.'::rules' => new ActionAnalysis(returns: [new ReturnSite(new ArrayShapeT([
            new ArrayShapeField('search', new LiteralT('nullable|string|max:100')),
            new ArrayShapeField('trace_id', new LiteralT('nullable|string')),
        ]), $location)]),
        StoreVersionedFormRequest::class.'::rules' => new ActionAnalysis(returns: [new ReturnSite(new ArrayShapeT([
            new ArrayShapeField('title', new LiteralT('required|string|max:100')),
        ]), $location)]),
    ]));
}

/**
 * Two documents over the versioned forms CREATE route and the versioned SEARCH one: the version the code
 * is, and the version before `title` and `search` were called `name` and `q`.
 *
 * A history of its own for the request half of the wire, so the response suite's assertions stay about
 * the response — and one bag rather than two, because the two routes are the two positions one
 * FormRequest recovery lands at and a per-version contract check has to see both.
 *
 * @return array<string, array<string, mixed>>
 */
function versionedRequestDocuments(): array
{
    $shared = [
        'routes' => ['include' => ['api/versioned-forms', 'api/versioned-search']],
        'error_responses' => 'none',
        'api_version' => ['changes' => ['workbench/app/Api/RequestVersions']],
    ];

    return [
        'r2026-09-01' => [...$shared, 'info' => ['title' => 'Forms API', 'version' => '2026-09-01']],
        'r2026-06-01' => [...$shared, 'info' => ['title' => 'Forms API', 'version' => '2026-06-01']],
    ];
}

/**
 * Two documents over the one versioned ENTRIES route, the same way {@see versionedFormDocuments()} is
 * two over the forms one: the version the code is, and the version before `submittedAt` stopped being
 * guaranteed. A history of its own, over its own shape, so the rename suite's assertions stay about
 * the rename.
 *
 * @return array<string, array<string, mixed>>
 */
function versionedEntryDocuments(): array
{
    $shared = [
        'routes' => ['include' => ['api/versioned-entries']],
        'error_responses' => 'none',
        'api_version' => ['changes' => ['workbench/app/Api/EntryVersions']],
    ];

    return [
        'e2026-09-01' => [...$shared, 'info' => ['title' => 'Forms API', 'version' => '2026-09-01']],
        'e2026-06-01' => [...$shared, 'info' => ['title' => 'Forms API', 'version' => '2026-06-01']],
    ];
}

/**
 * The one version-header declaration a versioned document publishes, read where the document publishes
 * it: `components.parameters`, which every operation `$ref`s. Shared so a suite asserting on the header
 * cannot quietly go on reading an inline copy that is no longer there.
 *
 * @param  array<string, mixed>  $document
 * @return array<string, mixed>
 */
function versionHeaderComponent(array $document, string $name = 'XApiVersion'): array
{
    $components = $document['components'] ?? [];
    $parameters = is_array($components) ? ($components['parameters'] ?? []) : [];
    $declaration = is_array($parameters) ? ($parameters[$name] ?? []) : [];

    return is_array($declaration) ? $declaration : [];
}

/**
 * The media type one versioned-forms operation publishes its 200 under — where an example a consumer
 * would copy stands, beside the schema it has to satisfy.
 *
 * @param  array<string, mixed>  $document
 * @return array<string, mixed>
 */
function versionedFormMedia(array $document, string $path = '/api/versioned-forms'): array
{
    $paths = $document['paths'] ?? [];
    $item = is_array($paths) ? ($paths[$path] ?? []) : [];
    $operation = is_array($item) ? ($item['get'] ?? []) : [];
    $responses = is_array($operation) ? ($operation['responses'] ?? []) : [];
    $response = is_array($responses) ? ($responses['200'] ?? []) : [];
    $content = is_array($response) ? ($response['content'] ?? []) : [];
    $media = is_array($content) ? ($content['application/json'] ?? []) : [];

    return is_array($media) ? $media : [];
}

/**
 * The `$ref`s one operation's parameter list carries, in the order it states them.
 *
 * @param  array<string, mixed>  $document
 * @return list<string>
 */
function parameterRefs(array $document, string $path = '/api/versioned-forms', string $method = 'get'): array
{
    $paths = $document['paths'] ?? [];
    $item = is_array($paths) ? ($paths[$path] ?? []) : [];
    $operation = is_array($item) ? ($item[$method] ?? []) : [];
    $parameters = is_array($operation) ? ($operation['parameters'] ?? []) : [];

    $refs = [];
    foreach (is_array($parameters) ? $parameters : [] as $parameter) {
        $ref = is_array($parameter) ? ($parameter['$ref'] ?? null) : null;

        if (is_string($ref)) {
            $refs[] = $ref;
        }
    }

    return $refs;
}

/**
 * The versioning diagnostics one document raises with its changes read out of `$dir`, plus the
 * `attribute.unreadable` the vocabulary shares with every other attribute. Declares the document bag it
 * needs, so a case is one directory and one version rather than a config block copied per test.
 *
 * `$route` is the one route the document covers. It is a parameter rather than a constant because a
 * verb naming a REQUEST body needs a route that has one, and the versioned-forms list does not.
 *
 * @return list<Diagnostic>
 */
function versioningDiagnostics(?string $dir, string $version = '2026-06-01', string $route = 'api/versioned-forms'): array
{
    setDocuments([
        'v' => [
            'info' => ['title' => 'Forms API', 'version' => $version],
            'routes' => ['include' => [$route]],
            'error_responses' => 'none',
            'api_version' => $dir === null ? [] : ['changes' => [$dir]],
        ],
    ]);

    return array_values(array_filter(
        generateDocument(key: 'v')->diagnostics,
        static fn (Diagnostic $diagnostic): bool => str_starts_with($diagnostic->code, 'versioning.')
            || $diagnostic->code === 'attribute.unreadable',
    ));
}

/**
 * Where {@see workbenchContract()} writes one document's artifact. Named for the document as well as the
 * process, so a suite holding two at once — two API versions of one route set — does not have the second
 * overwrite the first. Stated once because the tests that corrupt or delete an artifact need the same
 * answer the writer used.
 */
function workbenchContractPath(string $key = 'default'): string
{
    return sys_get_temp_dir().'/docuccino-contract-'.$key.'-'.getmypid().'.uir.json';
}

/**
 * Emit one workbench document as UIR into a temp file and point the contract assertions at it. The one
 * place the Laravel-side contract tests get a real artifact: a real build of the real workbench through
 * the real emitter, not a document written by hand to suit the assertion.
 *
 * The artifact lands at {@see workbenchContractPath()}.
 *
 * `$bindEngine` is how a suite whose document needs more than the default stub gets it: the engine has
 * to be the one the DOCUMENT was built with, so passing the binder keeps the artifact and the
 * assertions looking at one build rather than at two.
 *
 * @param  callable(): void|null  $bindEngine
 */
function workbenchContract(?callable $mutateConfig = null, string $key = 'default', ?callable $bindEngine = null): string
{
    ($bindEngine ?? bindStubEngine(...))();

    $path = workbenchContractPath($key);
    file_put_contents($path, (new UirEmitter)->emit(generateDocument($mutateConfig, $key)->document));

    ApiContract::using($path);
    ApiContract::forDocument($key);

    return $path;
}

/**
 * The same artifact with the workbench's webhook directory configured, so the contract assertions read
 * an outbound half built by the real producer rather than one written to suit them.
 */
function workbenchWebhookContract(): string
{
    app()->setBasePath(dirname(__DIR__).'/php/laravel');

    return workbenchContract(static function (array $raw): array {
        $raw['webhooks'] = ['dir' => 'workbench/app/Webhooks'];

        return $raw;
    });
}

/**
 * A `TestResponse` for an exchange that never went through the router, so a contract test can pin the
 * exact request and response it is asserting about.
 *
 * @param  array<string, string|list<string>>  $headers  response headers
 * @param  array<string, string>  $requestHeaders
 * @return TestResponse<Response>
 */
function contractResponse(
    string $method,
    string $uri,
    int $status = 200,
    string $body = '',
    array $headers = ['Content-Type' => 'application/json'],
    string $requestBody = '',
    array $requestHeaders = [],
): TestResponse {
    $server = [];
    foreach ($requestHeaders as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }

    if ($requestBody !== '') {
        $server['CONTENT_TYPE'] = $requestHeaders['Content-Type'] ?? 'application/json';
    }

    $request = Request::create($uri, $method, [], [], [], $server, $requestBody);

    return TestResponse::fromBaseResponse(new Response($body, $status, $headers), $request);
}

/**
 * The warnings a callable triggers, and nothing else. The contract assertions surface a "passed, but"
 * note on PHPUnit's warning channel, which is a channel and not a return value — so a test that wants to
 * read one has to stand in front of the runner's own handler for the length of the call.
 *
 * Restored in a `finally`: leaving a handler installed would make every later test in the process report
 * this one's warnings.
 *
 * @return list<string>
 */
function warningsRaisedBy(callable $callable): array
{
    $warnings = [];

    set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
        $warnings[] = $message;

        return true;
    }, E_USER_WARNING);

    try {
        $callable();
    } finally {
        restore_error_handler();
    }

    return $warnings;
}

/**
 * A directory of this process's own, under the gitignored build tree, for a coverage-log fixture. Each
 * one carries the pid and eight random bytes, so two parallel workers running the same test never share
 * a fixture — and so the sweep below can only ever be taking away its own caller's.
 */
function coverageFixtureDir(string $slug): string
{
    $directory = dirname(__DIR__).'/build/tests/coverage-'.$slug.'-'.getmypid().'-'.bin2hex(random_bytes(8));
    mkdir($directory, 0755, true);

    return $directory;
}

/**
 * Remove a {@see coverageFixtureDir()} directory and everything under it.
 *
 * Two rules, and both of them are why this is here rather than written out per suite. It refuses any
 * path that is not under the build tree this process made, because a recursive delete pointed at the
 * wrong root is not a test failure but an incident. And it asks `is_link()` BEFORE `is_dir()`, because
 * `is_dir()` answers true for a link to a directory: a sweep that asked the other way round would
 * follow a planted link straight out of the fixture and start deleting whatever it pointed at.
 */
function removeCoverageFixture(string $directory): void
{
    $root = dirname(__DIR__).'/build/tests/';

    if (! str_starts_with($directory, $root) || ! is_dir($directory) || is_link($directory)) {
        return;
    }

    // A fixture that proved a directory cannot be read has to be removable afterwards, and the mode is
    // safe to put back here: nothing reaches this line that is not under the build tree this made.
    @chmod($directory, 0755);

    foreach ((array) @scandir($directory) as $entry) {
        if (! is_string($entry) || $entry === '.' || $entry === '..') {
            continue;
        }

        $path = $directory.'/'.$entry;

        if (is_link($path) || ! is_dir($path)) {
            @unlink($path);

            continue;
        }

        removeCoverageFixture($path);
    }

    @rmdir($directory);
}

/**
 * Every ordering of a list, for a test that has to prove an answer does not depend on one.
 *
 * @param  list<string>  $items
 * @return list<list<string>>
 */
function permutationsOf(array $items): array
{
    if (count($items) <= 1) {
        return [$items];
    }

    $orders = [];
    foreach ($items as $index => $item) {
        $rest = $items;
        unset($rest[$index]);

        foreach (permutationsOf(array_values($rest)) as $order) {
            $orders[] = [$item, ...$order];
        }
    }

    return $orders;
}

/**
 * The lint rules core ships: everything under `Lint/` that is a document transformer. The neighbours in
 * there are options objects and pure helpers, so implementing the contract is what makes one a rule —
 * no list, and a helper that grows into a lint is caught the day it does.
 *
 * @return list<string>
 */
function shippedLints(): array
{
    $lints = [];

    foreach ((array) glob(dirname(__DIR__).'/php/core/src/Lint/*.php') as $file) {
        $class = 'Docuccino\Core\Lint\\'.basename((string) $file, '.php');

        // A lint is something a document registers, so the contract every one of them implements is not one.
        $reflection = new ReflectionClass($class);
        if ($reflection->isInstantiable() && $reflection->implementsInterface(DocumentTransformer::class)) {
            $lints[] = $class;
        }
    }

    sort($lints);

    return $lints;
}

/**
 * Convert a spatie Data class at a NESTED depth through a DataSchema carrying the given global wrap,
 * returning its component schema and the diagnostics the conversion raised. Nested, because the wrap
 * question this answers is only ever asked of a property.
 *
 * @param  DType|null  $things  the declared type of the collection property; a list of the item class by default
 * @return array{schema: array<string, mixed>, codes: list<string>, diagnostics: array<string, Diagnostic>}
 */
function convertNestedWrap(string $fqcn, ?string $wrap, ?DType $things = null): array
{
    $item = NestedWrapItemData::class;

    $engine = new StubTypeEngine(classes: [
        $fqcn => new ClassMetadata($fqcn, [
            new PropertyMetadata(
                'things',
                $things ?? new ListT(new ClassT($item)),
            ),
        ]),
        $item => new ClassMetadata($item, [
            new PropertyMetadata('label', ScalarT::string()),
        ]),
    ]);

    $components = new ComponentRegistry;
    $converter = new SchemaConverter(
        [new DataSchema(
            wrap: new WrapResolver($wrap),
        ), ...DefaultTypeMappers::all()],
        $engine,
        $components,
    );

    // A property, never the root: the root envelope is a different question with a different answer.
    $converter->toSchema(new ListT(new ClassT($fqcn)));

    $schemas = $components->snapshot()['schemas'] ?? [];
    $short = substr($fqcn, strrpos($fqcn, '\\') + 1);

    $byCode = [];
    foreach ($components->diagnostics() as $diagnostic) {
        $byCode[$diagnostic->code] = $diagnostic;
    }

    return [
        'schema' => $schemas[$short] ?? [],
        'codes' => array_map(static fn ($d): string => $d->code, $components->diagnostics()),
        'diagnostics' => $byCode,
    ];
}

/**
 * Boot spatie's own shipped `data` config with the given wrap, for a test that renders a Data object
 * through the real laravel-data. Read from the vendor file rather than restated here, so a default the
 * package changes cannot silently diverge from what these tests assume.
 */
function bootLaravelData(?string $wrap): void
{
    $defaults = require dirname(__DIR__).'/vendor/spatie/laravel-data/config/data.php';

    config()->set('data', [...$defaults, 'wrap' => $wrap]);
}

/**
 * A build of {@see PageController}'s two routes — the page returned, and the page named by `#[Response]`
 * — with the engine answering `$classes` and the returned action answering `$returns`.
 *
 * @param  array<string, ClassMetadata>  $classes
 * @param  list<ReturnSite>  $returns
 */
function selfUnwrappedPageBuild(array $classes, array $returns): GenerationResult
{
    $engine = static fn (): TypeEngine => WorkbenchEngine::make(
        classOverrides: $classes,
        analysisOverrides: [PageController::class.'::index' => new ActionAnalysis(returns: $returns)],
    );

    return localityBuild(static function (Router $router): void {
        $router->get('api/zz-pages', [PageController::class, 'index']);
        $router->get('api/zz-declared', [PageController::class, 'declared']);
    }, $engine);
}

/**
 * Both {@see selfUnwrappedPageBuild()} routes publish the page as its own component at the root, with
 * its descriptions — the body the server sends, which is checked against a real render rather than
 * restated — and nothing reports the envelope as unsettled.
 */
function expectSelfUnwrappedPage(GenerationResult $result): void
{
    $document = $result->document->toArray();
    $wire = AuthorPageData::page([new AuthorData('a', 'a@example.com')], new PageMetaData(1, 1))
        ->toResponse(request())->getData(true);
    $component = $document['components']['schemas']['AuthorPageData'];

    expect(array_keys($wire))->toBe(['data', 'meta'])
        ->and(array_keys($component['properties']))->toBe(array_keys($wire))
        ->and($component['properties']['data']['description'])->toBe('The authors on this page.')
        ->and($component['properties']['meta']['description'])->toBe('Where this page sits in the whole list.')
        ->and(diagnosticsCoded($result->diagnostics, 'spatie-data.root-wrap-unsettled'))->toBe([]);

    foreach (['/api/zz-pages', '/api/zz-declared'] as $path) {
        $schema = $document['paths'][$path]['get']['responses']['200']['content']['application/json']['schema'];
        unset($schema['x-docuccino']);

        expect($schema)->toBe(['$ref' => '#/components/schemas/AuthorPageData']);
    }
}

/**
 * Every change one schema comparison reports, as `code` plus `!` where it is breaking, sorted so the
 * assertion pins the finding rather than the order the comparator's arms happen to run in. Shared
 * because the three decision tables are three halves of one comparison: a helper per table is three
 * copies of one body, and the third to be written is the one that goes quietly out of step.
 *
 * @param  array<string, mixed>|bool  $old
 * @param  array<string, mixed>|bool  $new
 * @return list<string>
 */
function schemaDiffCodes(array|bool $old, array|bool $new, bool $request): array
{
    $codes = array_map(
        static fn ($change): string => $change->code.($change->breaking ? '!' : ''),
        (new SchemaComparator)->compare($old, $new, 'S', 'sch:v1:0000000000000000', $request),
    );

    sort($codes);

    return $codes;
}

/**
 * Which keywords two sides disagree about: the ones the source of truth knows and nobody decided, and
 * the ones a decision exists for that it does not know. Both are a decision nobody made — one silently
 * unread, one silently unreachable.
 *
 * @param  list<string>  $known
 * @param  list<string>  $decided
 * @return array{list<string>, list<string>}
 */
function decisionGaps(array $known, array $decided): array
{
    return [
        array_values(array_diff($known, $decided)),
        array_values(array_diff($decided, $known)),
    ];
}

/**
 * A heading's anchor, the way github-slugger — which both Starlight and GitHub use — makes one: the
 * rendered text, lower-cased, with everything but letters, digits, spaces, `_` and `-` dropped, and
 * spaces hyphenated. No leading/trailing trim and no `-1`/`-2` disambiguator, because the slugger adds
 * neither on a first occurrence.
 *
 * Shared because two guards resolve links against docs-page anchors — the site-wide one and the
 * diagnostics reference's — and two implementations of one slugger disagree the moment a heading uses
 * a character they read differently. They already did: one kept `_` and non-ASCII letters and the other
 * stripped both, latent only because no heading had reached for either yet.
 */
function docsAnchorSlug(string $heading): string
{
    $text = str_replace(['&amp;', '&lt;', '&gt;', '&quot;', '&#39;', '&nbsp;'], ['&', '<', '>', '"', "'", ' '], $heading);
    // The rendered text, not the markup: inline code, links and emphasis all contribute their contents.
    $text = (string) preg_replace('/`([^`]*)`/', '$1', $text);
    $text = (string) preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $text);
    $text = (string) preg_replace('/\*{1,3}/', '', $text);
    $text = mb_strtolower(trim($text));

    return str_replace(' ', '-', (string) preg_replace('/[^\p{L}\p{N} _-]+/u', '', $text));
}

/**
 * The `documents` bag for `$versions` documents over the whole workbench route set, differing in
 * every fact the shared fragment key drops: the document key, and the four config keys
 * `DocumentConfig::fragmentHash()` excludes — `info`, `api_version`, `export` and `viewer`. What an
 * application serving several live API versions looks like, and the population one stored fragment
 * now has to answer for.
 *
 * Every one of them, because a version set that varies only some of them is a fixture the tests
 * reading it are SILENT outside: nothing else keys those documents apart, so a build that reads one
 * of the untouched ones at route scope is handed the first version's answer for all of them with
 * every assertion still green. {@see sharedVersionUnkeyedFacts()} is what holds this list to the
 * exclusion set core states.
 *
 * @return array<string, array<string, mixed>>
 */
function sharedVersionDocuments(int $versions): array
{
    $base = documentSettings('default');
    $documents = [];

    for ($v = 1; $v <= $versions; $v++) {
        $key = 'edition-'.str_repeat('x', $v);

        $documents[$key] = [
            ...$base,
            'info' => ['title' => 'Edition '.$v, 'version' => $v.'.0.0', 'description' => 'the '.$v.'th'],
            'api_version' => ['header' => 'X-Api-Version-'.$v],
            'export' => ['path' => 'docs/edition-'.$v.'.json'],
        ];

        // The fifth is set where it is READ from: a `viewer` bag lives in the framework's own config
        // file and never in the build settings, so a bag written into the array above would not reach
        // `DocumentConfig::$viewer` at all.
        config()->set('docuccino.documents.'.$key.'.viewer', ['route' => '/docs/edition-'.$v]);
    }

    return $documents;
}

/**
 * What each document of {@see sharedVersionDocuments()} says for every fact a fragment is not keyed
 * on — document key included, since it is not a config key at all — so a test can assert the fixture
 * really does tell its versions apart by all of them.
 *
 * @param  array<string, array<string, mixed>>  $documents
 * @return array<string, array<string, mixed>> fact name → document key → what that document says
 */
function sharedVersionUnkeyedFacts(array $documents): array
{
    $facts = ['key' => [], 'info' => [], 'api_version' => [], 'export' => [], 'viewer' => []];

    foreach ($documents as $key => $document) {
        $facts['key'][$key] = ['key' => $key];
        $facts['info'][$key] = Hydrate::map($document['info'] ?? null);
        $facts['api_version'][$key] = Hydrate::map($document['api_version'] ?? null);
        $facts['export'][$key] = Hydrate::map($document['export'] ?? null);
        $facts['viewer'][$key] = ViewerConfig::for($key);
    }

    return $facts;
}

/**
 * Every UIR node id the emitted document publishes, in document order — the whole of what a shared
 * fragment could leak from one document into another.
 *
 * @return list<string>
 */
function publishedNodeIds(UirDocument $document): array
{
    $ids = [];
    $node = $document->toArray();

    array_walk_recursive(
        $node,
        static function (mixed $value, int|string $key) use (&$ids): void {
            if ($key === 'id' && is_string($value) && preg_match('/^(op|par|res|sch):v\d+:/', $value) === 1) {
                $ids[] = $value;
            }
        },
    );

    return $ids;
}

/**
 * Diagnostics flattened to comparable lines — severity, code, route and message — so a warm build can
 * be held to reporting what a cold one reported rather than merely reporting the same number of things.
 *
 * @param  list<Diagnostic>  $diagnostics
 * @return list<string>
 */
function diagnosticLines(array $diagnostics): array
{
    return array_map(
        static fn (Diagnostic $d): string => $d->severity->value.'|'.$d->code.'|'.($d->routeSignature ?? '').'|'.$d->message,
        $diagnostics,
    );
}

/** How many fragments a cache directory is holding. */
function fragmentCount(string $dir): int
{
    return count(glob($dir.'/*.json') ?: []);
}

/**
 * Extensions declared OUTSIDE every package this product ships — written to a temp file so the
 * composer manifest walk above them finds none, which is what an application's own extension looks
 * like from here. {@see applicationOwnedExtension()} is a named one and
 * {@see applicationOwnedAnonymousTransformer()} an anonymous one, because PHP names an anonymous
 * class after the interface it implements and that interface is ours: the two together are what
 * separates reading ownership off the FILE from reading it off the namespace.
 */
function requireApplicationOwnedExtensions(): void
{
    if (class_exists('DocuccinoTestApplicationOwnedExtension', false)) {
        return;
    }

    $file = sys_get_temp_dir().'/DocuccinoTestApplicationOwnedExtensions.php';
    file_put_contents($file, <<<'SOURCE'
        <?php

        final class DocuccinoTestApplicationOwnedExtension implements Docuccino\Core\Extensions\Contracts\OperationExtension
        {
            public function phase(): Docuccino\Core\Extensions\Contracts\OperationPhase
            {
                return Docuccino\Core\Extensions\Contracts\OperationPhase::Overrides;
            }

            public function handle(Docuccino\Core\Draft\OperationDraft $operation, Docuccino\Core\Extensions\Context\RouteContext $context): void
            {
                $operation->setSummary('written by the application', Docuccino\Core\Patch\Contribution::config());
            }
        }

        function docuccinoTestApplicationOwnedTransformer(): Docuccino\Core\Extensions\Contracts\DocumentTransformer
        {
            return new class implements Docuccino\Core\Extensions\Contracts\DocumentTransformer
            {
                public function transform(Docuccino\Core\Extensions\Document\UirDocumentDraft $document, Docuccino\Core\Extensions\Context\DocumentContext $context): void {}
            };
        }
        SOURCE);

    require_once $file;
}

/** A named operation extension an application wrote. */
function applicationOwnedExtension(): OperationExtension
{
    requireApplicationOwnedExtensions();

    /** @var OperationExtension */
    return new DocuccinoTestApplicationOwnedExtension;
}

/** An ANONYMOUS document transformer an application wrote — PHP calls it one of ours. */
function applicationOwnedAnonymousTransformer(): DocumentTransformer
{
    requireApplicationOwnedExtensions();

    return docuccinoTestApplicationOwnedTransformer();
}

/**
 * Every top-level key one document's raw configuration bag may carry, sorted — read off the two
 * shipped files rather than listed anywhere. The build settings come from `docuccino.yaml` with its
 * commented options live ({@see DeclaredSettings}, because a commented option is still an option),
 * and the framework file contributes the one document member it owns
 * ({@see ConfigSplit::FRAMEWORK_KEYS}). Their union is the whole domain, which is what a guard over a
 * hand-written bag has to be held to.
 *
 * @return list<string>
 */
function shippedDocumentSettingKeys(): array
{
    $keys = [];
    $collect = static function (array $paths) use (&$keys): void {
        foreach ($paths as $path) {
            $segments = explode('.', $path);
            if (count($segments) === 3 && $segments[0] === 'documents' && $segments[1] === '*') {
                $keys[$segments[2]] = true;
            }
        }
    };

    $collect(DeclaredSettings::shipped());
    $collect(ConfigSplit::FRAMEWORK_KEYS);

    $keys = array_keys($keys);
    sort($keys);

    return $keys;
}

/**
 * A document transformer declared in a directory of the test's own, under a composer.json naming
 * $package. Ownership is decided by the package above an extension's FILE, so this is the only way to
 * ask the trust gate about a package name it has never seen.
 *
 * One process may declare a class once, so the class name carries the package it was written for and
 * a second call for the same package hands back another instance of the same class.
 */
function packageOwnedExtension(string $package): DocumentTransformer
{
    $suffix = substr(hash('sha256', $package), 0, 12);
    $class = 'DocuccinoTestPackageOwnedExtension'.$suffix;

    if (! class_exists($class, false)) {
        $dir = sys_get_temp_dir().'/docuccino-package-'.$suffix.'-'.getmypid();
        @mkdir($dir.'/src', 0777, true);
        file_put_contents($dir.'/composer.json', json_encode(['name' => $package], JSON_THROW_ON_ERROR));
        file_put_contents($dir.'/src/'.$class.'.php', <<<SOURCE
            <?php

            final class {$class} implements Docuccino\Core\Extensions\Contracts\DocumentTransformer
            {
                public function transform(Docuccino\Core\Extensions\Document\UirDocumentDraft \$document, Docuccino\Core\Extensions\Context\DocumentContext \$context): void {}
            }
            SOURCE);

        require_once $dir.'/src/'.$class.'.php';
    }

    /** @var DocumentTransformer */
    return new $class;
}

/**
 * The `payment` object {@see TaggedBranches} splits in its tests: tagged by `method`, one member only `card`
 * keeps, one on every branch, and the annotations and bounds that stay on the object.
 *
 * @return array<string, mixed>
 */
function taggedObject(): array
{
    return [
        'type' => 'object',
        'description' => 'How the order is paid.',
        'minProperties' => 1,
        'properties' => [
            'method' => ['type' => 'string', 'enum' => ['card', 'transfer'], 'description' => 'Which way.', 'x-enum-varnames' => ['Card', 'Transfer']],
            'number' => ['type' => 'string'],
            'note' => ['type' => 'string'],
        ],
        'required' => ['note'],
    ];
}

/**
 * A request body holding `$payment`.
 *
 * @param  array<string, mixed>  $payment
 * @return array<string, mixed>
 */
function taggedBody(array $payment): array
{
    return ['type' => 'object', 'properties' => ['payment' => $payment, 'total' => ['type' => 'integer']], 'required' => ['payment']];
}

/** The partition of {@see taggedObject()}. */
function paymentVariants(bool $admitsEmpty = false): TaggedVariants
{
    return new TaggedVariants('payment', 'method', ['number'], [
        ['value' => 'card', 'name' => 'PaymentCard', 'members' => ['number'], 'required' => ['number']],
        ['value' => 'transfer', 'name' => 'PaymentTransfer', 'members' => [], 'required' => []],
    ], $admitsEmpty);
}

/** The body's partition in {@see taggedSet()}: `t` switches `x` on. */
function taggedSetVariants(): TaggedVariants
{
    return new TaggedVariants('', 't', ['x'], [
        ['value' => 'a', 'name' => 'A', 'members' => ['x'], 'required' => ['x']],
        ['value' => 'b', 'name' => 'B', 'members' => [], 'required' => []],
    ]);
}

/**
 * A rule set with two tagged objects, the body by `t` and `o` by `k`, their presence rules moved onto the
 * partitions and the rules as written kept beside as the merged reading.
 */
function taggedSet(): RuleSet
{
    $rules = static fn (string ...$names): array => array_map(static fn (string $name): ValidationRule => ValidationRule::of($name), $names);

    return new RuleSet(
        ['t' => $rules('in'), 'x' => $rules('string'), 'o' => $rules('array'), 'o.k' => $rules('in'), 'o.y' => $rules(), 'note' => $rules('string')],
        [taggedSetVariants(), new TaggedVariants('o', 'k', ['y'], [
            ['value' => 'c', 'name' => 'OC', 'members' => ['y'], 'required' => ['y']],
            ['value' => 'd', 'name' => 'OD', 'members' => [], 'required' => []],
        ])],
        ['t' => $rules('required', 'in'), 'x' => $rules('required_if', 'string'), 'o' => $rules('array'), 'o.k' => $rules('required', 'in'), 'o.y' => $rules('required_if'), 'note' => $rules('string')],
    );
}

/**
 * One field's rule names, pipe-joined, for a dataset to read at a glance.
 *
 * @param  list<ValidationRule>  $rules
 */
function taggedSetNames(array $rules): string
{
    return implode('|', array_map(static fn (ValidationRule $rule): string => $rule->name, $rules));
}

/**
 * A rule set written as Laravel pipe strings, as {@see TaggedRules} splits it.
 *
 * @param  array<string, string>  $fields
 */
function taggedRules(array $fields): RuleSet
{
    return TaggedRules::split(new RuleSet(array_map(RuleParsing::tokens(...), $fields)), schemaConverter());
}

/**
 * The branches a split recorded, one line each — `value: members | required` — for a dataset to read at a
 * glance.
 *
 * @return list<string>
 */
function taggedBranchLines(TaggedVariants $variants): array
{
    return array_map(
        static fn (array $branch): string => sprintf('%s: %s | %s', $branch['value'], implode(',', $branch['members']), implode(',', $branch['required'])),
        $variants->branches,
    );
}

/**
 * Two verdicts on one body: whether Laravel's validator accepts it under the FormRequest's own rules, and
 * whether the request component the build published for that FormRequest does — `$ref`s into the rest of the
 * document resolved, so a body published as a union of components is judged as the union.
 *
 * @param  class-string<FormRequest>  $request
 * @param  array<string, mixed>  $body
 * @param  callable(Router): void  $routes
 * @param  callable(): TypeEngine  $engine
 * @return array{0: bool, 1: bool}
 */
function requestRuleVerdicts(string $request, array $body, callable $routes, callable $engine): array
{
    // A JSON `{}` reaches Laravel as an empty array, so an empty object is written as one and read as the other.
    /** @var array<string, mixed> $data */
    $data = json_decode((string) json_encode($body), true, flags: JSON_THROW_ON_ERROR);
    $rules = $request::create('/', 'POST', $data)->rules();
    $accepted = Illuminate\Support\Facades\Validator::make($data, $rules)->passes();

    // Decoded as objects: an unconstrained `{}` property decoded to an array would stop being a schema.
    $document = json_decode((new UirEmitter)->emit(localityBuild($routes, $engine)->document), flags: JSON_THROW_ON_ERROR);
    $validator = new Validator;
    $validator->resolver()?->registerRaw($document, 'https://docuccino.test/document.json');
    $component = (object) ['$ref' => 'https://docuccino.test/document.json#/components/schemas/'.Fqcn::short($request)];
    $documented = $validator->validate(json_decode((string) json_encode($body)), $component)->isValid();

    return [$accepted, $documented];
}

/**
 * {@see requestRuleVerdicts()} for the excluded-fields fixture.
 *
 * @param  array<string, mixed>  $body
 * @param  callable(Router): void  $routes
 * @param  callable(): TypeEngine  $engine
 * @return array{0: bool, 1: bool}
 */
function excludedFieldsVerdicts(array $body, callable $routes, callable $engine): array
{
    return requestRuleVerdicts(StorePaymentRequest::class, $body, $routes, $engine);
}

/**
 * The property schemas an Eloquent model publishes, its columns read by the engine's own reflection of
 * the class — the `@property` tags a stub would only restate.
 *
 * @return array<string, mixed>
 */
function modelProperties(string $model): array
{
    $components = new ComponentRegistry;
    $engine = new StubTypeEngine(classes: [$model => (new ClassMetadataFactory)->forClass(new ClassRef($model))]);
    (new SchemaConverter([new ModelSchema, ...DefaultTypeMappers::all()], $engine, $components))->toSchema(new ClassT($model));

    /** @var array<string, mixed> */
    return $components->schemas()[Fqcn::short($model)]['properties'] ?? [];
}

/**
 * The source text of a reflected declaration, from its first line to its last as reflection reports them.
 */
function declarationSource(ReflectionClass|ReflectionFunctionAbstract $of): string
{
    $lines = file((string) $of->getFileName()) ?: [];

    return implode('', array_slice($lines, (int) $of->getStartLine() - 1, (int) $of->getEndLine() - (int) $of->getStartLine() + 1));
}

/**
 * Whether the installed timacdonald/json-api sends a resource as its JSON:API resource object, stated from
 * the releases rather than asked of the integration: Laravel before 12.45 sends a resource's toArray(); from
 * 12.45 it sends what resolveResourceData() returns, which the package declares (returning toArray()) only
 * from v1.0.0-beta.10 — an older release is sent as its attributes alone.
 */
function timacdonaldSendsResourceObjects(): bool
{
    return version_compare(Application::VERSION, '12.45.0', '<')
        || InstalledVersions::satisfies(new VersionParser, 'timacdonald/json-api', '>=1.0.0-beta.10');
}

/**
 * A constructor body for `EscapeProbe` and its siblings, parsed with names resolved in their namespace, as
 * the statements the constructor readers take.
 *
 * @return array<Node>
 */
function escapeProbeBody(string $body): array
{
    $parsed = (new ParserFactory)->createForHostVersion()->parse('<?php namespace Docuccino\\Inference\\PhpStan\\Tests\\Support\\Fixtures\\Initialisation; '.$body);
    $resolved = (new NodeTraverser(new NameResolver))->traverse($parsed ?? []);
    $namespace = $resolved[0] ?? null;

    return $namespace instanceof Namespace_ ? $namespace->stmts : [];
}

/**
 * Whether the schema at `$pointer` in an emitted OpenAPI 3.0 document admits `$value`, read the way 3.0.4
 * reads it rather than as JSON Schema: `nullable: true` adds null to a `type` in the same object and has
 * no effect anywhere else, and an exclusive bound is a boolean qualifying `minimum`/`maximum`. A `$ref`
 * resolves inside the document, as it does for a 3.0 reader, and anything beside it is ignored.
 */
function openApi30Admits(string $emitted, string $pointer, mixed $value): bool
{
    $document = openApi30AsJsonSchema(json_decode($emitted, flags: JSON_THROW_ON_ERROR));
    if (! $document instanceof stdClass) {
        throw new LogicException('An OpenAPI document is an object.');
    }
    $document->{'$ref'} = '#'.$pointer;

    return (new Validator)->validate(json_decode((string) json_encode($value)), $document)->isValid();
}

/**
 * One OpenAPI 3.0 node with its 3.0-only keywords restated as JSON Schema 2020-12 ({@see openApi30Admits()}).
 * Data members — a value list, an example, a default, an extension — are carried as written.
 */
function openApi30AsJsonSchema(mixed $node): mixed
{
    if (is_array($node)) {
        return array_map(openApi30AsJsonSchema(...), $node);
    }
    if (! $node instanceof stdClass) {
        return $node;
    }

    // A `$ref` is a Reference Object in 3.0, whose siblings "SHALL be ignored".
    if (is_string($node->{'$ref'} ?? null)) {
        return (object) ['$ref' => $node->{'$ref'}];
    }

    $schema = new stdClass;
    foreach (get_object_vars($node) as $key => $member) {
        $data = in_array($key, ['enum', 'example', 'default', 'discriminator'], true) || str_starts_with((string) $key, 'x-');
        $schema->{$key} = $data ? $member : openApi30AsJsonSchema($member);
    }

    if (is_bool($schema->nullable ?? null)) {
        if ($schema->nullable && is_string($schema->type ?? null)) {
            $schema->type = [$schema->type, 'null'];
        }
        unset($schema->nullable);
    }

    foreach (['exclusiveMinimum' => 'minimum', 'exclusiveMaximum' => 'maximum'] as $exclusive => $bound) {
        if (! is_bool($schema->{$exclusive} ?? null)) {
            continue;
        }
        if ($schema->{$exclusive} && isset($schema->{$bound})) {
            $schema->{$exclusive} = $schema->{$bound};
            unset($schema->{$bound});
        } else {
            unset($schema->{$exclusive});
        }
    }

    return $schema;
}

/**
 * Arguments for every parameter a spatie validation attribute's constructor requires, and the same arguments as
 * attribute source. Each value is distinct, so a reading that swaps two shows. Without a variadic they are named
 * and written in reverse, so a reading that takes them in the order written rather than declared shows too.
 *
 * @param  class-string  $class
 * @return array{0: array<array-key, mixed>, 1: string}
 */
function attributeSampleArguments(string $class): array
{
    $constructor = (new ReflectionClass($class))->getConstructor();
    $parameters = $constructor === null ? [] : $constructor->getParameters();
    $variadic = array_filter($parameters, static fn (ReflectionParameter $parameter): bool => $parameter->isVariadic()) !== [];
    // An attribute that checks a string against a set of its own (`Email::RfcValidation`) declares the set.
    $choices = array_values(array_filter((new ReflectionClass($class))->getConstants(), is_string(...)));

    $sample = static function (ReflectionParameter $parameter, int $index) use ($class, $choices): int|float|bool|string|array {
        $type = $parameter->getType();
        $names = array_map(
            static fn (ReflectionType $member): string => $member instanceof ReflectionNamedType ? $member->getName() : '',
            $type instanceof ReflectionUnionType ? $type->getTypes() : ($type === null ? [] : [$type]),
        );

        return match (true) {
            $names === [] || in_array('string', $names, true) || in_array('mixed', $names, true) => $choices === [] ? 'p'.$index : $choices[$index % count($choices)],
            in_array('int', $names, true) => 10 + $index,
            in_array('float', $names, true) => 10 + $index + 0.5,
            in_array('array', $names, true) => ['p'.$index.'a', 'p'.$index.'b'],
            in_array('bool', $names, true) => true,
            default => throw new LogicException(sprintf('No sample for %s::$%s.', $class, $parameter->getName())),
        };
    };

    $arguments = [];
    $index = 0;
    foreach ($parameters as $parameter) {
        if ($parameter->isVariadic()) {
            $arguments[] = $sample($parameter, $index++);
            $arguments[] = $sample($parameter, $index++);
        } elseif (! $parameter->isOptional()) {
            $variadic ? $arguments[] = $sample($parameter, $index++) : $arguments[$parameter->getName()] = $sample($parameter, $index++);
        }
    }

    if (! $variadic) {
        $arguments = array_reverse($arguments, true);
    }

    $source = [];
    foreach ($arguments as $name => $value) {
        $source[] = (is_string($name) ? $name.': ' : '').var_export($value, true);
    }

    return [$arguments, implode(', ', $source)];
}

/**
 * A class whose one property, `value`, carries the attribute written as `#[$class($arguments)]`, declared once
 * per distinct attribute.
 */
function attributeCarrier(string $class, string $arguments): string
{
    $name = 'AttributeCarrier'.md5($class.'('.$arguments.')');
    if (! class_exists($name, false)) {
        eval(sprintf('final class %s { public function __construct(#[\\%s(%s)] public mixed $value = null) {} }', $name, $class, $arguments));
    }

    return $name;
}

/**
 * The rules Laravel's own parser makes of one rule object in a field's list, as the constants a rules array would
 * spell them, the empty rule the validator skips left out. One it keeps as an object and reads by its parameters
 * is spelled as the string it casts to.
 */
function laravelParsedRules(object $rule): ConstValue
{
    $parsed = (new ValidationRuleParser([]))->explode(['f' => [$rule]])->rules['f'];
    $strings = array_map(static fn (mixed $item): string => $item instanceof Stringable ? (string) $item : (is_string($item) ? $item : ''), $parsed);

    return ConstValue::array(array_map(ConstValue::scalar(...), array_values(array_filter($strings, static fn (string $item): bool => $item !== ''))));
}

/**
 * Whether the installed Laravel's `not_in` refuses an array holding any listed element, as 12.75 and 13.45 made
 * it, where every release before refuses only an array whose every element is listed. Stated by version, so the
 * rows it picks are the contract's and not the source's own probe asked twice.
 */
function notInRefusesAnyElement(): bool
{
    $version = Application::VERSION;

    return version_compare($version, '13.45.0', '>=') || (version_compare($version, '12.75.0', '>=') && version_compare($version, '13.0.0', '<'));
}

/**
 * The layer `tests/layers/layers.php` gives a class: its own row, else the longest namespace over it.
 *
 * @param  array<string, string>  $layers
 */
function layerOf(string $class, array $layers): ?string
{
    if (isset($layers[$class])) {
        return $layers[$class];
    }

    for ($namespace = $class; ($cut = strrpos($namespace, '\\')) !== false;) {
        $namespace = substr($namespace, 0, $cut);
        if (isset($layers[$namespace.'\\'])) {
            return $layers[$namespace.'\\'];
        }
    }

    return null;
}

/**
 * The functions that read PHP or the running application. `property_exists` and `get_object_vars` are left out: neutral
 * code asks them about decoded JSON.
 *
 * @return list<string>
 */
function layerReadingFunctions(): array
{
    return ['app', 'config', 'env', 'resolve', 'class_exists', 'interface_exists', 'enum_exists', 'trait_exists', 'method_exists', 'is_a', 'is_subclass_of', 'class_implements', 'class_parents', 'class_uses', 'get_parent_class', 'get_class_methods'];
}

/**
 * What each concrete class descending from `$contract` does with a parameter of type `$draft`: whether it
 * states a fact on it, and whether it does anything else that could write. Handing the draft on counts as
 * writing, whatever the receiver does, except to a method the same class declares with that type, which is
 * read as well, or to one of `$helpers`. The first parameter of `handle()` is the draft whether or not it says so.
 * An inherited member counts as the heir's own, a trait's too.
 *
 * @param  list<string>  $sources
 * @param  list<string>  $questions  lower-case names of the draft's methods that write nothing
 * @param  list<string>  $helpers  each method of another class that only states facts on it, as `Class::method`
 * @return array<string, array{states: bool, writes: bool}> by class, sorted
 */
function draftUses(array $sources, string $contract, string $draft, array $questions, array $helpers = []): array
{
    $classes = [];
    foreach ($sources as $source) {
        if (preg_match('/\b(implements|extends|trait)\b/', $source) !== 1) {
            continue;
        }

        $statements = (new NodeTraverser(new NameResolver))->traverse((new ParserFactory)->createForHostVersion()->parse($source) ?? []);
        foreach ((new NodeFinder)->findInstanceOf($statements, Node\Stmt\ClassLike::class) as $class) {
            if ($class->namespacedName === null) {
                continue;
            }

            $above = [];
            foreach ((new NodeFinder)->findInstanceOf([$class], Node\Stmt\TraitUse::class) as $use) {
                $above = [...$above, ...$use->traits];
            }
            if ($class instanceof Node\Stmt\Class_) {
                $above = [...$above, ...$class->implements, ...($class->extends === null ? [] : [$class->extends])];
            }
            if ($class instanceof Node\Stmt\Interface_) {
                $above = [...$above, ...$class->extends];
            }

            $classes[$class->namespacedName->toString()] = [
                'concrete' => $class instanceof Node\Stmt\Class_ && ! $class->isAbstract(),
                'above' => array_map(static fn (Node\Name $name): string => $name->toString(), $above),
                ...draftUsesOf($class, $draft, $questions, $helpers),
            ];
        }
    }

    $lineage = static function (string $class) use (&$lineage, $classes): array {
        $found = [$class];
        foreach ($classes[$class]['above'] ?? [] as $above) {
            $found = [...$found, ...$lineage($above)];
        }

        return $found;
    };

    $uses = [];
    foreach ($classes as $name => $class) {
        $from = $class['concrete'] ? $lineage($name) : [];
        if (in_array($contract, $from, true)) {
            $uses[$name] = [
                'states' => array_filter($from, static fn (string $each): bool => $classes[$each]['states'] ?? false) !== [],
                'writes' => array_filter($from, static fn (string $each): bool => $classes[$each]['writes'] ?? false) !== [],
            ];
        }
    }
    ksort($uses);

    return $uses;
}

/**
 * One class's share of {@see draftUses()}.
 *
 * @param  list<string>  $questions
 * @param  list<string>  $helpers
 * @return array{states: bool, writes: bool}
 */
function draftUsesOf(Node\Stmt\ClassLike $class, string $draft, array $questions, array $helpers = []): array
{
    $finder = new NodeFinder;
    $typed = static fn (Node\Param $param): bool => ($type = $param->type instanceof Node\NullableType ? $param->type->type : $param->type) instanceof Node\Name && $type->toString() === $draft;
    $own = [];
    foreach ($class->getMethods() as $method) {
        $own[$method->name->toLowerString()] = $method->params;
    }
    // The type of each property, which is how a class it is handed to is known.
    $held = [];
    foreach ($class->getProperties() as $property) {
        foreach ($property->props as $prop) {
            $held[$prop->name->toString()] = $property->type;
        }
    }
    foreach ($class->getMethod('__construct')->params ?? [] as $param) {
        if ($param->flags !== 0 && $param->var instanceof Node\Expr\Variable && is_string($param->var->name)) {
            $held[$param->var->name] = $param->type;
        }
    }
    $states = false;
    $writes = false;

    foreach ($class->getMethods() as $method) {
        $named = [];
        foreach ($method->params as $position => $param) {
            $handed = $position === 0 && $method->name->toLowerString() === 'handle';
            if (($handed || $typed($param)) && $param->var instanceof Node\Expr\Variable) {
                $named[] = $param->var->name;
            }
        }

        $isDraft = static fn (Node $node): bool => $node instanceof Node\Expr\Variable && in_array($node->name, $named, true);
        $harmless = [];
        foreach ($finder->find($method->stmts ?? [], static fn (Node $node): bool => $node instanceof Node\Expr\MethodCall || $node instanceof Node\Expr\StaticCall) as $call) {
            $called = $call->name instanceof Node\Identifier ? $call->name->toLowerString() : '';
            $on = $call instanceof Node\Expr\StaticCall ? $call->class : null;
            if ($call instanceof Node\Expr\MethodCall && $call->var instanceof Node\Expr\PropertyFetch && $call->var->name instanceof Node\Identifier) {
                $on = $held[$call->var->name->toString()] ?? null;
            }
            if ($on instanceof Node\Name && $call->name instanceof Node\Identifier && in_array($on->toString().'::'.$call->name->toString(), $helpers, true)) {
                foreach ($call->args as $argument) {
                    if ($argument instanceof Node\Arg && $isDraft($argument->value)) {
                        $states = true;
                        $harmless[] = $argument->value;
                    }
                }
            }
            if ($call instanceof Node\Expr\StaticCall) {
                continue;
            }

            if ($isDraft($call->var) && (in_array($called, ['state', 'answer'], true) || in_array($called, $questions, true))) {
                $states = $states || ! in_array($called, $questions, true);
                $harmless[] = $call->var;
            }
            if ($call->var instanceof Node\Expr\Variable && $call->var->name === 'this') {
                foreach ($call->args as $position => $argument) {
                    $into = $own[$called][$position] ?? null;
                    if ($argument instanceof Node\Arg && $argument->name === null && $into !== null && $typed($into) && $isDraft($argument->value)) {
                        $harmless[] = $argument->value;
                    }
                }
            }
        }
        foreach ($finder->findInstanceOf($method->stmts ?? [], Node\ClosureUse::class) as $use) {
            $harmless[] = $use->var;
        }

        foreach ($finder->find($method->stmts ?? [], $isDraft) as $use) {
            $writes = $writes || ! in_array($use, $harmless, true);
        }
    }

    return ['states' => $states, 'writes' => $writes];
}

/**
 * What one source file reaches for that a layer may forbid: every class it names, resolved, and every call that reads
 * PHP instead of being handed the answer, spelled `enum_exists()` or `->engine()`. A name held in a string, built at
 * run time or written only in a docblock is not seen.
 *
 * @return array{class: ?string, uses: list<string>}
 */
function layerUses(string $source): array
{
    $statements = (new NodeTraverser(new NameResolver))->traverse((new ParserFactory)->createForHostVersion()->parse($source) ?? []);
    $declared = (new NodeFinder)->findFirst($statements, static fn (Node $node): bool => $node instanceof Node\Stmt\ClassLike && $node->name !== null);
    $class = $declared instanceof Node\Stmt\ClassLike ? $declared->namespacedName?->toString() : null;

    $uses = [];
    foreach ((new NodeFinder)->findInstanceOf($statements, Node::class) as $node) {
        if ($node instanceof Node\Name\FullyQualified) {
            $uses[] = $node->toString();
        } elseif ($node instanceof Node\Expr\FuncCall && $node->name instanceof Node\Name && in_array($node->name->toLowerString(), layerReadingFunctions(), true)) {
            $uses[] = $node->name->toLowerString().'()';
        } elseif (($node instanceof Node\Expr\MethodCall || $node instanceof Node\Expr\NullsafeMethodCall) && $node->name instanceof Node\Identifier && $node->name->toString() === 'engine') {
            $uses[] = '->engine()';
        }
    }
    $uses = array_values(array_unique(array_diff($uses, [$class])));
    sort($uses);

    return ['class' => $class, 'uses' => $uses];
}

/**
 * The uses in one file that run against the layers: a neutral class reaching for a layer above its own, for a class
 * still to be divided, or for PHP itself. Only `shared` and `assemble` owe an answer, and the only packages they may
 * name are the YAML parser and the JSON Schema validator.
 *
 * @param  array{class: ?string, uses: list<string>}  $file
 * @param  array<string, string>  $layers
 * @return list<string>
 */
function layerCrossings(array $file, array $layers): array
{
    $order = ['shared' => 0, 'assemble' => 1, 'split' => 2, 'source' => 2, 'host' => 3];
    $layer = $file['class'] === null ? null : layerOf($file['class'], $layers);
    if ($layer !== 'shared' && $layer !== 'assemble') {
        return [];
    }

    return array_values(array_filter($file['uses'], static fn (string $use): bool => match (true) {
        str_ends_with($use, '()') => true,
        str_starts_with($use, 'Docuccino\\') => $order[layerOf($use, $layers) ?? 'host'] > $order[$layer],
        str_contains($use, '\\') => preg_match('/^(Symfony|Opis)\\\\/', $use) !== 1,
        default => str_starts_with($use, 'Reflect'),
    }));
}

/**
 * What a pack Docuccino ships makes of one middleware entry.
 *
 * @return list<array{grant: string, match: string, values: list<string>, realm: string|null}>
 */
function packedRequirements(string $pack, string $middleware): array
{
    [$name, $arguments] = [...explode(':', $middleware, 2), ''];
    $class = app('router')->getMiddleware()[$name] ?? $name;
    $requirement = PackMiddleware::requirement($pack::authenticators()[$class] ?? [], explode(',', $arguments));

    return $requirement === null ? [] : [$requirement];
}
