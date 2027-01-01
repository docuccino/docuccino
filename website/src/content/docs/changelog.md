---
title: Changelog
description: Every user-facing change in Docuccino — breaking changes, features, fixes and performance work — for all four packages.
---

**This page is generated** from the commit history by `tools/changelog.php` — do not edit it
by hand, fix the commit message instead.

Every user-facing change across the four packages. The bold prefix is the commit's scope:
**core**, **attributes**, **laravel** and **inference-phpstan** are the packages, and the
rest (**website**, **repo**, **ci**) ship no package. Entries begin after v0.1.2; older history
is in the [repository](https://github.com/docuccino/docuccino) git log.

Each package repository also carries its own `CHANGELOG.md` with just its entries.

## v0.26.0

### Breaking changes

- **core**: judge what a webhook or a callback sends from the side that reads it ([#1036](https://github.com/docuccino/docuccino/pull/1036))
  - docuccino:diff --enforce and assertNoBreakingChanges() may now fail on a change to a webhook, a callback or a schema used by one that they called safe, and on a callback removed. A webhook's parameter that becomes required, and a member its response no longer requires, are now safe.
- **core**: call a response that promises less a breaking change ([#1035](https://github.com/docuccino/docuccino/pull/1035))
  - a check running `docuccino:diff --enforce` or `assertNoBreakingChanges()` may now fail on a change it used to call safe. UPGRADING.md lists them.
- **core**: run an application's document transformers in one place ([#1028](https://github.com/docuccino/docuccino/pull/1028))
  - a `DocumentTransformer` of an application runs after errors are shared and before an older API version is made, whatever its `#[ExtensionOrder]` says. See UPGRADING.md.
- **core**: give each method of one route an operationId of its own ([#1012](https://github.com/docuccino/docuccino/pull/1012))
  - where one route answers several methods, all but the first have a new `operationId`, such as `posts.update.patch`, and so a new name in a generated client.
- **laravel**: document a model that writes its own toArray() by what it returns ([#929](https://github.com/docuccino/docuccino/pull/929))
  - a model overriding `toArray()`, `attributesToArray()`, `getArrayableAttributes()`, `jsonSerialize()` or `toJson()` without calling the framework's version is documented by what it sends rather than by its columns. Regenerate clients built from the document, and update overlays that name a column these models don't send. Any other model's schema is unchanged.
- **laravel**: document a paginator returned directly as the page Laravel sends ([#928](https://github.com/docuccino/docuccino/pull/928))
  - the `LengthAwarePaginator` and `Paginator` schemas are gone from the document, and endpoints that return a paginator directly point at a page schema named after the item, such as `PostPaginator`. Regenerate clients built from the document, and update overlays that name the old schemas. If you declared the `page` or `cursor` parameter yourself, your declaration still wins.
- **core**: publish the type an action declares without mixing in its controller's ([#924](https://github.com/docuccino/docuccino/pull/924))
  - a parameter or response body declared with different types on a controller and its action loses the keywords of the controller's type, so an overlay that targets one of them no longer matches. State on the action whatever should still be published.
- **laravel**: document an object given to response()->json() without the envelope ([#922](https://github.com/docuccino/docuccino/pull/922))
  - a Data object, an API resource or a collection of them given to `response()->json()` or `new JsonResponse()` is documented without the `data` envelope, and a page of resources without its links and meta, because the server sends none there. A page of Data objects keeps its own. A JSON:API resource given to them keeps `data`, is `application/json` and has no `included`. There is nothing to change where the document was simply wrong. To really send the envelope, return the object itself, or call `->response()` on a resource or `->toResponse($request)` on a Data object.
- **laravel**: document a redirect that names no status as the 302 Laravel sends ([#911](https://github.com/docuccino/docuccino/pull/911))
  - a redirect that passes no status is documented as `302` instead of `3XX`, so generated clients and overlays that name `3XX` on those operations must use `302`. An action's `#[Response]` with another redirect status no longer replaces it; pass that status in the code or add `#[IgnoreResponse(302)]`.
- **laravel**: state what a request may send as facts ([#903](https://github.com/docuccino/docuccino/pull/903))
  - `CopiedInputs::move()`, `MovedInputs::add()` and `MovedInputs::of()` take the route's context in place of the operation's draft, and `CopiedInputs::move()` no longer declares that the operation validates its input: its caller does.
- **laravel**: state what a Query Builder accepts as facts ([#897](https://github.com/docuccino/docuccino/pull/897))
  - `Docuccino\Laravel\Support\ListValueNames` is now `Docuccino\Core\Extensions\Schema\ListValueNames`. `QueryParameterSpec`, `PageSizeDefaultExtension::record()`, `QueryBuilderParameters::filterParameter()` and `QueryBuilderConfig::filterKey()` are gone. `QueryBuilderParameters::build()`, `PaginatorPageParameter::for()` and `PaginatorPageParameter::size()` take the contribution and answer with facts.
- **laravel**: leave a route that fails to build out of the document ([#893](https://github.com/docuccino/docuccino/pull/893))
  - `on_route_error` no longer exists. A route that fails to build is left out of the document, where the default used to publish a stand-in for it; delete the line from `docuccino.yaml`. `DocumentConfig` loses its `onRouteError` property and constructor argument (later positional arguments move up by one) and the constants `ON_ROUTE_ERRORS` and `ON_ROUTE_ERROR_DEFAULT`, and `DocumentConfigFactory::make()` loses its third argument.
- **laravel**: state what a returned type says of a query as facts ([#876](https://github.com/docuccino/docuccino/pull/876))
  - `Docuccino\Laravel\Integrations\Support\JsonApiParameters::apply()` and `applyIf()` are gone. Call `facts()` and `factsIf()`, which take the same arguments but the operation, and pass each fact they return to `OperationDraft::state()`.
- **laravel**: read a paginator's page key apart from publishing it ([#857](https://github.com/docuccino/docuccino/pull/857))
  - `PaginatorPageParameter::forTerminal()` is replaced by `PaginatorPageKey::of()`, and `QueryBuilderFacts::$paginationArgs` by `$pageKey`. Facts filled in by hand must set `$pageKey`, or no page parameter is published.
- **laravel**: read #[IgnoreResponse] apart from mapping a throw ([#856](https://github.com/docuccino/docuccino/pull/856))
  - `IgnoredResponses::sweep()`, `IgnoredResponses::MATCHED_CHANNEL` and `IgnoredResponses::MATCHED_KEY` are gone. They were the build's own bookkeeping; `drops()` and `mapThrow()` are unchanged.
- **laravel**: write JSON:API page parameters from facts ([#854](https://github.com/docuccino/docuccino/pull/854))
  - `JsonApiPaginateParameters::build()` takes a third argument, the `Contribution` that states the parameters, and returns a list of `ParameterFact` instead of `QueryParameterSpec`.
- **laravel**: look up enums through one named-type interface ([#841](https://github.com/docuccino/docuccino/pull/841))
  - some validation helpers have new signatures; the generated document does not change. `TaggedRules::split()`, `ChoiceValues::of()`, `ChoiceValues::anyType()` and `ChoiceRuleTransformer::names()` take a `SchemaContext` as their last argument. `RuleSetNormalizer::normalize()` no longer takes a second argument: call `TaggedRules::split()` on the rules first.
- **core**: hand declared types to the classes that write them ([#839](https://github.com/docuccino/docuccino/pull/839))
  - `DeclaredBodyFields`, `AttributeParametersExtension`, `AttributeResponsesExtension` and `AttributeRequestBodyExtension` no longer have a default for their constructor argument. Pass `new TypeStringParser()` to the first three, and `new DeclaredBodyFields(new TypeStringParser())` to the last. The generated document does not change.
- **laravel**: build pages and lists from plain answers ([#838](https://github.com/docuccino/docuccino/pull/838))
  - three schema helpers have moved; the generated document does not change. Call `EitherKeyed::sent()` for `CollectionKeys::sent()`, `EitherKeyed::orEmpty()` for `ToArrayObject::orEmpty()`, and `TimacdonaldResourceReflector::pageLinks()` for `PageLinks::of()`.
- **laravel**: hand Laravel's validation answers to the classes that use them ([#837](https://github.com/docuccino/docuccino/pull/837))
  - some validation helpers have new signatures; the generated document does not change. `RuleSetNormalizer` and `PresenceRuleTransformer` have a required constructor argument. `RuleSetNormalizer::report()` takes a closure and a flag in place of the source class. `BlankString::at()` takes the untrimmed keys as a second argument, and `BlankString::untrimmed()` is gone. `CopiedInputs::movedFrom()` and the `HEADER`, `QUERY` and `PATH` constants are now `MovedInputs::of()` and constants on `MovedInputs`.
- **laravel**: read settings without the framework's wrapper around them ([#833](https://github.com/docuccino/docuccino/pull/833))
  - `LaravelRouteResolver` takes an `UnknownDocumentPins` as its second constructor argument, and it has no default. Take the resolver from the container instead of constructing it. The generated document does not change.

### Features

- **core**: make a document from the settings in its facts bundle ([#1029](https://github.com/docuccino/docuccino/pull/1029))
- **core**: make an older version of an API from its facts bundle ([#1027](https://github.com/docuccino/docuccino/pull/1027))
- **core**: make every golden document from its facts bundle ([#990](https://github.com/docuccino/docuccino/pull/990))
- **core**: fail on a facts bundle that cannot be read ([#989](https://github.com/docuccino/docuccino/pull/989))
- **core**: carry every report of a build in its facts bundle ([#988](https://github.com/docuccino/docuccino/pull/988))
- **core**: keep what an extension writes to an operation as facts ([#987](https://github.com/docuccino/docuccino/pull/987))
- **core**: read an `openapi` fact from a facts bundle ([#986](https://github.com/docuccino/docuccino/pull/986))
- **core**: let a pack say what middleware asks of a caller ([#996](https://github.com/docuccino/docuccino/pull/996))
- **core**: name the sparse shape of a class beside the class ([#982](https://github.com/docuccino/docuccino/pull/982))
- **laravel**: mention packs where a rule can't be read ([#976](https://github.com/docuccino/docuccino/pull/976))
- **laravel**: ship a skill that teaches a coding agent to write packs ([#975](https://github.com/docuccino/docuccino/pull/975))
- **laravel**: document the rules and errors that packs describe ([#974](https://github.com/docuccino/docuccino/pull/974))
- **core**: report an input or a step of a workflow that is not there ([#967](https://github.com/docuccino/docuccino/pull/967))
- **repo**: generate the attributes as a Go package too ([#952](https://github.com/docuccino/docuccino/pull/952))
- **attributes**: state every value a parameter or a field takes ([#951](https://github.com/docuccino/docuccino/pull/951))
- **attributes**: describe every option of every attribute where the editor shows it ([#940](https://github.com/docuccino/docuccino/pull/940))
- **core**: publish the workflows of any adapter as an Arazzo file ([#938](https://github.com/docuccino/docuccino/pull/938))
- **core**: tell the instances of a generic type apart by their arguments ([#934](https://github.com/docuccino/docuccino/pull/934))
- **core**: read the limits, defaults and examples of a field ([#933](https://github.com/docuccino/docuccino/pull/933))
- **core**: accept an operation's name, and where a bundle says things are written ([#932](https://github.com/docuccino/docuccino/pull/932))
- **repo**: compare generated controller actions between two checkouts ([#887](https://github.com/docuccino/docuccino/pull/887))
- **repo**: compare the speed and output of two checkouts ([#886](https://github.com/docuccino/docuccino/pull/886))
- **repo**: run every check side by side with composer check ([#885](https://github.com/docuccino/docuccino/pull/885))
- **laravel**: write the types of a build as a facts bundle ([#870](https://github.com/docuccino/docuccino/pull/870))
- **core**: read the types of a facts bundle into components ([#869](https://github.com/docuccino/docuccino/pull/869))
- **core**: let an extension type-hint only what writing an operation needs ([#848](https://github.com/docuccino/docuccino/pull/848))

### Bug fixes

- **core**: keep a required member when another is taken off the list ([#1037](https://github.com/docuccino/docuccino/pull/1037))
- **core**: write and compare a thing named by a number as any other ([#1034](https://github.com/docuccino/docuccino/pull/1034))
- **core**: decide between two routes of one path whatever order they were found in ([#1031](https://github.com/docuccino/docuccino/pull/1031))
- **core**: leave out only the part of a setting that a bundle cannot carry ([#1030](https://github.com/docuccino/docuccino/pull/1030))
- **laravel**: build the document where a middleware is a class PHP cannot load ([#1021](https://github.com/docuccino/docuccino/pull/1021))
- **core**: say which value nests too deep for a bundle ([#1000](https://github.com/docuccino/docuccino/pull/1000))
- **core**: publish no answer at a key that is no status ([#999](https://github.com/docuccino/docuccino/pull/999))
- **laravel**: find permission and Sanctum ability middleware by class ([#997](https://github.com/docuccino/docuccino/pull/997))
- **laravel**: require no member that only() or except() may leave out ([#984](https://github.com/docuccino/docuccino/pull/984))
- **laravel**: require no member a sparse fieldset may leave out ([#983](https://github.com/docuccino/docuccino/pull/983))
- **laravel**: use the fragment cache in the rebuilds watch drives ([#979](https://github.com/docuccino/docuccino/pull/979))
- **laravel**: document a date rule as taking a time ([#971](https://github.com/docuccino/docuccino/pull/971))
- **inference-phpstan**: stop parallel builds from losing parts of the document ([#970](https://github.com/docuccino/docuccino/pull/970))
- **core**: warn about a password in a workflow only where it has a value ([#968](https://github.com/docuccino/docuccino/pull/968))
- **laravel**: no longer say that the outputs of a workflow do nothing ([#966](https://github.com/docuccino/docuccino/pull/966))
- **laravel**: document a decimal as a string of its places or a number ([#965](https://github.com/docuccino/docuccino/pull/965))
- **laravel**: document a file whose type is not known as any type ([#964](https://github.com/docuccino/docuccino/pull/964))
- **laravel**: keep the filters beside one that cannot be read ([#963](https://github.com/docuccino/docuccino/pull/963))
- **core**: publish an object that encodes as a plain value as that value ([#962](https://github.com/docuccino/docuccino/pull/962))
- **laravel**: read the query of a class that holds a QueryBuilder ([#961](https://github.com/docuccino/docuccino/pull/961))
- **core**: rebuild a route when a constant its attributes name changes in another file ([#958](https://github.com/docuccino/docuccino/pull/958))
- **laravel**: document every value two additional() calls on a Data object may send ([#956](https://github.com/docuccino/docuccino/pull/956))
- **laravel**: document 201 for a resource around any model the action just stored ([#954](https://github.com/docuccino/docuccino/pull/954))
- **laravel**: ask a handler about each query it can refuse ([#949](https://github.com/docuccino/docuccino/pull/949))
- **laravel**: document what additional() adds to a Data object ([#948](https://github.com/docuccino/docuccino/pull/948))
- **core**: document the body of every error sent at one status ([#947](https://github.com/docuccino/docuccino/pull/947))
- **inference-phpstan**: document each arm of a returned choice between responses ([#946](https://github.com/docuccino/docuccino/pull/946))
- **laravel**: read the entries of an allow-list that a condition adds ([#945](https://github.com/docuccino/docuccino/pull/945))
- **laravel**: allow a filter the values it takes beside those of its column ([#944](https://github.com/docuccino/docuccino/pull/944))
- **inference-phpstan**: make a resource around whenLoaded() optional, and type whenCounted() ([#943](https://github.com/docuccino/docuccino/pull/943))
- **inference-phpstan**: keep the error body of a respond() callback that reassigns its response ([#942](https://github.com/docuccino/docuccino/pull/942))
- **inference-phpstan**: document an error by the class PHP really throws ([#939](https://github.com/docuccino/docuccino/pull/939))
- **laravel**: document a response an action returns beside an error thrown at the same status ([#937](https://github.com/docuccino/docuccino/pull/937))
- **core**: refuse a bundle with a number too large to write ([#931](https://github.com/docuccino/docuccino/pull/931))
- **inference-phpstan**: read each arm of a render callback's match knowing the exception it tests for ([#930](https://github.com/docuccino/docuccino/pull/930))
- **inference-phpstan**: rebuild a route when any file a constant's value was written in changes ([#926](https://github.com/docuccino/docuccino/pull/926))
- **inference-phpstan**: publish a plain response as JSON only where it is sent as JSON ([#917](https://github.com/docuccino/docuccino/pull/917))
- **inference-phpstan**: read JSON_FORCE_OBJECT given beside a response's data ([#916](https://github.com/docuccino/docuccino/pull/916))
- **inference-phpstan**: read a validator's message bag as the errors it holds ([#915](https://github.com/docuccino/docuccino/pull/915))
- **core**: publish an array nothing says the keys of as a list or an object ([#914](https://github.com/docuccino/docuccino/pull/914))
- **laravel**: document the status an action writes on the Data object it returns ([#913](https://github.com/docuccino/docuccino/pull/913))
- **core**: keep a route whose validation rules hold an impossible limit ([#908](https://github.com/docuccino/docuccino/pull/908))
- **laravel**: say when a field an exclude_if rule guards is ignored ([#909](https://github.com/docuccino/docuccino/pull/909))
- **laravel**: publish the wrap an action writes on the Data object it returns ([#906](https://github.com/docuccino/docuccino/pull/906))
- **laravel**: name Data properties in the order laravel-data reads its maps ([#905](https://github.com/docuccino/docuccino/pull/905))
- **laravel**: let the declaration nearest an action say who may call it ([#902](https://github.com/docuccino/docuccino/pull/902))
- **laravel**: leave out an operation whose access could not be read ([#900](https://github.com/docuccino/docuccino/pull/900))
- **laravel**: publish names that are all digits ([#901](https://github.com/docuccino/docuccino/pull/901))
- **laravel**: let an action's #[BodyParameter] win over its controller's ([#898](https://github.com/docuccino/docuccino/pull/898))
- **core**: name a schema by what it holds, not by the route met first ([#896](https://github.com/docuccino/docuccino/pull/896))
- **core**: read a security setting written without its list ([#895](https://github.com/docuccino/docuccino/pull/895))
- **laravel**: keep the type each route answers with when another route is cached ([#894](https://github.com/docuccino/docuccino/pull/894))
- **laravel**: say nothing narrower than text of a filter registered twice ([#891](https://github.com/docuccino/docuccino/pull/891))
- **laravel**: document a Query Builder route whose names are all digits ([#890](https://github.com/docuccino/docuccino/pull/890))
- **core**: keep a nested member's stated required when its object is declared again ([#879](https://github.com/docuccino/docuccino/pull/879))
- **core**: keep what a facts bundle is told about a problem short ([#868](https://github.com/docuccino/docuccino/pull/868))
- **core**: rename the references inside a schema held as an object ([#863](https://github.com/docuccino/docuccino/pull/863))
- **laravel**: read a class name in an attribute's type as the file it is written in does ([#853](https://github.com/docuccino/docuccino/pull/853))
- **inference-phpstan**: read a trait's docblock against the trait's own imports ([#852](https://github.com/docuccino/docuccino/pull/852))
- **inference-phpstan**: a type written self, static or parent names the class it is written in ([#851](https://github.com/docuccino/docuccino/pull/851))
- **laravel**: publish `not_in` on an array as the installed Laravel enforces it, and admit PHPStan 2.4 ([#829](https://github.com/docuccino/docuccino/pull/829))

### Performance

- **core**: share a cold build between five workers where memory allows, not eight ([#1020](https://github.com/docuccino/docuccino/pull/1020))
- **inference-phpstan**: replay only the method a trace asks about ([#1009](https://github.com/docuccino/docuccino/pull/1009))
- **laravel**: leave a coverage driver behind when a command starts ([#980](https://github.com/docuccino/docuccino/pull/980))
- **core**: keep the facts of a build only where a bundle is written ([#883](https://github.com/docuccino/docuccino/pull/883))

## v0.25.1

### Features

- **laravel**: publish the schema description #[Response] gives the schema it names ([#823](https://github.com/docuccino/docuccino/pull/823))
- **core**: settle what the responses naming a schema say it is ([#822](https://github.com/docuccino/docuccino/pull/822))
- **attributes**: let #[Response] describe the schema its schemaName names ([#821](https://github.com/docuccino/docuccino/pull/821))
- **core**: compare response headers in docuccino:diff ([#815](https://github.com/docuccino/docuccino/pull/815))

### Bug fixes

- **core**: qualify a link parameter by location where its target uses the name twice ([#820](https://github.com/docuccino/docuccino/pull/820))
- **laravel**: say what an empty filter value does only where it matches rows with none ([#819](https://github.com/docuccino/docuccino/pull/819))
- **inference-phpstan**: publish every status a declared callee raises an exception at ([#817](https://github.com/docuccino/docuccino/pull/817))
- **inference-phpstan**: file a backed enum's from() handed a stored model value as an assertion ([#816](https://github.com/docuccino/docuccino/pull/816))
- **laravel**: check the limiter of every throttle on a route, as the framework looks it up ([#814](https://github.com/docuccino/docuccino/pull/814))
- **laravel**: stop reporting a route behind several throttles ([#813](https://github.com/docuccino/docuccino/pull/813))

## v0.25.0

### Breaking changes

- **inference-phpstan**: a throw that only asserts what the application guarantees publishes no 500 ([#801](https://github.com/docuccino/docuccino/pull/801))
  - an operation no longer publishes a `500` that came only from an exception with no HTTP status that the application raises to assert what it already guarantees. That means a class of PHP's `LogicException` family, or a throw reached only past a failed `instanceof`, `is_*()` or `null` test, whether the throw is written literally, in a helper, or handed to `throw_if()` or `throw_unless()`. `docuccino:diff` reports each removal as a breaking `response.removed`. An `#[IgnoreResponse(status: 500)]` written to hide one now drops nothing and is reported as `attribute.ignore-response-unmatched`. Regenerate committed documents after upgrading; see UPGRADING.md.

### Features

- **laravel**: publish a declared response body under the schema name #[Response] gives it ([#810](https://github.com/docuccino/docuccino/pull/810))
- **attributes**: let #[Response] name the schema of the body it declares ([#809](https://github.com/docuccino/docuccino/pull/809))
- **core**: compare response links in docuccino:diff ([#807](https://github.com/docuccino/docuccino/pull/807))
- **laravel**: read every validation rule the installed framework ships ([#805](https://github.com/docuccino/docuccino/pull/805))
- **core**: file a thrown exception the application raises only where its own guarantees fail as an assertion ([#799](https://github.com/docuccino/docuccino/pull/799))

### Bug fixes

- **inference-phpstan**: read the status an exception states through its framework parent, a closure or a private guard ([#808](https://github.com/docuccino/docuccino/pull/808))
- **laravel**: say once that a rule class is unread, however many fields it is on ([#806](https://github.com/docuccino/docuccino/pull/806))
- **core**: list in a tag group only the tags an operation carries ([#804](https://github.com/docuccino/docuccino/pull/804))
- **core**: say a dropped tag member and a capped Postman collection once per document ([#803](https://github.com/docuccino/docuccino/pull/803))
- **laravel**: type a segment whose model only narrows the framework's own binding lookup ([#802](https://github.com/docuccino/docuccino/pull/802))
- **laravel**: document an assertion only at a status the application renders it with ([#800](https://github.com/docuccino/docuccino/pull/800))

## v0.24.0

### Breaking changes

- **laravel**: read Laravel's password, file and email rule builders, and dimensions given as a keyed array, as the rules they validate with ([#769](https://github.com/docuccino/docuccino/pull/769))
  - a field validated by `new Password`, `Password::min()`, `Rule::email()`, `new Email`, `File::types()`, `File::image()`, `Rule::file()` or `Rule::imageFile()` in a rules array now publishes the type, length or format the rule checks, and a file rule makes the request `multipart/form-data`. `docuccino:diff` reports a type arriving as breaking. Regenerate committed documents after upgrading.
- **laravel**: document a Spatie Data request date in every format its cast reads, and leave one an app's own cast reads untyped ([#764](https://github.com/docuccino/docuccino/pull/764))
  - a Spatie Data request date is documented as laravel-data's cast reads it. A list of formats names every format the cast tries, an application's own cast leaves the property untyped, a `!` or `|` reset is left out of the format named (so `!Y-m-d` is `format: date`), and `date_format:Y-m-d,d/m/Y` names both patterns. Most of these only widen, but where a `format` arrives or changes, a committed document diffed across the upgrade reports it as breaking. Regenerate it and review the change in its own pull request.
- **laravel**: document a Spatie Data response date as its transformer writes it ([#762](https://github.com/docuccino/docuccino/pull/762))
  - a Spatie Data response date is now documented as laravel-data writes it. A property with a `U` cast is now the configured date string instead of an integer, a `#[WithTransformer]` format replaces the app's, the first entry of a list-valued `data.date_format` is used, and a property with an application's own transformer is untyped. Nothing needs editing. A client generated from the document changes, and `docuccino:diff` reports the changed type as breaking.
- **laravel**: keep what a field's rules enforce beneath the description its author writes ([#757](https://github.com/docuccino/docuccino/pull/757))
  - An extension that reads the schema `ValidationRulesToSchema::convert()` returns now finds each field's notes under `x-docuccino.notes` rather than in its description. Render them with `SchemaNotes::rendered()` before publishing the schema any way other than a request body or a component. A `RuleTransformer` should state a fact with `$field->note()`, and `ValidationField::get('description')` no longer includes earlier notes.
- **laravel**: a required or prohibited rule on a condition publishes what the condition settles ([#754](https://github.com/docuccino/docuccino/pull/754))
  - a field carrying `Rule::requiredIf(true)` or `new RequiredIf(true)` now publishes as required, a narrowing `docuccino:diff` reports as breaking. Regenerate committed documents after upgrading.
- **laravel**: read a Spatie Data attribute that builds a rule object as the object laravel-data validates with ([#752](https://github.com/docuccino/docuccino/pull/752))
  - a field carrying `#[Password]` now publishes the `minLength` it is validated with, a narrowing `docuccino:diff` reports as breaking. Regenerate committed documents after upgrading.
- **laravel**: read a Spatie Data validation attribute as the rule laravel-data writes for it ([#747](https://github.com/docuccino/docuccino/pull/747))
  - a Spatie Data validation attribute now publishes the rule laravel-data writes for it. `#[GreaterThan]`, `#[GreaterThanOrEqualTo]`, `#[LessThan]` and `#[LessThanOrEqualTo]` given a number publish their bound, and `#[ListType]` types the field as an array, where nothing was published before. A committed document diffed across the upgrade reports these as breaking. Regenerate it and review the change in its own pull request.
- **laravel**: a choice attribute on a Spatie Data array property lists the elements laravel-data checks ([#745](https://github.com/docuccino/docuccino/pull/745))
  - a choice attribute on a Spatie Data property typed `array` now publishes its `enum` on `items` (or on `additionalProperties` for a map) instead of on the field, and `#[NotIn]` now refuses the arrays whose every value is listed. The server's behaviour has not changed. A committed document diffed across the upgrade reports these as breaking. Regenerate it and review the change in its own pull request.
- **laravel**: split a Spatie Data rule string at its pipes as laravel-data does ([#744](https://github.com/docuccino/docuccino/pull/744))
  - a Spatie Data `#[Rule]` string, or a string in a list in a Data class's `rules()`, now publishes every rule its pipes separate, and a `rules()` string holding `regex:` publishes its pattern. `docuccino:diff --enforce` reads the new `maxLength` or `pattern` as a narrowing. Upgrade in a pull request of its own and review what moved; see UPGRADING.md.
- **laravel**: a choice list beside an array rule lists the elements Laravel checks ([#736](https://github.com/docuccino/docuccino/pull/736))
  - a choice list beside `array` moves from the field to `items`, and `not_in` beside `array` now refuses the arrays whose every element is listed. A diff across the upgrade reports `schema.enum-removed` and `schema.enum-added`; regenerate and review the committed document.
- **laravel**: read a choice list as Laravel does, keeping an empty or quoted entry and each value an #[In] is given ([#734](https://github.com/docuccino/docuccino/pull/734))
  - a published choice list changes where a rule string quotes an entry or leaves one empty, where a Spatie `#[In]`/`#[NotIn]` is given a boolean, a value holding a comma, or a reference only a request resolves, and a `regex` holding a comma changes its `pattern`. `docuccino:diff --enforce` reports the entries leaving an `enum` and a `not` or `pattern` arriving as breaking; your API did not change. See UPGRADING.md.
- **laravel**: publish the choices a rule object states in a Spatie Data attribute ([#733](https://github.com/docuccino/docuccino/pull/733))
  - A request field whose Spatie Data attribute carries one of Laravel's rule objects now publishes that rule's `enum` or `not`. An `#[Enum]` with `only:`/`except:` lists only the cases it allows. So `docuccino:diff --enforce` against a document built before the upgrade reports these narrowings as breaking. The API itself did not change; review the changeset in a PR of its own (see UPGRADING.md).
- **laravel**: a choice rule beside a type rule publishes its values in that type, so string|in:1,2 takes "1" ([#729](https://github.com/docuccino/docuccino/pull/729))
  - a field with a type rule beside `in`, `Rule::in`, `Rule::enum` or `not_in` publishes its values in that type, so `docuccino:diff` reports values leaving an `enum` (breaking) across the upgrade, and `string` beside an int-backed `Rule::enum()` no longer refers to the enum's component. Nothing needs editing. Upgrade in a pull request of its own and read the changeset (UPGRADING.md).
- **core**: publish the bounds a declared tagged union's rules add where client generators read them ([#728](https://github.com/docuccino/docuccino/pull/728))
  - a field whose `#[BodyParameter]` names a tagged union the rules bound further is published as a `oneOf` of the union's members rather than a `$ref` to the union, so a generated client's type for that field becomes the members' union. `docuccino:diff` reports no change across the move.
- **core**: escape a data-leakage pointer and name a parameter by in:name, so a safelist entry stays on its parameter ([#712](https://github.com/docuccino/docuccino/pull/712))
  - a `lint.data-leakage` pointer is RFC 6901-escaped and names a listed parameter by `in:name` rather than its position, so a `lint.leakage.allow` entry written against the old spelling (`/paths//api/users/get/parameters/0/name`) no longer silences anything. The finding's help names the entry and the pointer to write instead (`/paths/~1api~1users/get/parameters/query:api_key/name`).
- **laravel**: an enum case in a choice rule publishes the value Laravel compares, not its name ([#708](https://github.com/docuccino/docuccino/pull/708))
  - `TypeScope::constantValueOf()` now folds an enum case to a `ConstValue` of kind `case` (`isCase()`, `class`, `caseName()`) instead of a scalar holding the case name, and a plain constant on an enum folds to its value. A trace visitor that read a case's name from `scalar` must read `caseName()`.
- **core**: an @example is read against everything its schema admits, so null beside a nullable enum is null ([#697](https://github.com/docuccino/docuccino/pull/697))
  - an `@example` (or `#[RuleSchema]` example) that has the right type but is not one of its schema's allowed values, such as `@example active` beside an enum of `draft`/`published`, is no longer published. It raises `docblock.example-untypable`, naming the values that would be accepted. It used to be published and reported by `lint.example-mismatch`, so an example kept with `lint.examples.allow` now disappears. On a validation field, an example generated from the field's other rules takes its place where they pin a value. Change the example to an allowed value.

### Features

- **laravel**: link a Spatie Data response built from a model ([#798](https://github.com/docuccino/docuccino/pull/798))
- **core**: write the links known from the code as OpenAPI response links ([#797](https://github.com/docuccino/docuccino/pull/797))
- **laravel**: accept a diagnostic at one operation, so the same code on another route still fails --fail-on ([#743](https://github.com/docuccino/docuccino/pull/743))

### Bug fixes

- **inference-phpstan**: publish ValidationException::errors() as the field-keyed map the server sends ([#796](https://github.com/docuccino/docuccino/pull/796))
- **inference-phpstan**: a response reassigned from itself no longer recurses until memory runs out ([#795](https://github.com/docuccino/docuccino/pull/795))
- address the v0.24 tip reviews' findings ([#794](https://github.com/docuccino/docuccino/pull/794))
- **inference-phpstan**: a real-time facade no longer fails the analysis of every action in its file ([#793](https://github.com/docuccino/docuccino/pull/793))
- **laravel**: an exception mapper answering with an HttpResponseException documents the response it carries ([#792](https://github.com/docuccino/docuccino/pull/792))
- **inference-phpstan**: a construction, call or return an argument always throws ahead of is not documented ([#791](https://github.com/docuccino/docuccino/pull/791))
- **laravel**: name a Spatie Data field reference in nested Data by the path laravel-data compares it at ([#789](https://github.com/docuccino/docuccino/pull/789))
- **laravel**: state a page size's fallback in prose when it sits outside the bounds its validation publishes ([#788](https://github.com/docuccino/docuccino/pull/788))
- **laravel**: document a Query Builder filter as one value when filter value splitting is turned off ([#787](https://github.com/docuccino/docuccino/pull/787))
- **laravel**: publish the token, Passport and default security requirement behind an application's own authenticator alias ([#786](https://github.com/docuccino/docuccino/pull/786))
- **inference-phpstan**: a call through a root-namespace facade alias reads as the facade it names ([#785](https://github.com/docuccino/docuccino/pull/785))
- **inference-phpstan**: a plain response handed content that may be JSON or text documents any media type, at every status ([#784](https://github.com/docuccino/docuccino/pull/784))
- **inference-phpstan**: a document built after another in one process keeps the responses the engine reads ([#783](https://github.com/docuccino/docuccino/pull/783))
- **inference-phpstan**: a render callback that hands the exception to a helper documents the problem the helper's arm builds, not its status alone ([#782](https://github.com/docuccino/docuccino/pull/782))
- **inference-phpstan**: a fluent chain documents what each link changes, on any response the application builds ([#781](https://github.com/docuccino/docuccino/pull/781))
- **inference-phpstan**: a status or media type set on its own line on a returned response documents what it sets ([#780](https://github.com/docuccino/docuccino/pull/780))
- **inference-phpstan**: read one copy of phpdoc-parser, so an application's newer one no longer fails every action ([#779](https://github.com/docuccino/docuccino/pull/779))
- **laravel**: read a file or stream response's headers, name and disposition when they are passed by name ([#778](https://github.com/docuccino/docuccino/pull/778))
- **inference-phpstan**: a response thrown inside an application's own HttpResponseException subclass documents that response rather than a 500 ([#777](https://github.com/docuccino/docuccino/pull/777))
- **laravel**: leave an application's own keys in config/docuccino.php alone, and name the default viewer as the one serving a missing document ([#776](https://github.com/docuccino/docuccino/pull/776))
- **laravel**: require Sanctum's session cookie on a stateful route behind an application's own authenticator alias ([#775](https://github.com/docuccino/docuccino/pull/775))
- **laravel**: document a Query Builder filter by the delimiter it sets with ->delimiter() ([#774](https://github.com/docuccino/docuccino/pull/774))
- **laravel**: publish a jsonPaginate() page size's default as the size it pages by when it exceeds the maximum ([#773](https://github.com/docuccino/docuccino/pull/773))
- **laravel**: a form request that answers a failed validation or authorization its own way documents that answer, not the framework's ([#772](https://github.com/docuccino/docuccino/pull/772))
- **laravel**: a Query Builder filter's default publishes as a value its schema allows, a list on an enum filter ([#771](https://github.com/docuccino/docuccino/pull/771))
- **inference-phpstan**: a request refused through throw_if() or throw_unless() documents the exception it is handed ([#770](https://github.com/docuccino/docuccino/pull/770))
- **inference-phpstan**: a helper written as a function documents what it throws and returns, as a method does ([#768](https://github.com/docuccino/docuccino/pull/768))
- **laravel**: read Laravel's rule objects that validate as a rule string, Laravel 13's conditional ones included ([#767](https://github.com/docuccino/docuccino/pull/767))
- **laravel**: an accepted_if or declined_if publishes only its condition, since Laravel takes any value while it fails ([#766](https://github.com/docuccino/docuccino/pull/766))
- **inference-phpstan**: a guard helper that returns never documents what it throws, as one returning void does ([#765](https://github.com/docuccino/docuccino/pull/765))
- **inference-phpstan**: a response thrown in an HttpResponseException, or handed to abort(), documents that response rather than a 500 ([#763](https://github.com/docuccino/docuccino/pull/763))
- **laravel**: keep the pattern a response date is written with beneath the description its author writes ([#761](https://github.com/docuccino/docuccino/pull/761))
- **laravel**: a JSON response's subclass returned bare documents the open JSON body its framework class sends ([#760](https://github.com/docuccino/docuccino/pull/760))
- **laravel**: keep a Query Builder list's values, separator and default beneath the description its author writes ([#759](https://github.com/docuccino/docuccino/pull/759))
- **inference-phpstan**: a plain response handed a string documents it as text, not JSON ([#758](https://github.com/docuccino/docuccino/pull/758))
- **inference-phpstan**: a response class whose constructor hands its parent a status documents that status ([#756](https://github.com/docuccino/docuccino/pull/756))
- **laravel**: keep how a path parameter resolves beneath the description its author writes ([#755](https://github.com/docuccino/docuccino/pull/755))
- **inference-phpstan**: a stream, file or redirect made with a status documents that status ([#753](https://github.com/docuccino/docuccino/pull/753))
- **inference-phpstan**: a response made through the Response facade documents its status and body ([#751](https://github.com/docuccino/docuccino/pull/751))
- **laravel**: ipv4 and ipv6 publish their formats, and mac_address and hex_color the pattern Laravel checks ([#750](https://github.com/docuccino/docuccino/pull/750))
- **laravel**: a route behind spatie/laravel-permission's middleware documents its 403 ([#749](https://github.com/docuccino/docuccino/pull/749))
- **inference-phpstan**: a helper reading ->value off the case it is handed documents that case's status ([#748](https://github.com/docuccino/docuccino/pull/748))
- **laravel**: a route behind Sanctum's or Passport's token middleware documents its 401 and 403 ([#746](https://github.com/docuccino/docuccino/pull/746))
- **laravel**: a build that runs out of memory still ends with the notice and the framework's report, however full its heap ([#739](https://github.com/docuccino/docuccino/pull/739))
- **inference-phpstan**: a plain response made with a status documents that status instead of 200 ([#737](https://github.com/docuccino/docuccino/pull/737))
- **inference-phpstan**: a response's status read off an enum case documents the status the case maps to ([#735](https://github.com/docuccino/docuccino/pull/735))
- **inference-phpstan**: a backed enum's from() handed a value a case backs publishes no 500 ([#732](https://github.com/docuccino/docuccino/pull/732))
- **laravel**: settle a respond() guard joining conditions with ||, && or ! one condition at a time ([#731](https://github.com/docuccino/docuccino/pull/731))
- **laravel**: a spatie Data class a named constructor returns unwrapped is documented at the root, not inside a second data ([#730](https://github.com/docuccino/docuccino/pull/730))
- **laravel**: not_in no longer types the field it excludes values from, since Laravel takes a value of any other type there ([#726](https://github.com/docuccino/docuccino/pull/726))
- **laravel**: state a token ability or permission beneath a docblock description instead of losing it to one ([#725](https://github.com/docuccino/docuccino/pull/725))
- **core**: don't report a default-tag merge that tags.map made on purpose ([#724](https://github.com/docuccino/docuccino/pull/724))
- **laravel**: read a route registered through the route registrar as the controller it names ([#723](https://github.com/docuccino/docuccino/pull/723))
- **inference-phpstan**: show the value a problem constructor pins in its example wherever the problem is built by its own class name, final or not ([#722](https://github.com/docuccino/docuccino/pull/722))
- **inference-phpstan**: title an error example with its reason phrase when a parent constructor writes it, or the response is read again after the body is built ([#721](https://github.com/docuccino/docuccino/pull/721))
- **core**: a forked build worker that dies of a fatal error always ends, so the build never waits on it forever ([#720](https://github.com/docuccino/docuccino/pull/720))
- **laravel**: a console build with no memory limit raises itself to 1G, and its out-of-memory notice survives the framework's shutdown ([#719](https://github.com/docuccino/docuccino/pull/719))
- **inference-phpstan**: a thrown exception documents the status its reason enum maps the case to ([#718](https://github.com/docuccino/docuccino/pull/718))
- **laravel**: a command-line build applies its memory limit and forks workers when APP_ENV is testing ([#717](https://github.com/docuccino/docuccino/pull/717))
- **laravel**: a route behind Laravel's authenticator documents its 401 without security.auth_middleware ([#715](https://github.com/docuccino/docuccino/pull/715))
- **core**: publish only the components a build reaches, and diff a fresh build against its export without phantom additions ([#713](https://github.com/docuccino/docuccino/pull/713))
- **core**: require symfony/yaml 7.4.23 or 8.1.11, so a few hundred bytes of YAML cannot stall a read, and work with opis/json-schema 2.6.2 ([#727](https://github.com/docuccino/docuccino/pull/727))
- **core**: keep the diff linear beside a wide union, and restate a deep 3.0 document without breaking an export, a diff or a contract check ([#709](https://github.com/docuccino/docuccino/pull/709))
- **laravel**: Rule::notIn() and new NotIn publish the values they exclude, and Rule::array() reads as array ([#706](https://github.com/docuccino/docuccino/pull/706))
- **laravel**: name a validation rule the build cannot read, and publish a field such a rule could loosen as optional and unconstrained ([#704](https://github.com/docuccino/docuccino/pull/704))
- **laravel**: distinct on tags.* makes the list unique rather than each tag, and new Enum or new In publishes its values ([#699](https://github.com/docuccino/docuccino/pull/699))
- **inference-phpstan**: analyse a closure route's action, arrow function or not ([#696](https://github.com/docuccino/docuccino/pull/696))
- **core**: a diff reads the component behind a $ref that has a constraint beside it ([#693](https://github.com/docuccino/docuccino/pull/693))
- **core**: a diff reads a reference wrapped in a one-branch allOf as the bare reference, when constrained or repointed ([#692](https://github.com/docuccino/docuccino/pull/692))
- **core**: a diff reads a schema becoming a union of itself and null as the nullable widening it is ([#691](https://github.com/docuccino/docuccino/pull/691))
- **core**: a diff reads a null admitted or withdrawn in a type union as the nullability change it is ([#690](https://github.com/docuccino/docuccino/pull/690))
- **core**: a diff reads a one-branch allOf, anyOf or oneOf as the schema inside it ([#689](https://github.com/docuccino/docuccino/pull/689))
- **core**: a contract check against an OpenAPI 3.0 artifact holds a payload to what 3.0 means ([#688](https://github.com/docuccino/docuccino/pull/688))
- **core**: a diff with an OpenAPI 3.0 side compares what 3.0 means, not members it ignores ([#687](https://github.com/docuccino/docuccino/pull/687))
- **core**: a document read at OpenAPI 3.0 and exported at 3.1 or 3.2 says what its schemas meant ([#686](https://github.com/docuccino/docuccino/pull/686))
- **core**: an OpenAPI 3.2 export says 3.2.0, whatever version the document was read at ([#685](https://github.com/docuccino/docuccino/pull/685))

## v0.23.4

### Bug fixes

- **core**: an Arazzo description fails on the rules its schema can't state ([#705](https://github.com/docuccino/docuccino/pull/705))

## v0.23.3

### Features

- **core**: read Arazzo 1.0 and 1.1 descriptions, with every finding's line and column ([#701](https://github.com/docuccino/docuccino/pull/701))
- **core**: workflow steps carry their success criteria and outcomes ([#700](https://github.com/docuccino/docuccino/pull/700))

### Bug fixes

- **laravel**: work with phpstan/phpdoc-parser 2.4, symfony/yaml 7.4.22 and Laravel 13.39 ([#695](https://github.com/docuccino/docuccino/pull/695))

## v0.23.2

### Features

- **core**: inspecting a document reads the title and version its info states ([#679](https://github.com/docuccino/docuccino/pull/679))
- **core**: name what every diff change is about, so changes group without taking their path apart ([#678](https://github.com/docuccino/docuccino/pull/678))

### Bug fixes

- bump vite from 8.2.1 to 8.3.5 in /website ([#662](https://github.com/docuccino/docuccino/pull/662))

## v0.23.1

### Features

- **core**: report the line and column each finding and refusal sits at, in JSON and YAML ([#676](https://github.com/docuccino/docuccino/pull/676))

## v0.23.0

### Breaking changes

- **core**: key a custom operation's nodes by where it is written, so none takes another's key ([#673](https://github.com/docuccino/docuccino/pull/673))
  - `DocumentNode::$key` changes for the nodes of an operation under OpenAPI 3.2's `additionalOperations`. The operation is keyed `additionalOperations/COPY /forms/{p0}` where it was `COPY /forms/{p0}`, its method as written with its case kept, and the keys of its parameters and responses open the same way. A fixed method's nodes, and every node of a document without `additionalOperations`, keep their keys, and a custom operation's nodes keep their pointers, ids, labels and digests. A caller storing keys should expect each stored custom-operation node to match no new key until it is re-keyed by its pointer, which did not move, and a fixed operation a custom `get` hid to be listed again, as a node it has not stored.
- **core**: read YAML as it was written, and refuse what symfony/yaml would misread ([#672](https://github.com/docuccino/docuccino/pull/672))
  - `DocumentReader::read()` refuses YAML it used to read as something else: a `!!float` on what is not a number, a merge of anything but a map or a list of maps, a merge symfony/yaml reads otherwise than YAML, and a key written twice after a merge or, on symfony/yaml 7.4, over a null, each with `ReadFailure::Syntax`. It also reads an impossible timestamp, a timestamp key, a keyword in a case YAML does not spell it and a non-specific tag's value as the text written. UPGRADING.md has the details under v0.23.0.
- **core**: bound what YAML merge keys cost the parser by the document's size ([#671](https://github.com/docuccino/docuccino/pull/671))
  - `DocumentReader::read()` refuses YAML whose text could spell a merge key and that names more aliases to a map or a list than 524,288 / (its separators + 1), where it read up to 128 of them. That refusal, and the one past 128, are `ReadFailure::AliasExpansion` where they were `ReadFailure::Syntax`. UPGRADING.md has the details under v0.23.0.

### Bug fixes

- **core**: diff OpenAPI 3.2 additionalOperations as it diffs every other operation ([#670](https://github.com/docuccino/docuccino/pull/670))
- **core**: read YAML past 128 aliases wherever no merge key can copy a map, and require a symfony/yaml that bounds its own nesting and lexing ([#669](https://github.com/docuccino/docuccino/pull/669))

## v0.22.1

### Bug fixes

- **core**: bound what the node index spells and how often a $ref is followed, and refuse YAML the parser throws on ([#668](https://github.com/docuccino/docuccino/pull/668))
- **core**: refuse YAML whose aliases repeat text far past its own size ([#667](https://github.com/docuccino/docuccino/pull/667))
- **core**: measure the node budget against the document's compact JSON, not its whitespace ([#665](https://github.com/docuccino/docuccino/pull/665))

## v0.22.0

### Breaking changes

- **core**: refuse a document whose node index or diff would expand far past its own size ([#663](https://github.com/docuccino/docuccino/pull/663))
  - `DocumentReader::read()` refuses a document whose node index would outgrow its bytes, with the new `ReadFailure::NodeExpansion`, so an exhaustive `match` over `ReadFailure` needs that case. `IncomparableDocumentsException` now carries a `DiffFailure` as `$failure` and is also thrown when a diff would read shared nodes past its budget; constructing one with `new` takes the failure first. `ReadDocument::validate()` no longer appends a "more than N findings" line: show your own when `isTruncated()` is true. UPGRADING.md has the details under v0.22.0.

## v0.21.2

### Features

- **core**: write a read document back as JSON, exactly as it was written ([#660](https://github.com/docuccino/docuccino/pull/660))

## v0.21.1

### Features

- **core**: read an uploaded OpenAPI document through a public DocumentReader ([#654](https://github.com/docuccino/docuccino/pull/654))

### Bug fixes

- **core**: diff a 3.0 document against a 3.1 or 3.2 one in the dialect they share ([#656](https://github.com/docuccino/docuccino/pull/656))
- **core**: keep an empty security requirement read back from JSON ([#653](https://github.com/docuccino/docuccino/pull/653))
- **laravel**: fold Laravel's new exclude, excludeWith and excludeWithout rules ([#657](https://github.com/docuccino/docuccino/pull/657))

## v0.21.0

### Breaking changes

- **inference-phpstan**: read a ternary's branches and a caught call's throw point the way PHPStan 2.3 hands them over ([#623](https://github.com/docuccino/docuccino/pull/623))
  - phpstan declaration changed.

### Features

- **core**: a claim's description and an example's placeholders go where they are published ([#618](https://github.com/docuccino/docuccino/pull/618))
- **core**: a shared response's use records a claim only where it did not land ([#617](https://github.com/docuccino/docuccino/pull/617))
- **core**: publish a use's x-docuccino on its operation, not beside its $ref (UIR 2.1) ([#616](https://github.com/docuccino/docuccino/pull/616))

### Bug fixes

- bump devalue from 5.9.2 to 5.9.4 in /website ([#644](https://github.com/docuccino/docuccino/pull/644))
- bump sharp from 0.35.4 to 0.35.5 in /website ([#645](https://github.com/docuccino/docuccino/pull/645))
- bump smol-toml from 1.7.1 to 1.9.0 in /website ([#643](https://github.com/docuccino/docuccino/pull/643))
- bump source-map-js from 1.2.1 to 1.2.2 in /website ([#642](https://github.com/docuccino/docuccino/pull/642))
- **inference-phpstan**: apply the catch a callee writes around the closure it runs ([#640](https://github.com/docuccino/docuccino/pull/640))
- **core**: spell null with a type in the OpenAPI 3.0 export, keeping the nullable $ref and union idioms generators read ([#639](https://github.com/docuccino/docuccino/pull/639))
- **core**: drop a component only a dropped member referred to ([#638](https://github.com/docuccino/docuccino/pull/638))
- **core**: publish a class reaching a request shape as its own request component ([#637](https://github.com/docuccino/docuccino/pull/637))
- **core**: adopt a declared tagged union over the object the rules split, refined by the rules ([#630](https://github.com/docuccino/docuccino/pull/630))
- **laravel**: read a collection's with() for the envelope it is sent in ([#629](https://github.com/docuccino/docuccino/pull/629))
- **laravel**: illustrate a status-text member with the reason phrase its status is sent with ([#628](https://github.com/docuccino/docuccino/pull/628))
- **laravel**: settle a respond() guard on the rendered response's class ([#626](https://github.com/docuccino/docuccino/pull/626))
- **inference-phpstan**: drop what a catch takes from an undeclared call's descended throws ([#625](https://github.com/docuccino/docuccino/pull/625))
- **inference-phpstan**: answer a parent-declared property through the parent::__construct() a constructor always runs ([#624](https://github.com/docuccino/docuccino/pull/624))
- **core**: report every place a document fails its schema, not only the first ([#615](https://github.com/docuccino/docuccino/pull/615))

## v0.20.4

### Features

- **core**: tell tooling a blank string on a nullable field is read as null ([#591](https://github.com/docuccino/docuccino/pull/591))
- **laravel**: publish every URL form of a route with optional segments, and host constraints on server variables ([#586](https://github.com/docuccino/docuccino/pull/586))
- **core**: publish a case-insensitive regex, and \s and Unicode properties under /u, as a pattern ([#582](https://github.com/docuccino/docuccino/pull/582))
- **laravel**: publish a request object one field partitions as a union of its shapes ([#579](https://github.com/docuccino/docuccino/pull/579))
- **laravel**: publish route parameter constraints on the path parameter ([#574](https://github.com/docuccino/docuccino/pull/574))

### Bug fixes

- **core**: read a $ref an example states as the value it is, not as a reference ([#608](https://github.com/docuccino/docuccino/pull/608))
- **laravel**: give a warm build the memory ceiling a cold one gets ([#598](https://github.com/docuccino/docuccino/pull/598))
- **laravel**: publish a returned collection as the array or object it is sent as ([#595](https://github.com/docuccino/docuccino/pull/595))
- **laravel**: publish every top-level member of a JSON:API document, pages included, and first-party links as sent ([#594](https://github.com/docuccino/docuccino/pull/594))
- **core**: report an attribute PHP cannot construct where nothing would have read it, once per class ([#593](https://github.com/docuccino/docuccino/pull/593))
- **laravel**: publish a resource response as Laravel sends it under #[Collects], preserved keys and $forceWrapping ([#590](https://github.com/docuccino/docuccino/pull/590))
- **laravel**: let a custom filter class omit its #[QueryParameter] name, and report every Docuccino attribute PHP cannot construct ([#589](https://github.com/docuccino/docuccino/pull/589))
- **laravel**: validate a copied header on the header in laravel-actions and inline validation ([#585](https://github.com/docuccino/docuccino/pull/585))
- **inference-phpstan**: locate closures and methods where reflection places them, not at the parser start line ([#584](https://github.com/docuccino/docuccino/pull/584))
- **laravel**: publish the data a with() data key is merged into as what Laravel sends ([#583](https://github.com/docuccino/docuccino/pull/583))
- bump devalue from 5.9.0 to 5.9.2 in /website ([#506](https://github.com/docuccino/docuccino/pull/506))
- **laravel**: document a copied header's rules on the header, not the body ([#578](https://github.com/docuccino/docuccino/pull/578))
- **core**: publish a key the constructor assigns on only some paths as optional ([#577](https://github.com/docuccino/docuccino/pull/577))
- **laravel**: publish the collection a resource's newCollection() builds, and no forward error for a @method over a real method ([#576](https://github.com/docuccino/docuccino/pull/576))
- **inference-phpstan**: publish an (object) cast as the object it sends ([#575](https://github.com/docuccino/docuccino/pull/575))
- **core**: publish a reference as its pointer alone, and check every Reference Object on every build ([#573](https://github.com/docuccino/docuccino/pull/573))
- **laravel**: describe and name an error at any registered status by its reason phrase ([#572](https://github.com/docuccino/docuccino/pull/572))
- **laravel**: publish the alpha rules and a flagged regex no narrower than the server ([#571](https://github.com/docuccino/docuccino/pull/571))

### Performance

- **core**: run a document's lints beside the rest of its build ([#607](https://github.com/docuccino/docuccino/pull/607))
- **laravel**: check an export's document against its schema while its targets are written, side by side ([#606](https://github.com/docuccino/docuccino/pull/606))
- **core**: write canonical JSON through json_encode wherever the bytes are the same ([#605](https://github.com/docuccino/docuccino/pull/605))
- **core**: canonicalise a document without rebuilding its member handlers at every node ([#604](https://github.com/docuccino/docuccino/pull/604))
- **core**: parse each component schema once for all of a document's checks ([#602](https://github.com/docuccino/docuccino/pull/602))
- **laravel**: share a cold build's operations between forked workers ([#601](https://github.com/docuccino/docuccino/pull/601))
- **laravel**: pause the cycle collector while operations build ([#600](https://github.com/docuccino/docuccino/pull/600))
- **inference-phpstan**: size the walk-recording budget to the memory ceiling ([#599](https://github.com/docuccino/docuccino/pull/599))
- **core**: check a payload against the component schemas it can reach, not every one ([#597](https://github.com/docuccino/docuccino/pull/597))

## v0.20.3

### Features

- **laravel**: publish the request headers an action reads by name ([#558](https://github.com/docuccino/docuccino/pull/558))
- **laravel**: publish the signature and expires query parameters a signed route requires ([#557](https://github.com/docuccino/docuccino/pull/557))
- **inference-phpstan**: read an exception mapper's returns as the exceptions they build ([#554](https://github.com/docuccino/docuccino/pull/554))
- **core**: let an extension translate a thrown exception before it is rendered ([#553](https://github.com/docuccino/docuccino/pull/553))
- **laravel**: publish a morphTo's type column as the enum its morph map closes ([#552](https://github.com/docuccino/docuccino/pull/552))
- **core**: publish a union of classes told apart by a fixed tag as a discriminated oneOf ([#544](https://github.com/docuccino/docuccino/pull/544))

### Bug fixes

- **laravel**: publish every status a choice of constant codes can send ([#561](https://github.com/docuccino/docuccino/pull/561))
- **core**: describe a response by its own status, and let a declared status retire an unread one ([#560](https://github.com/docuccino/docuccino/pull/560))
- **laravel**: publish a resource sent through ->response() as the resource ([#559](https://github.com/docuccino/docuccino/pull/559))
- **laravel**: publish the 422 a read route's validated query can answer ([#556](https://github.com/docuccino/docuccino/pull/556))
- **laravel**: document an exception as the class the exception map translates it to ([#555](https://github.com/docuccino/docuccino/pull/555))
- **core**: let a nullable enum or const admit the null it is published beside ([#551](https://github.com/docuccino/docuccino/pull/551))
- **laravel**: publish a field required after an exclude rule as required only while it is kept ([#550](https://github.com/docuccino/docuccino/pull/550))
- **core**: require a plain object's nullable keys that json_encode always writes ([#549](https://github.com/docuccino/docuccino/pull/549))
- **laravel**: publish the top-level members a root resource's with() adds ([#543](https://github.com/docuccino/docuccino/pull/543))
- **laravel**: document every error as the respond() callback sends it ([#542](https://github.com/docuccino/docuccino/pull/542))
- **ci**: let the pinned-phpstan fixture leg move larastan back with it ([#546](https://github.com/docuccino/docuccino/pull/546))

## v0.20.2

### Bug fixes

- **core**: read a JSON object's members as unordered when diffing values ([#529](https://github.com/docuccino/docuccino/pull/529))

## v0.20.1

### Features

- **website**: lead a docs reader back to the product ([#526](https://github.com/docuccino/docuccino/pull/526))

### Bug fixes

- **laravel**: read a workflow id as a name the application chose ([#528](https://github.com/docuccino/docuccino/pull/528))

## v0.20.0

### Breaking changes

- **core**: rename the "uir" emit format to "full" ([#519](https://github.com/docuccino/docuccino/pull/519))
  - the emit format id `uir` is now `full`, in the CLI and in `export.targets`. There is no alias: `uir` is refused, with an error naming the replacement.
- **core**: carry the spec version and schema URL in the extension ([#518](https://github.com/docuccino/docuccino/pull/518))
  - `$schema` and `uir` no longer sit at the document root. Read the spec version from `x-docuccino.generator.specVersion` and the schema URL from `x-docuccino.generator.schema`. The UIR spec moves to 2.0 — removing two required root members is a shape change against a published 1.0 — and 2.0 publishes two files, a self-contained document schema and a standalone extension schema. No committed artifact's `contentHash` changes, and diff history is preserved.
- **core**: carry declared workflows in the document, as UIR 1.1 ([#511](https://github.com/docuccino/docuccino/pull/511))
  - emitted UIR documents declare `uir: 1.1.0` and the 1.1 `$schema` URL, and every `contentHash` changes once as the spec version leaves the hash.

### Features

- **laravel**: declare a workflow on the operations that take part in it ([#514](https://github.com/docuccino/docuccino/pull/514))
- **core**: publish declared workflows as an Arazzo description ([#512](https://github.com/docuccino/docuccino/pull/512))
- **laravel**: say which operations a version had not added yet ([#508](https://github.com/docuccino/docuccino/pull/508))
- **laravel**: say what a version did to a published value set ([#507](https://github.com/docuccino/docuccino/pull/507))

### Bug fixes

- **core**: follow a schema $ref chain to the shape at the end of it ([#523](https://github.com/docuccino/docuccino/pull/523))
- **core**: read a schema $ref as the schema it names, not as the string it is ([#522](https://github.com/docuccino/docuccino/pull/522))

## v0.19.1

### Features

- **website**: theme the docs site with the brand palette ([#504](https://github.com/docuccino/docuccino/pull/504))

## v0.19.0

### Breaking changes

- **laravel**: state the move out of the framework config, rather than performing it ([#496](https://github.com/docuccino/docuccino/pull/496))
  - `docuccino:migrate-config` is removed. Build settings still in `config/docuccino.php` have to be written into `docuccino.yaml` by hand; `config.not-migrated` and `config.stale-php-keys` name them, and "Settings left in `config/docuccino.php`" in the configuration reference covers the four whose name or form changed. `docuccino:install` on an unmigrated application now exits `1` without writing `docuccino.yaml`, where it used to write one and exit `0`.

### Features

- **laravel**: say what a minted pagination component is ([#498](https://github.com/docuccino/docuccino/pull/498))

### Bug fixes

- **laravel**: publish what an exception class says about the error it names ([#502](https://github.com/docuccino/docuccino/pull/502))
- **laravel**: publish a URL without the credentials it arrived with ([#501](https://github.com/docuccino/docuccino/pull/501))
- **core**: publish the description an enum states about itself ([#499](https://github.com/docuccino/docuccino/pull/499))

## v0.18.1

### Bug fixes

- **core**: reach every required member of a deepObject container ([#492](https://github.com/docuccino/docuccino/pull/492))
- **core**: claim a date-time format only where the bytes were read ([#491](https://github.com/docuccino/docuccino/pull/491))
- **laravel**: drop the filter an author ignored wherever the document publishes it ([#490](https://github.com/docuccino/docuccino/pull/490))
- **laravel**: answer a cast's schema in the direction the document asks it ([#489](https://github.com/docuccino/docuccino/pull/489))
- **laravel**: say what each producer recovered, not what the document says ([#487](https://github.com/docuccino/docuccino/pull/487))
- **laravel**: describe one query surface once, in the form the document declares ([#486](https://github.com/docuccino/docuccino/pull/486))
- **core**: publish a date-time as the string it sends, not the object it is ([#485](https://github.com/docuccino/docuccino/pull/485))
- **laravel**: read the declarations that publish a field before calling it undocumented ([#482](https://github.com/docuccino/docuccino/pull/482))
- **laravel**: decide the eloquent notices on what the document published ([#481](https://github.com/docuccino/docuccino/pull/481))
- **laravel**: decide the query-builder notices on what the document publishes ([#480](https://github.com/docuccino/docuccino/pull/480))

## v0.18.0

### Breaking changes

- **laravel**: publish a validated enum as the component it already has ([#479](https://github.com/docuccino/docuccino/pull/479))
  - a request field validated against a backed enum class now publishes `$ref: '#/components/schemas/<Enum>'` (or an `anyOf` with `null` where it is nullable) in place of an inline `enum` of the same values. A client generated from the document gains one shared type for that enum and loses the per-field anonymous one, so a name referring to the old inline type changes. `representation.enums.components: false` restores the inline form. A rule listing only some of an enum's cases, and a rule with no enum class behind it, are unchanged.

### Bug fixes

- **laravel**: name the members of every value set the document publishes ([#477](https://github.com/docuccino/docuccino/pull/477))
- **laravel**: report the filter that reached the document with no type ([#476](https://github.com/docuccino/docuccino/pull/476))
- **laravel**: hold the shipped viewer bundles to the decoration they render ([#475](https://github.com/docuccino/docuccino/pull/475))

## v0.17.0

### Breaking changes

- **laravel**: check the artifact a consumer receives wherever a run produces one ([#469](https://github.com/docuccino/docuccino/pull/469))
  - `docuccino:validate` now exits non-zero for an artifact that is not a valid document of its own format, and for an `export.targets` list it cannot read — both at the default `--fail-on=none`, as `docuccino:export` already does. It also reports what a downlevel target loses, so `--fail-on=info`/`hint` can go red where it was green; those sit at `info`, so a pipeline gating at `warning` is untouched and an `openapi-3.2` target loses nothing on the way out. `docuccino:cache` exits non-zero for an invalid payload. Name a code under `diagnostics.accept` to keep it printing and stop it counting.
- **laravel**: gate --fail-on on everything a run reports, not on the build alone ([#468](https://github.com/docuccino/docuccino/pull/468))
  - `docuccino:export --fail-on=warning` (or `info`/`hint`) now exits non-zero for reports an emitter raised while writing an artifact, and for `config.export-path-ignored`. A pipeline that exports an `openapi-3.1`, `openapi-3.0` or `postman` target can go red on a loss it had been reading past. Ship the 3.2 artifact to consumers that can read it, or list the codes whose price you have accepted under `diagnostics.accept` — they keep printing and stop counting. An `openapi-3.2` target loses nothing on the way out and is unaffected.
- **core**: name an operation whose route has no name ([#453](https://github.com/docuccino/docuccino/pull/453))
  - every operation whose route has no name now publishes an `operationId` minted from its method and path, in the form `get.api.forms.@form`. A client generated from the document names its methods after those ids instead of deriving them from the path. Named routes and `#[OperationId]` are unaffected; name the route or set the attribute to pin a name of your own.

### Features

- **laravel**: fill in the servers and route-binding facts the application already states ([#472](https://github.com/docuccino/docuccino/pull/472))
- **core**: validate every emitted OpenAPI artifact against its own published schema ([#450](https://github.com/docuccino/docuccino/pull/450))
- **core**: share one stored fragment between the documents that build it alike ([#449](https://github.com/docuccino/docuccino/pull/449))

### Bug fixes

- **inference-phpstan**: tell spatie's own Data body from one an application wrote in a trait ([#473](https://github.com/docuccino/docuccino/pull/473))
- **laravel**: read a Data class's inherited declarations the way the vendor does ([#471](https://github.com/docuccino/docuccino/pull/471))
- **core**: state the contested-slot policy once, and read the ignored-header rule once ([#466](https://github.com/docuccino/docuccino/pull/466))
- **core**: publish no machine directory in a diagnostic that names one ([#465](https://github.com/docuccino/docuccino/pull/465))
- **laravel**: say which exception a response is for, and whether its status was read
- **core**: hold one entry per name in the collections a document must not repeat ([#452](https://github.com/docuccino/docuccino/pull/452))
- **laravel**: make every reading of spatie's unwrapping say which value it is about ([#451](https://github.com/docuccino/docuccino/pull/451))
- **core**: make every reason the message scrubber weighs say what it proves ([#448](https://github.com/docuccino/docuccino/pull/448))
- **core**: publish one tags entry per name, whatever the config defines twice ([#447](https://github.com/docuccino/docuccino/pull/447))

## v0.16.0

### Breaking changes

- **laravel**: descend into the source roots the application declares ([#442](https://github.com/docuccino/docuccino/pull/442))
  - `Docuccino\Core\Inference\TypeEngineBuilder::build()` takes a new `array $declaredPaths = []` parameter — the descend scope before the host narrowed it, which the engine uses as the yardstick for whether a declined hop is the host's own narrowing (reportable) or the engine's containment (not). It is optional and empty means "no yardstick, report nothing", so a host that ignores it keeps working; but any third-party IMPLEMENTOR of the interface must add the parameter to match the signature. The one in-repo caller passes it by name, and a positional caller that previously passed `$configFile` sixth now hits a TypeError rather than misbehaving silently.

### Bug fixes

- **core**: escape a name once, where the diagnostic that carries it is made ([#438](https://github.com/docuccino/docuccino/pull/438))
- **inference-phpstan**: read the status a declared throw was built with ([#440](https://github.com/docuccino/docuccino/pull/440))
- **inference-phpstan**: read a status the application declared wherever it lives ([#437](https://github.com/docuccino/docuccino/pull/437))
- bump astro from 7.2.0 to 7.3.2 in /website ([#435](https://github.com/docuccino/docuccino/pull/435))
- bump js-yaml from 4.3.1 to 4.3.2 in /website ([#434](https://github.com/docuccino/docuccino/pull/434))
- bump sharp from 0.35.3 to 0.35.4 in /website ([#433](https://github.com/docuccino/docuccino/pull/433))

## v0.15.0

### Breaking changes

- **laravel**: read a document keyword as the set it declares, not as any string ([#425](https://github.com/docuccino/docuccino/pull/425))
  - `config.unknown-error-responses` and `config.unknown-tag-strategy` are retired into a single `config.unknown-value` (warning), so a `diagnostics.accept` list naming either of the old codes will report them as accepted-but-never-emitted; replace both with `config.unknown-value`. An unrecognised value for `documents.*.error_responses`, `tags.default_strategy`, `versioning`, `on_route_error`, `representation.filters`, `representation.nullable`, `representation.operation_id`, `representation.enums.naming` or a document's `viewer.source` is now refused and reported rather than passed through, so a document that was silently carrying a bogus keyword now builds from the documented default and says so.
- **laravel**: name the setting that says which requests are authenticated, not the mechanism ([#420](https://github.com/docuccino/docuccino/pull/420))
  - `documents.*.security.auto_detect_middleware` is renamed to `documents.*.security.auth_middleware`. The old spelling is not read and is not reported — it lives in `config/docuccino.php`, whose build keys this release already stops reading and reports wholesale as `config.not-migrated` or `config.stale-php-keys`. Use the new name in `docuccino.yaml`; behaviour, default (`auth*`) and position under `security` are unchanged, and `document.configHash` moves once for any document that sets it.
- **laravel**: read a build's configuration from the tool's own file ([#417](https://github.com/docuccino/docuccino/pull/417))
  - build configuration moves out of `config/docuccino.php` into a `docuccino.yaml` at the project root, and the keys left behind are **no longer read**. Everything a build reads moves — each document's `info`, `servers`, `routes`, `security`, `error_responses`, `tags`, `api_version`, `webhooks`, `content`, `examples`, `coverage`, `overlays`, `representation`, `versioning`, `integrations` and `export`, plus top-level `extensions`, `lint`, `diagnostics`, `engine`, `on_route_error`, `cache.enabled` and `cache.path`. `enabled`, each document's `viewer` bag and `cache.store` stay in `config/docuccino.php`, because the service provider reads them when the application boots and when the viewer serves a request. Run `php artisan docuccino:install` to write the new file. An application that has not migrated is reported rather than silently ignored: `config.not-migrated` where no `docuccino.yaml` exists, and `config.stale-php-keys` where one does and leftovers remain. There is no merge and no precedence between the two files — a build key in `config/docuccino.php` has no effect at all.
- **laravel**: name a route filter by class, and drop the key that could never be cached ([#415](https://github.com/docuccino/docuccino/pull/415))
  - `documents.*.routes.closure` is removed. Move the predicate into a class implementing `Docuccino\Core\Extensions\Contracts\RouteFilter` and name that class under `documents.*.routes.filter`; it is resolved from the container, so whatever the closure closed over becomes a constructor dependency. Then delete the `closure` line — no configuration file has a form for a callable, so there is nothing the key can hold that a build will honour. `DocumentConfig::$routeFilter` is now `?RouteFilter` rather than a `mixed` callable slot, so an extension that read it and called it as a callable calls `includes()` instead.
- **core**: drop the representation keyword no reader has ever read ([#413](https://github.com/docuccino/docuccino/pull/413))
  - `documents.*.representation.lists` is no longer read. It never affected the emitted document — both of its values produced the identical parameter — so removing it changes no consumer-visible byte, but it does change `x-docuccino.document.configHash` for any document that set it, and an application that leaves the key in its own config file will simply have it ignored.
- **core**: leave the viewer wiring out of the hash that keys a document ([#410](https://github.com/docuccino/docuccino/pull/410))
  - `x-docuccino.document.configHash` no longer folds in a document's `viewer` wiring, so it stops changing when only the viewer's route, middleware, gate, source, driver, CDN flag or driver configuration changes — and its value changes once, for every document that configures a viewer. Anything comparing the hash across this version boundary will see one difference; anything keying on it continues to work, and now shares a fragment cache entry across viewer-only edits.

### Features

- **laravel**: write the configuration file from the one it replaces ([#424](https://github.com/docuccino/docuccino/pull/424))
- **core**: read a project's YAML configuration as a shape that refuses rather than casts ([#411](https://github.com/docuccino/docuccino/pull/411))
- **laravel**: report a ->can() gate that publishes a 403 no request can provoke ([#393](https://github.com/docuccino/docuccino/pull/393))
- **core**: read a parameter name as the leakage lint already reads a property name ([#388](https://github.com/docuccino/docuccino/pull/388))
- **laravel**: rename a request field and a parameter across an API version ([#385](https://github.com/docuccino/docuccino/pull/385))

### Bug fixes

- bump svgo ([#432](https://github.com/docuccino/docuccino/pull/432))
- **core**: fingerprint a float the same on every host ([#427](https://github.com/docuccino/docuccino/pull/427))
- **laravel**: read every branch a policy resolves through, not the four one major had ([#422](https://github.com/docuccino/docuccino/pull/422))
- **repo**: regenerate a golden with the version it already records ([#416](https://github.com/docuccino/docuccino/pull/416))
- **core**: refuse a configuration file that expands past what a configuration can hold ([#428](https://github.com/docuccino/docuccino/pull/428))
- **laravel**: refuse a configuration value the build cannot read, instead of defaulting in silence ([#429](https://github.com/docuccino/docuccino/pull/429))
- **laravel**: key a fragment on the code and configuration that shaped it ([#426](https://github.com/docuccino/docuccino/pull/426))
- **laravel**: key a fragment on the mapper that shaped it, not the name it was resolved by ([#423](https://github.com/docuccino/docuccino/pull/423))
- **laravel**: refuse a build whose configuration could not be read, rather than exiting clean ([#419](https://github.com/docuccino/docuccino/pull/419))
- **laravel**: keep in the framework config only what boot and a request need ([#418](https://github.com/docuccino/docuccino/pull/418))
- **laravel**: read every configured switch one way, and refuse a value that names none ([#412](https://github.com/docuccino/docuccino/pull/412))
- **core**: mint a component id by the rule that decides whether two components are one ([#409](https://github.com/docuccino/docuccino/pull/409))
- **laravel**: read the middleware a route inherits, which a console build never saw ([#408](https://github.com/docuccino/docuccino/pull/408))
- **core**: key a signature and a minted name on the order their readers actually resolve in ([#407](https://github.com/docuccino/docuccino/pull/407))
- **laravel**: read the authentication middleware by every name a route can give it ([#402](https://github.com/docuccino/docuccino/pull/402))
- **laravel**: key a digest on the order its reader resolves in, not only on the pairs it holds ([#401](https://github.com/docuccino/docuccino/pull/401))
- **laravel**: report a ->can() gate only where the policy body is one its reader owns ([#397](https://github.com/docuccino/docuccino/pull/397))
- **inference-phpstan**: read a throw as the file the fold gave up in, not the file its class was declared in ([#396](https://github.com/docuccino/docuccino/pull/396))
- **laravel**: publish the status an exception pins in its own constructor, not a 500 ([#395](https://github.com/docuccino/docuccino/pull/395))
- **inference-phpstan**: report every status it could not read, and name the throw it came from ([#392](https://github.com/docuccino/docuccino/pull/392))
- **laravel**: refuse a path-parameter rename, and name the operation that refused one ([#387](https://github.com/docuccino/docuccino/pull/387))

### Performance

- **inference-phpstan**: analyse an action once per build, not once per version document ([#383](https://github.com/docuccino/docuccino/pull/383))

## v0.14.1

### Bug fixes

- **laravel**: check a form request body as the message arrived, not as the application rewrote it ([#380](https://github.com/docuccino/docuccino/pull/380))
- **laravel**: publish every recorded example name, on an error status as on any other ([#379](https://github.com/docuccino/docuccino/pull/379))

## v0.14.0

### Breaking changes

- **laravel**: remove the problem-details error preset ([#358](https://github.com/docuccino/docuccino/pull/358))
  - the `problem-details` error preset is removed. `error_responses` now accepts `'default'` or `'none'` only, and the bag form (`['preset' => …, 'errors_shape' => …]`) is gone with it. A document still configured either way is built as if it said `'default'` and reports `config.unknown-error-responses` at warning, so nothing fails silently. Set it to `'default'` or `'none'` explicitly: REMOVING the key is not the same edit, because an absent `error_responses` resolves to `'none'` and publishes no error responses at all.

### Bug fixes

- **laravel**: say what the too-dynamic warning is, and what a filled example really carries ([#374](https://github.com/docuccino/docuccino/pull/374))
- **repo**: edit the fixture tree as one writer replacing whole files, never truncating one others read ([#372](https://github.com/docuccino/docuccino/pull/372))
- **core**: read a bound as the values it admits, not as the value one unit past it ([#371](https://github.com/docuccino/docuccino/pull/371))
- **inference-phpstan**: depend on a declaration a fold read, and locate one without loading it ([#370](https://github.com/docuccino/docuccino/pull/370))
- **core**: illustrate a schema from every keyword that names a value ([#369](https://github.com/docuccino/docuccino/pull/369))
- **inference-phpstan**: depend on every file a traced body was written in, not only the class that reports it ([#368](https://github.com/docuccino/docuccino/pull/368))
- **repo**: read a config key by presence, and widen three guards to the domain they claim ([#363](https://github.com/docuccino/docuccino/pull/363))
- **laravel**: withhold the framework error body at every producer that fills one in ([#362](https://github.com/docuccino/docuccino/pull/362))
- **inference-phpstan**: read a class by everything that builds it, and depend on every file that decided ([#361](https://github.com/docuccino/docuccino/pull/361))
- **laravel**: illustrate an unread error member with a value its own schema accepts ([#360](https://github.com/docuccino/docuccino/pull/360))
- **core**: publish one generated illustration where a second only filled a member in ([#359](https://github.com/docuccino/docuccino/pull/359))
- **laravel**: publish the media type a handler proved when its body could not be read ([#357](https://github.com/docuccino/docuccino/pull/357))
- **inference-phpstan**: read a status where the throw is not a literal construction ([#355](https://github.com/docuccino/docuccino/pull/355))
- **laravel**: keep the error body a handler proved when its status could not be read ([#354](https://github.com/docuccino/docuccino/pull/354))
- **ci**: install the phpstan the fixture app can actually resolve, and give clover room ([#365](https://github.com/docuccino/docuccino/pull/365))

## v0.13.1

### Features

- **laravel**: scope a scaffolded change only where the application forked the shape ([#346](https://github.com/docuccino/docuccino/pull/346))
- **laravel**: write a version change beside the module that owns the shape ([#345](https://github.com/docuccino/docuccino/pull/345))
- **laravel**: scaffold version-change classes from the diff the product can already compute ([#342](https://github.com/docuccino/docuccino/pull/342))
- **laravel**: read version changes from every directory a modular app keeps them in ([#341](https://github.com/docuccino/docuccino/pull/341))
- **laravel**: put a response field a version removed back into the older document ([#336](https://github.com/docuccino/docuccino/pull/336))
- **laravel**: declare when a field became required, and in which direction ([#334](https://github.com/docuccino/docuccino/pull/334))
- **laravel**: scope a version change to chosen operations ([#321](https://github.com/docuccino/docuccino/pull/321))
- **laravel**: derive a document per API version from declared changes ([#320](https://github.com/docuccino/docuccino/pull/320))
- **attributes**: declare the API version-change vocabulary ([#318](https://github.com/docuccino/docuccino/pull/318))

### Bug fixes

- **ci**: retry the type-coverage gate serially, where its cache cannot race itself ([#353](https://github.com/docuccino/docuccino/pull/353))
- **laravel**: publish one error contract for an HTTP error whose status could not be read ([#351](https://github.com/docuccino/docuccino/pull/351))
- **inference-phpstan**: read a construction's status by one rule, in the scope it is written ([#350](https://github.com/docuccino/docuccino/pull/350))
- **laravel**: document the one status a route-name conditional takes on that route ([#349](https://github.com/docuccino/docuccino/pull/349))
- **inference-phpstan**: read the status from the factory a throw names ([#348](https://github.com/docuccino/docuccino/pull/348))
- **inference-phpstan**: read the status an HttpException subclass sets on itself ([#347](https://github.com/docuccino/docuccino/pull/347))
- **core**: mint a class schema identity in one place, facet and all ([#333](https://github.com/docuccino/docuccino/pull/333))
- **inference-phpstan**: stabilise a walk scope through the interface that promises the call ([#339](https://github.com/docuccino/docuccino/pull/339))
- **laravel**: rewrite an example with the schema a version renames ([#328](https://github.com/docuccino/docuccino/pull/328))
- **core**: key a cached fragment on the document whose identities it carries ([#326](https://github.com/docuccino/docuccino/pull/326))
- **laravel**: refuse to widen a version-change scope, and read a version set as versions ([#323](https://github.com/docuccino/docuccino/pull/323))

### Performance

- **laravel**: declare the API version header once and point every operation at it ([#327](https://github.com/docuccino/docuccino/pull/327))

## v0.13.0

### Breaking changes

- **core**: give one schema direction one verdict, wherever it was computed ([#312](https://github.com/docuccino/docuccino/pull/312))
  - `docuccino:diff --enforce` now rejects changes it accepted before, all of them a widening on a RESPONSE: a type set that grew (`schema.type-widened`) or a `type` constraint that left (`schema.type-removed`); an `allOf` branch or the whole `allOf` removed; a `not` removed; a `contains` that was asserting something removed; a `minContains` lowered and a `maxContains` raised. An `$id` arriving on a schema is also breaking now, where before only a changed or removed one was. Requests are unaffected. Migrating a schema between `nullable: true` and `type: [T, null]` now reports nothing at all, where it previously reported a non-breaking `schema.type-widened`.
- **core**: report a body declaration no operation could read ([#309](https://github.com/docuccino/docuccino/pull/309))
  - `attribute.schema-class-unusable` is a new warning, so a pipeline running `--fail-on=warning` can newly fail on an application that binds a request type carrying `#[BodyParameter]` to read routes only. Delete the declaration, describe the parameters with `#[QueryParameter]` on the action, or accept the code via `diagnostics.accept`.
- **core**: decide every keyword the draft model knows, so no repointed discriminator passes --enforce as safe ([#305](https://github.com/docuccino/docuccino/pull/305))
  - `docuccino:diff --enforce` now rejects changes it previously accepted. A discriminator arriving, its tag property renamed, or a mapping entry removed or repointed is breaking on both sides; a mapping entry added, and the discriminator leaving, are breaking on a response, the same argument a value joining a response `enum` makes; a null withdrawn is breaking on both sides and one admitted is breaking on a response; and an `$id`, `$anchor` or `$schema` changed is breaking, because a pointer this diff does not resolve may name the old one and a changed dialect makes every comparison beside it a comparison of two languages. A pipeline gating on the diff may need a version bump it did not need before.
- **core**: give every refinement keyword a direction, so no tightened bound passes --enforce as safe ([#304](https://github.com/docuccino/docuccino/pull/304))
  - `docuccino:diff --enforce` now rejects changes it previously accepted. A refinement tightened (`schema.refinement-narrowed`) is breaking on both sides; one relaxed (`schema.refinement-widened`) is breaking on a response, the same argument a value joining a response `enum` makes; and one whose direction cannot be computed (`schema.refinement-changed`) is breaking, because a false alarm costs the author one look and a false "safe" costs the consumer a broken client. A pipeline gating on the diff may need a version bump it did not need before.
- **core**: let a request type carry the declarations that are true of it ([#295](https://github.com/docuccino/docuccino/pull/295))
  - a `#[BodyParameter]` on a request class used to document nothing and now patches that class's component, so an application that had written one emits a different request body. A class-target attribute a request type is not read for now raises `attribute.schema-class-unread` rather than being ignored, which a build run with warnings as failures will notice. And `RuleSetNormalizer::report()` no longer defaults its source-class argument, so a caller that omits it is refused by PHP rather than silently weighing one declaration site of the two — a signature break for anything outside this repository that calls it.
- **core**: give every subschema position a polarity, so no composition narrowing passes --enforce as safe ([#294](https://github.com/docuccino/docuccino/pull/294))
  - `docuccino:diff --enforce` now rejects changes it previously accepted — a narrowing under any composition or conditional keyword, and any change under `not`, `if` or a definition store. A pipeline that was green on such an edit will now fail, which is the gate telling the truth for the first time; the change is either honest under the document's `versioning` policy or it is not.
- **core**: answer the values OpenAPI 3.2 added to a member's domain when downleveling ([#293](https://github.com/docuccino/docuccino/pull/293))
  - A downleveled 3.1 or 3.0 document no longer carries a parameter whose location OpenAPI 3.2 alone defines, nor a `style` value it alone defines, and each loss raises a `downlevel.value-not-in-3.1` warning. The bytes those documents used to carry were invalid against the version they claimed, so a consumer's validator already refused them; a build gating on warnings will now see one where it previously saw none.

### Bug fixes

- **core**: key a security requirement the way every other diff identity is keyed ([#311](https://github.com/docuccino/docuccino/pull/311))
- **core**: publish no path the scrubber could not account for ([#310](https://github.com/docuccino/docuccino/pull/310))
- **core**: ask a recognised root how deep it is before attributing a run to it ([#308](https://github.com/docuccino/docuccino/pull/308))
- **core**: reduce a bare path a brace or a backslash had refused, where a root already accounts for it ([#307](https://github.com/docuccino/docuccino/pull/307))
- **core**: stop taking a compression wrapper as proof of a local file ([#306](https://github.com/docuccino/docuccino/pull/306))
- **core**: read the two keywords that say what an example may not be ([#292](https://github.com/docuccino/docuccino/pull/292))
- **core**: decide every registered stream wrapper, and guard the table against going short ([#291](https://github.com/docuccino/docuccino/pull/291))

## v0.12.0

### Breaking changes

- **laravel**: let a response-header declaration say nothing about what it did not write ([#287](https://github.com/docuccino/docuccino/pull/287))
  - `Exchange::$headers` is `array<string, list<string>>`; `Exchange::header()` returns a list. Callers reading a single string must take the first element.
- **laravel**: publish only the model keys a response actually carries ([#285](https://github.com/docuccino/docuccino/pull/285))
  - an Eloquent model schema stops publishing keys the server does not return — an append or a `$with` relation named in `$hidden` or absent from a `$visible` allow-list, a name written in both lists, and the framework's own `exists`, `timestamps`, `incrementing`, `preventsLazyLoading`, `wasRecentlyCreated` and `usesUniqueIds` properties. A client generated from the new document loses fields it was never receiving, and a diff against a previously published document reports those keys as removals.
- **attributes**: let a parameter declaration say nothing about required ([#284](https://github.com/docuccino/docuccino/pull/284))
  - `$required` on `#[QueryParameter]`, `#[HeaderParameter]`, `#[CookieParameter]` and `#[ResponseHeader]` is now `?bool` defaulting to `null`. A declaration that relied on the old `false` default to mark a parameter optional must now say `required: false`.
- **core**: tell an absent answer from an answer nobody can read ([#281](https://github.com/docuccino/docuccino/pull/281))
  - `ContractParameter::schema()` returns a `ParameterSchema` rather than `?array`. Call `->read()` for the node and `->kind` for why there isn't one.
- **attributes**: let a body declaration say a field is optional ([#280](https://github.com/docuccino/docuccino/pull/280))
  - `BodyParameter::$required` is now `?bool` defaulting to `null`. Code constructing the attribute positionally, or reading `$required` as a `bool`, must handle the third state.
- **core**: drop ValidationField::type(), which answers a union with null ([#279](https://github.com/docuccino/docuccino/pull/279))
  - `ValidationField::type()` is removed from the rule-transformer surface a third-party `RuleTransformer` is handed. Use `types(): list<string>`, which answers every type word the field carries: one for a scalar type, several for a union, none where nothing has typed it yet. Null is never among the words — nullability is a flag the schema applies as it assembles, so a rule running after `nullable` still reads what the field is. `count($types) === 1 ? $types[0] : null` restores the old answer exactly, and restores the defect with it: branch on the words instead — `$types === []` is "nothing has typed this", and a field stating several is a case to handle, not one to fall through.

### Bug fixes

- **laravel**: report an author-supplied name that matched nothing instead of dropping it silently ([#283](https://github.com/docuccino/docuccino/pull/283))
- **repo**: restore the entries a squashed stack took out of v0.11.0's changelog ([#282](https://github.com/docuccino/docuccino/pull/282))
- **laravel**: credit a webhook delivery for what the check proved ([#277](https://github.com/docuccino/docuccino/pull/277))
- **laravel**: let a nested body declaration reach the key it names ([#276](https://github.com/docuccino/docuccino/pull/276))

## v0.11.0

### Breaking changes

- **core**: gate contract coverage on documented responses, not operations ([#260](https://github.com/docuccino/docuccino/pull/260))
  - `docuccino:coverage --min` is measured against documented responses rather than operations, so an existing floor will read lower. `CoverageReport::total()` and `exercisedCount()` are removed rather than silently re-meaning; `missing()` changes from "operations never exercised" to "operations with any unexercised response". `documentedStatuses()` renders in family order, so `{500, 5XX, 1XX}` reads `500, 1XX, 5XX` where it read `1XX, 500, 5XX`. `assertValidRequest()` no longer credits a response.
- **laravel**: record an example only where an assertion names it ([#271](https://github.com/docuccino/docuccino/pull/271))
  - `ApiContract::record()` no longer publishes an example for every checked response. An exchange is recorded only where the assertion names the scenario — `assertValidExchange(recordAs: 'with-tags')` — so a suite that records today records nothing tomorrow until its call sites name what is worth publishing. Committed recordings already on disk are still read and still publish; each build reports them once as `examples.recording-unnamed`, since no run will refresh them. An explicit `recordAs: ''` now raises rather than being ignored.

### Features

- **core**: hold the payload a webhook dispatches to its contract ([#262](https://github.com/docuccino/docuccino/pull/262))
- **core**: check the response headers the document publishes ([#261](https://github.com/docuccino/docuccino/pull/261))
- **laravel**: report a nested data collection that will be wrapped ([#265](https://github.com/docuccino/docuccino/pull/265))
- **core**: hold a security requirement to the schemes the document publishes ([#272](https://github.com/docuccino/docuccino/pull/272))

### Bug fixes

- **laravel**: mark the response headers the framework always sends as required ([#263](https://github.com/docuccino/docuccino/pull/263))
- **core**: read a parameter's type in the grammar the validator reads ([#266](https://github.com/docuccino/docuccino/pull/266))
- **core**: read an ambiguous empty body as the container the contract accepts ([#267](https://github.com/docuccino/docuccino/pull/267))
- **core**: follow a $ref wherever the grammar permits one ([#268](https://github.com/docuccino/docuccino/pull/268))
- **laravel**: read a #[BodyParameter] name as a field path, not a map key ([#269](https://github.com/docuccino/docuccino/pull/269))
- **laravel**: read a bare array rule as either container, not as a list ([#270](https://github.com/docuccino/docuccino/pull/270))
- **core**: resolve a Reference Object before the diff decides what changed ([#273](https://github.com/docuccino/docuccino/pull/273))

## v0.10.5

### Features

- **core**: report an annotation-only schema change without gating on it ([#256](https://github.com/docuccino/docuccino/pull/256))

### Bug fixes

- **core**: read a generated key as its kind, not its identity ([#257](https://github.com/docuccino/docuccino/pull/257))

## v0.10.4

### Features

- **core**: describe a request body per operation ([#253](https://github.com/docuccino/docuccino/pull/253))

### Bug fixes

- **laravel**: keep the declared container through the rule vocabulary ([#252](https://github.com/docuccino/docuccino/pull/252))
- **laravel**: a date field's format comes from its most specific source ([#251](https://github.com/docuccino/docuccino/pull/251))
- **core**: read a lint safelist pointer in the spelling every message prints ([#250](https://github.com/docuccino/docuccino/pull/250))

## v0.10.3

### Features

- **core**: let a class describe the schema it publishes ([#247](https://github.com/docuccino/docuccino/pull/247))

### Bug fixes

- **laravel**: follow a remapped property to the key the request accepts ([#246](https://github.com/docuccino/docuccino/pull/246))
- **core**: publish an input DTO's own prose on the request side ([#245](https://github.com/docuccino/docuccino/pull/245))

## v0.10.2

### Bug fixes

- **laravel**: wrap every arm of a composite at the response root ([#243](https://github.com/docuccino/docuccino/pull/243))

## v0.10.1

### Bug fixes

- **core**: read a quoted JSON string example as the string it quotes ([#239](https://github.com/docuccino/docuccino/pull/239))
- **laravel**: a union keeps every member a producer contributes one shape to ([#238](https://github.com/docuccino/docuccino/pull/238))

### Performance

- **ci**: make the coverage gate fast and separately re-runnable ([#241](https://github.com/docuccino/docuccino/pull/241))

## v0.10.0

### Breaking changes

- **laravel**: say what became of a configured path instead of failing in silence ([#228](https://github.com/docuccino/docuccino/pull/228))
  - a document whose `info.description.file` could not be read published `description: ""` and now publishes no `description` member, with the `configHash` moving to match. An empty string claims this API's description *is* the empty string; absent is the true answer, and it now arrives with an error or a warning naming the key. Separately, a document naming `coverage.log` by absolute path re-fingerprints once, because that path is no longer folded into `configHash` — it was machine-dependent there.
- **core**: scrub a machine out of a message without rewriting what the author wrote ([#218](https://github.com/docuccino/docuccino/pull/218))
  - the drop half of `downlevel.path-item-ref` is now `downlevel.path-item-unresolved`. A pipeline at `--fail-on=warning` that accepted the old code to silence the inlining notice can now fail on the drop, which is the point — the two were never the same finding.
- **attributes**: stop declaring a target nothing can honour ([#216](https://github.com/docuccino/docuccino/pull/216))
  - `#[Summary]` no longer declares `TARGET_PROPERTY` and `#[Example]` no longer declares `TARGET_PARAMETER`. Code reflecting either at those targets now throws where it did not, and a `#[Summary]` written on a property is a PHP error rather than a build diagnostic.
- **laravel**: consult #[IgnoreResponse] before a producer converts a body ([#206](https://github.com/docuccino/docuccino/pull/206))
  - a document built from unchanged code can now lose responses it used to publish. A consumer cannot tell a repaired defect from a withdrawn response — a generated client loses a case from its error union, and `docuccino:diff` reports a removed response — so this is treated as breaking from the outside even though the old behaviour was the bug.
- **core**: derive a schema keyword's shape from its own contract ([#203](https://github.com/docuccino/docuccino/pull/203))
  - `unevaluatedItems`, `unevaluatedProperties` and `additionalItems` now publish as objects rather than empty arrays and take their place in the normative member order. A boolean at `items`, `contains`, `not`, `if`, `then`, `else` or `propertyNames` is published as written, which reverses what `not: false` means to a generated client.
- **core**: downlevel a response whose key is spelled like a keyword ([#202](https://github.com/docuccino/docuccino/pull/202))
  - a 3.0 document's `responses.default` and any component or header named after a schema keyword are now converted rather than passed through, so 2020-12 constructs at those positions become their 3.0 equivalents. A `components.pathItems` entry referenced from `paths` is inlined at each use site instead of leaving a `$ref` to a bucket 3.0 does not have.
- **core**: stop a numeric or multi-shape component name colliding in silence ([#199](https://github.com/docuccino/docuccino/pull/199))
  - a shared error response offering two or more representations that each reference a distinct component is now published as `AuthenticationChallenge_ProblemDetailsData` rather than `AuthenticationChallengeProblemDetailsData`, renaming that type in generated clients. `--yaml` output quotes numeric mapping keys, so every `responses` key moves from `200:` to `'200':`.
- **core**: give every server variable the default the spec requires ([#196](https://github.com/docuccino/docuccino/pull/196))
  - `postman.server-variable-no-default` is retired in favour of `server.variable-no-default`, which every emitter raises; a `diagnostics.accept` entry or `--fail-on` filter naming the old code stops matching and will surface as `config.accept-unused`. A server variable declaring an `enum` and no `default` now publishes the enum's first value as its `default`; one declaring neither is no longer emitted.
- **core**: name a contested error response for the body it actually carries ([#192](https://github.com/docuccino/docuccino/pull/192))
  - an error response carrying a representation its claimed name does not describe is now published under a name derived from the components it references, instead of that claim plus a content hash. A document that published two hash-suffixed variants of one name now publishes the claimed name and a derived one, so a generated client's type name changes for the contested body.

### Features

- **core**: read #[Example] and #[Description] on the properties they declare ([#204](https://github.com/docuccino/docuccino/pull/204))
- **attributes**: let a #[Response] name the error component it declares ([#193](https://github.com/docuccino/docuccino/pull/193))

### Bug fixes

- **core**: say a recordings directory was refused instead of publishing nothing ([#236](https://github.com/docuccino/docuccino/pull/236))
- **core**: reduce a path a colon interrupts, and redact a shallow machine prefix ([#229](https://github.com/docuccino/docuccino/pull/229))
- **core**: name a class the same way wherever a build prints one ([#227](https://github.com/docuccino/docuccino/pull/227))
- **core**: read a boolean subschema as the schema it is when building an example ([#226](https://github.com/docuccino/docuccino/pull/226))
- **core**: drop every member OpenAPI 3.2 added when downleveling ([#224](https://github.com/docuccino/docuccino/pull/224))
- **core**: read a boolean at a top-level Schema slot instead of dropping the member ([#221](https://github.com/docuccino/docuccino/pull/221))
- **laravel**: describe the filter kinds the installed query builder ships ([#211](https://github.com/docuccino/docuccino/pull/211))
- **laravel**: recognise every name mapper the installed spatie ships ([#209](https://github.com/docuccino/docuccino/pull/209))
- **core**: close the loose ends a diagnostics sweep left ([#208](https://github.com/docuccino/docuccino/pull/208))
- **inference-phpstan**: follow a fluent call to the status it sets ([#207](https://github.com/docuccino/docuccino/pull/207))
- **laravel**: read an authored @example wherever it is written ([#205](https://github.com/docuccino/docuccino/pull/205))
- **core**: pull JSON into a document through one reader ([#200](https://github.com/docuccino/docuccino/pull/200))
- **core**: write empty maps as maps in YAML output ([#197](https://github.com/docuccino/docuccino/pull/197))
- **core**: give a 3.0 operation the responses the spec requires of it ([#195](https://github.com/docuccino/docuccino/pull/195))
- **core**: keep an authored empty-object example an object from docblock to bytes ([#191](https://github.com/docuccino/docuccino/pull/191))

## v0.9.1

### Bug fixes

- **core**: audit examples against the document that ships, and never let a lint kill the export ([#189](https://github.com/docuccino/docuccino/pull/189))

## v0.9.0

### Breaking changes

- **core**: retract the keywords a declared schema shape supersedes ([#185](https://github.com/docuccino/docuccino/pull/185))
  - a schema whose shape is declared by an attribute, docblock or overlay no longer publishes the inference keywords that declaration supersedes. Documents gain a closed shape where they previously advertised extra keys, and lose `type`/`items` beside a declared `$ref`.
- **laravel**: patch a recovered request body instead of replacing it ([#184](https://github.com/docuccino/docuccino/pull/184))
  - an operation with both a recovered request body and a `#[BodyParameter]` now publishes the recovered properties with the declared one patched in, rather than only the declared one, and gains the `422` it was previously missing. Documents affected by the old behaviour will change shape — in the direction of describing what the endpoint actually accepts.
- **core**: name a shared error component for what it is, not for what surrounded it ([#183](https://github.com/docuccino/docuccino/pull/183))
  - shared error components are named and grouped differently. Two operations whose error bodies differ only in wording now share one `components.responses` entry — most often gaining a named type where each previously kept an inline schema, since the wording had been keeping them below the sharing threshold — and a hoisted shape under a multi-representation response is named `Error<status>` rather than inheriting the response's claimed name. Non-plurality arms gain `summary`/`description` beside their `$ref` in 3.1/3.2 output; a 3.0 export drops that wording with a `downlevel.ref-siblings` note. Examples now merge across wordings, so an operation may advertise an example another operation recorded. A generated client written against the previous names will need regenerating.
- **core**: let a declared response retract the placeholders it supersedes ([#181](https://github.com/docuccino/docuccino/pull/181))
  - the `inferred-response.unpinned-redirect` diagnostic is now `lint.unpinned-redirect`. Anything filtering on the old code, or safelisting it under `diagnostics.accept`, needs the new name.

### Bug fixes

- **laravel**: stop three help strings prescribing a remedy that changes nothing ([#187](https://github.com/docuccino/docuccino/pull/187))
- **laravel**: remove an ignored parameter late enough that it stays removed ([#186](https://github.com/docuccino/docuccino/pull/186))
- **laravel**: read a docblock example as the type its schema declares ([#180](https://github.com/docuccino/docuccino/pull/180))
- **core**: honour a document's configured format samples in the Postman collection ([#179](https://github.com/docuccino/docuccino/pull/179))

## v0.8.5

### Features

- **laravel**: share the pagination envelope links and meta across page components ([#177](https://github.com/docuccino/docuccino/pull/177))
- **laravel**: let a document override filter descriptions and format samples ([#176](https://github.com/docuccino/docuccino/pull/176))
- **core**: synthesize a property example from the validation rules a request recovers ([#171](https://github.com/docuccino/docuccino/pull/171))
- **laravel**: share one page component per item type and paginator kind ([#169](https://github.com/docuccino/docuccino/pull/169))

### Bug fixes

- **laravel**: stop the diagnostics channel drowning in noise nobody can act on ([#175](https://github.com/docuccino/docuccino/pull/175))
- **laravel**: stamp coverage-span tests from one base and let a reason replace the generic note ([#174](https://github.com/docuccino/docuccino/pull/174))
- **laravel**: let a QB entry's own comment and default outrank its filter class attribute ([#173](https://github.com/docuccino/docuccino/pull/173))
- **laravel**: describe each Query Builder filter by the match it performs ([#170](https://github.com/docuccino/docuccino/pull/170))
- **laravel**: declare the packages the integrations target, and name the real fields separator ([#168](https://github.com/docuccino/docuccino/pull/168))
- **core**: publish the reason a deprecated operation carries ([#167](https://github.com/docuccino/docuccino/pull/167))

## v0.8.4

### Features

- **core**: project tag groups and pass viewer configuration through ([#158](https://github.com/docuccino/docuccino/pull/158))
- **laravel**: document sparse fieldsets as enums of the allow-list ([#154](https://github.com/docuccino/docuccino/pull/154))
- **laravel**: describe and name the include and sort enum values ([#153](https://github.com/docuccino/docuccino/pull/153))
- **laravel**: document include and sort as enums of the allow-list ([#148](https://github.com/docuccino/docuccino/pull/148))

### Bug fixes

- **laravel**: serve each viewer the OpenAPI version it implements ([#157](https://github.com/docuccino/docuccino/pull/157))
- **laravel**: report unreadable attributes, inherit class-level ones, read @deprecated ([#161](https://github.com/docuccino/docuccino/pull/161))
- **laravel**: type string-backed enum route bindings from the enum ([#160](https://github.com/docuccino/docuccino/pull/160))
- **core**: flag unions whose empty branch erases the typed contract ([#162](https://github.com/docuccino/docuccino/pull/162))
- **laravel**: degrade include and sort typing on spatie/laravel-query-builder below v7 ([#152](https://github.com/docuccino/docuccino/pull/152))
- **core**: emit an explicit empty schema for untyped parameters ([#147](https://github.com/docuccino/docuccino/pull/147))

## v0.8.3

### Features

- **laravel**: type QB foreign-key filters off the related model's key ([#142](https://github.com/docuccino/docuccino/pull/142))
- **laravel**: type QB filters off the subject model's primary key ([#141](https://github.com/docuccino/docuccino/pull/141))

### Bug fixes

- **laravel**: let a shared filter class declare its schema via a class-level attribute ([#143](https://github.com/docuccino/docuccino/pull/143))

## v0.8.2

### Features

- **website**: add robots.txt pointing crawlers at the sitemap ([#139](https://github.com/docuccino/docuccino/pull/139))

## v0.8.1

### Bug fixes

- **laravel**: type QB filters off their declared column binding ([#137](https://github.com/docuccino/docuccino/pull/137))

## v0.8.0

### Breaking changes

- **attributes**: add format to the parameter attributes ([#135](https://github.com/docuccino/docuccino/pull/135))
  - `$format` sits before `$required` in the constructors of `QueryParameter`, `HeaderParameter`, `CookieParameter` and `BodyParameter`, so positional arguments past `$description` shift by one; named arguments are unaffected.

## v0.7.0

### Breaking changes

- **core**: classify response-side enum changes as breaking ([#131](https://github.com/docuccino/docuccino/pull/131))
  - docuccino:diff --enforce now fails changesets that add an enum value to, or drop an enum constraint from, a response schema or a referenced component schema; these previously passed as non-breaking.

### Features

- **core**: track component schema direction to refine enum classification ([#132](https://github.com/docuccino/docuccino/pull/132))

## v0.6.1

### Performance

- **inference-phpstan**: replay a recorded file walk instead of re-running the resolver ([#128](https://github.com/docuccino/docuccino/pull/128))
- **inference-phpstan**: harvest a file's methods, closures and assignments in one pass ([#127](https://github.com/docuccino/docuccino/pull/127))

## v0.6.0

### Breaking changes

- **attributes**: address the API consumer with #[Summary] and #[Description] ([#118](https://github.com/docuccino/docuccino/pull/118))
  - `#[DescriptionFromFile('docs/x.md')]` is removed. Use `#[Description(file: 'docs/x.md')]`, which does the same thing and also takes inline prose as `text:`. A second attribute that does almost the same job is a worse API than one that does both — the same reasoning that gave `#[Example]` its `file:` argument rather than a sibling attribute.

### Features

- **laravel**: make contract coverage a post-run command ([#124](https://github.com/docuccino/docuccino/pull/124))
- **laravel**: walk a new install to its first document ([#120](https://github.com/docuccino/docuccino/pull/120))
- **laravel**: point a diagnostic at the page that documents it ([#119](https://github.com/docuccino/docuccino/pull/119))
- **laravel**: read the provenance trail back with docuccino:explain ([#116](https://github.com/docuccino/docuccino/pull/116))
- **laravel**: accept the diagnostic codes you have already read ([#114](https://github.com/docuccino/docuccino/pull/114))
- **laravel**: record your test suite's responses as documented examples ([#109](https://github.com/docuccino/docuccino/pull/109))
- **core**: show several named examples, and read one from a file ([#108](https://github.com/docuccino/docuccino/pull/108))
- **laravel**: assert your test suite against the generated contract ([#107](https://github.com/docuccino/docuccino/pull/107))
- **laravel**: rebuild and refresh the viewer as your code changes ([#106](https://github.com/docuccino/docuccino/pull/106))
- **laravel**: resolve the viewer through its contract and ship a Redoc driver ([#105](https://github.com/docuccino/docuccino/pull/105))
- **core**: lint the document for missing prose, unusable ids and undeclared tags ([#104](https://github.com/docuccino/docuccino/pull/104))
- **laravel**: let --fail-on gate on the info and hint rungs ([#103](https://github.com/docuccino/docuccino/pull/103))
- **laravel**: hint how a mock server should fake a property ([#102](https://github.com/docuccino/docuccino/pull/102))
- **laravel**: document the webhooks an API delivers ([#101](https://github.com/docuccino/docuccino/pull/101))
- **laravel**: document binary, file, streamed and SSE responses ([#99](https://github.com/docuccino/docuccino/pull/99))
- **laravel**: let projects extend the engine's PHPStan configuration ([#90](https://github.com/docuccino/docuccino/pull/90))
- **core**: promote the schema conversion surface used by integrations to a public contract ([#85](https://github.com/docuccino/docuccino/pull/85))
- **core**: emit a Postman collection ([#81](https://github.com/docuccino/docuccino/pull/81))
- **laravel**: write every configured export target in one run ([#80](https://github.com/docuccino/docuccino/pull/80))

### Bug fixes

- **laravel**: widen a rule's values for every entry that names none ([#125](https://github.com/docuccino/docuccino/pull/125))
- **core**: report a credential a recording cannot redact ([#126](https://github.com/docuccino/docuccino/pull/126))
- **core**: place a call's arguments where its readers index them ([#123](https://github.com/docuccino/docuccino/pull/123))
- **core**: agree the example report's verb with how many examples lied ([#121](https://github.com/docuccino/docuccino/pull/121))
- **laravel**: say why a driver's own response never live-reloads ([#115](https://github.com/docuccino/docuccino/pull/115))
- **repo**: stage a cache-invalidation test's disagreement in its own directory ([#110](https://github.com/docuccino/docuccino/pull/110))
- **laravel**: document a rendered view as text/html instead of reflecting it ([#98](https://github.com/docuccino/docuccino/pull/98))
- **inference-phpstan**: gate the throw-registry rescue on the resolved callee ([#89](https://github.com/docuccino/docuccino/pull/89))
- **laravel**: reject unknown option values and diagnose misconfigured keys ([#88](https://github.com/docuccino/docuccino/pull/88))
- **laravel**: publish the real generator version ([#87](https://github.com/docuccino/docuccino/pull/87))
- **laravel**: print diagnostic help text in command output ([#86](https://github.com/docuccino/docuccino/pull/86))
- **core**: surface engine boot failures and stop caching their degraded fragments ([#84](https://github.com/docuccino/docuccino/pull/84))
- **core**: keep the export destination out of the document config hash ([#79](https://github.com/docuccino/docuccino/pull/79))

## v0.5.1

### Features

- **core**: let a finding the whole document reports travel on the route that found it ([#70](https://github.com/docuccino/docuccino/pull/70))

### Bug fixes

- **laravel**: document a page-size key only where the key's value IS the size ([#75](https://github.com/docuccino/docuccino/pull/75))
- **inference-phpstan**: serve a local's value only to the method that wrote it, and only until something rewrites it ([#74](https://github.com/docuccino/docuccino/pull/74))
- **inference-phpstan**: report the file a node was written in, which is not always the file being analysed ([#73](https://github.com/docuccino/docuccino/pull/73))
- **core**: read every form that writes a local, not only the plain assignment ([#72](https://github.com/docuccino/docuccino/pull/72))
- **laravel**: report the handler deferrals a warm build had been coming back without ([#71](https://github.com/docuccino/docuccino/pull/71))
- **laravel**: let a diagnostic name the closure it means without naming the machine ([#69](https://github.com/docuccino/docuccino/pull/69))
- **core**: stop a collision blaming an author for a name nothing claimed, and name the remedy ([#66](https://github.com/docuccino/docuccino/pull/66))
- **laravel**: let the tier that cannot read an error body stand aside for one that can ([#65](https://github.com/docuccino/docuccino/pull/65))
- **inference-phpstan**: read a response named in a local as the response it was named from ([#64](https://github.com/docuccino/docuccino/pull/64))
- **laravel**: document the page-size key a list endpoint really reads ([#63](https://github.com/docuccino/docuccino/pull/63))

## v0.5.0

### Breaking changes

- **laravel**: name only the paging keys an endpoint really reads ([#58](https://github.com/docuccino/docuccino/pull/58))
  - a Spatie Query Builder list endpoint no longer documents a `per_page` query parameter, and documents its page key under the name the paginating call site gave it. An application that really reads a page-size key, or one whose helper renames the page key out of sight, declares it with `#[QueryParameter]`.
- **core**: share one error response between arms that only illustrate it differently ([#51](https://github.com/docuccino/docuccino/pull/51))
  - an application whose operations state one error response with differing examples now publishes one `components.responses` entry with an `examples` map, where it previously published either an inline response per operation or one hash-discriminated component per illustration. The `$ref`s those operations emit, and the type names a client generated from them carries, change accordingly.
- **core**: diff what a client must satisfy, not only what it asks for ([#55](https://github.com/docuccino/docuccino/pull/55))
  - `Changeset::$unreferencedSchemas` is now `$unreferencedComponents` (`unreferencedComponents` in the JSON payload), since a security scheme nothing requires is stood down into the same list. The `ChangeTarget` enum gains a `securityScheme` case.
- **core**: count every parameter an old artifact declares, and print none of its text as written ([#46](https://github.com/docuccino/docuccino/pull/46))
  - a diff whose old side declares parameters on a path item, or reuses one `x-docuccino.id` across two nodes, now reports removals, additions and edits it previously passed over in silence, so `docuccino:diff --enforce` can fail a comparison it used to allow. The finding is real either way — the gate was reading a document it could not see all of.
- **core**: read a diff's $ref'd parameters as the parameters they name ([#43](https://github.com/docuccino/docuccino/pull/43))
  - a diff of a document whose operations share parameters through `components.parameters` now reports parameter removals, additions and edits it previously passed over in silence, so `docuccino:diff --enforce` can fail a comparison it used to allow. The finding is real either way — the gate was reading a document it could not see all of.
- **core**: let the producer of an error response name the component it publishes under ([#40](https://github.com/docuccino/docuccino/pull/40))
  - shared error components are published under the name of the error rather than its status. Laravel's own errors become `BadRequest`, `Unauthorized`, `Forbidden`, `NotFound`, `UnprocessableEntity` and `TooManyRequests` in `components.schemas` and `components.responses`, in place of `Error400`, `Error401`, `Error403`, `Error404`, `Error422` and `Error429`; their `x-docuccino` component ids change with them. Regenerating a client renames its error types to match — the statuses and bodies are unchanged, so only a hand-written `catch` on the old type name needs updating. A status nothing claims a name for is still `Error<status>`. To choose your own names, register an `ExceptionToResponse` or claim over a built-in from an `OperationExtension`; see the docs at /extending/extension-authoring/#naming-the-component-an-error-publishes-under.
- **core**: pair an exported artifact's parameters and schemas by the id it carries ([#38](https://github.com/docuccino/docuccino/pull/38))
  - emitted documents change for existing projects. Response component names are content-derived, so dropping an unbindable member's placeholder from an example re-mints the hash suffix of any component whose example carried one, and those names flow into generated client type names. A request property recovered as `array<string, V>` whose class overrides `rules()` now emits `{"type":"object","additionalProperties":{}}` where it emitted `{"type":"array"}`. Regenerate and re-commit the artifact you diff against.

### Features

- **laravel**: tell a consumer how to ask for the next page, not just which one they are on ([#52](https://github.com/docuccino/docuccino/pull/52))
- **laravel**: let the render method that built an error body name it ([#54](https://github.com/docuccino/docuccino/pull/54))
- **laravel**: let an exception name the error component it publishes under ([#45](https://github.com/docuccino/docuccino/pull/45))

### Bug fixes

- **core**: tell the truth about two changes the diff went quiet on ([#61](https://github.com/docuccino/docuccino/pull/61))
- **laravel**: let a thrown message name a file without naming the machine ([#60](https://github.com/docuccino/docuccino/pull/60))
- **inference-phpstan**: read a match arm's several conditions as alternatives, not requirements ([#57](https://github.com/docuccino/docuccino/pull/57))
- **core**: make every byte a diff prints, and every node it pairs, survive the artifact ([#56](https://github.com/docuccino/docuccino/pull/56))
- **repo**: finish escaping at the render boundary, and guard the fixture app against drift ([#53](https://github.com/docuccino/docuccino/pull/53))
- **core**: stop a schema no operation reaches failing the diff gate as breaking ([#50](https://github.com/docuccino/docuccino/pull/50))
- **repo**: stop the cold type-coverage run deadlocking in a forked child ([#49](https://github.com/docuccino/docuccino/pull/49))
- **laravel**: escape a diagnostic where it is printed, not where it is written ([#48](https://github.com/docuccino/docuccino/pull/48))
- **inference-phpstan**: stop promising a body member the response sometimes omits ([#44](https://github.com/docuccino/docuccino/pull/44))

## v0.4.0

### Breaking changes

- **core**: name the thing a diagnostic's reader must go and change ([#37](https://github.com/docuccino/docuccino/pull/37))
  - `identity.duplicate-operation` is renamed to `route.duplicate-operation`. Anything matching that code by name must be updated. The other two renames were added after v0.3.0 and have never shipped.
- **core**: mint every component name from what it is, and stop warning about correct code ([#35](https://github.com/docuccino/docuccino/pull/35))
  - two contested definitions in `components.responses` or `components.securitySchemes` now take content-derived names instead of a first-come `_2` suffix, and the `security` requirements naming them are repointed. A host-bound operation's `servers` URL now carries the port and base path of the document server it inherits from.
- **core**: publish a component under the name its schema earns, not the slot it landed in ([#30](https://github.com/docuccino/docuccino/pull/30))
  - a class-derived request body now publishes under a `Request`-suffixed component name. The facet applies whether or not the name is contested — that is what makes it local, since adding a read endpoint can then only ever *add* a name rather than reassign one. A Spatie `ArticleData` used only as a request body publishes as `ArticleDataRequest` where it published as `ArticleData`, so a generated client renames that type once. Pin the old name with `#[SchemaName]` if you need it unchanged.
- **inference-phpstan**: delete the worker pool and the engine result cache ([#21](https://github.com/docuccino/docuccino/pull/21))
  - docuccino/inference-phpstan no longer ships the bin/worker.php binary or depends on symfony/process, and the @internal Orchestration and Cache namespaces are gone along with PhpStanEngineFactory::createOrchestrated() and ::createCaching(). The docuccino/laravel engine.mode values "orchestrated" and "caching" are removed; setting either now degrades to in-process with an engine.mode-unknown warning in place of engine.mode-not-wired.

### Bug fixes

- **laravel**: warn when a published value came from the build machine ([#34](https://github.com/docuccino/docuccino/pull/34))
- **core**: key a fragment on where a fact was written, and give two identities two components ([#33](https://github.com/docuccino/docuccino/pull/33))
- **laravel**: type a bound parameter from the column it names, and stop publishing the catch-all ([#32](https://github.com/docuccino/docuccino/pull/32))
- **laravel**: document a route bound to a host as an operation of its own ([#29](https://github.com/docuccino/docuccino/pull/29))
- **inference-phpstan**: serve a memoised response shape only to a caller that could have earned it ([#27](https://github.com/docuccino/docuccino/pull/27))
- **core**: share an error body by its shape, not by its wording ([#26](https://github.com/docuccino/docuccino/pull/26))
- **laravel**: document rate-limit headers by meaning, not by value ([#24](https://github.com/docuccino/docuccino/pull/24))
- **laravel**: emit real types where the schemas documented nothing ([#23](https://github.com/docuccino/docuccino/pull/23))
- **laravel**: make the fragment cache safe to turn on, and warm builds cheap ([#20](https://github.com/docuccino/docuccino/pull/20))

## v0.3.0

### Breaking changes

- **core**: carry node identities into exported OpenAPI so the diff stays semantic ([#18](https://github.com/docuccino/docuccino/pull/18))
  - `docuccino:export` writes an `x-docuccino-id` member on every node of an OpenAPI artifact. Re-exporting an existing artifact shows that as a one-time diff; pass `--drop-ids` for the previous bytes. Emitting through the library is unaffected — `OpenApi32Emitter::emit()` still drops every Docuccino member by default.

### Features

- **laravel**: recover the Query Builder allow-lists a method or a constructor builds ([#19](https://github.com/docuccino/docuccino/pull/19))

### Bug fixes

- **laravel**: illustrate an error member with the value its schema states ([#16](https://github.com/docuccino/docuccino/pull/16))

## v0.2.1

### Bug fixes

- **laravel**: document an error response under the status its body states ([#14](https://github.com/docuccino/docuccino/pull/14))

## v0.2.0

### Breaking changes

- **laravel**: document spatie's inherited POST 201 default ([#10](https://github.com/docuccino/docuccino/pull/10))
  - a POST action returning a spatie Data class without its own `calculateResponseStatus()` override is now documented `201` instead of `200`. This matches what the application actually returns, but it changes emitted output — and so a `docuccino:diff` result — with no action from the user. An app that genuinely answers 200 on a POST is one that overrides the method, and the override is still read first.
