# Design: Docuccino in more than one language

Status: **proposed (2026-12-28), and not built** but for one trial: the parameters of a signed URL and of
JSON:API pagination can be written as a bundle and read back, in tests only. The schemas and examples in
[`multi-language/`](./multi-language/) are drafts, unpublished. Where this disagrees with
[`uir-and-extensions.md`](./uir-and-extensions.md), that document describes what ships.

## 1. The decision

Laravel now exists in Go and Rust as well as PHP, and Symfony is a likely fourth target. We want one
core, a small package per framework, and no core release every time a package is supported.

1. **The boundary is data.** An adapter reads an application and writes a versioned JSON **facts
   bundle**. The core turns that into a document. Neither side calls the other's code.
2. **Facts describe the API, not the package that produced it.** "`sort` accepts these values,
   separated by commas", never "query-builder v7 has these sorts".
3. **The core moves to Rust**, after the boundary has been proved using the PHP core we already have.
4. **Every language keeps its own analyser.** PHP keeps PHPStan.
5. **The core is extended with data first.** A YAML or JSON **pack** teaches it new names. Code is for
   what data cannot say, and is written in the user's own language.

## 2. What is shared today

| Part | Where it is | Plan |
|---|---|---|
| Document in, document out: canonicalising, diff, emitters, lint, overlays, contract checks, reading | `php/core`, about 41k of 70k lines (23k without blank lines and comments) | Share |
| Facts to document: rules to schema, parameters, component naming, error components | Mixed through `php/core` and `php/laravel` | Separate, then share |
| Code to facts: types, docblocks, attributes, routes | `inference-phpstan` (about 19.6k lines), parts of `php/core`, most of `php/laravel` | One per language |

The first row is close to separate already. With no Laravel booted, it emits the `worked-example`
OpenAPI 3.1 golden byte for byte and diffs two documents. It still imports a few classes from the
wrong side (`Draft\SchemaKeywords`, `Extensions\Schema\ComponentNames`, `DocumentTransformer`).

The Query Builder integration shows where the middle row divides. `QueryBuilderParameters` turns
what was recovered into parameters and reads no PHP, so another language can port it line for line.
`QueryBuilderTraceVisitor` walks PHP syntax, and is what each language writes for itself.

## 3. Layers

```
core (Rust)             facts → document → diff, emit, lint, check
├── PHP toolkit         PHPStan engine, docblocks, attributes, reflection
│   ├── Laravel         routes, form requests, Eloquent, Spatie packages
│   └── Symfony         routes, constraints, serializer groups
├── Go toolkit          go/packages and go/types analysis, doc comments
│   └── Laravel Go
└── Rust toolkit        type and macro analysis, doc comments
    └── Laravel Rust
```

- The **core** knows HTTP, JSON Schema and OpenAPI. It names no language, framework or package.
- A **toolkit** knows a language, and turns its types and comments into facts.
- An **adapter** knows a framework and the packages around it. It should be the small part.

Two things in the way of the PHP toolkit: `inference-phpstan` requires Larastan, which has to become a
Laravel add-on before Symfony can use the engine, and `php/core` still names Laravel in a few places
(`ResolvedExtensions::SHIPPED_PACKAGES`, `DiagnosticDocs`).

## 4. The facts bundle

Schema: [`facts.schema.json`](./multi-language/facts.schema.json).

| Member | Holds |
|---|---|
| `facts` | The format version |
| `adapter` | Name, version, language, framework |
| `packages` | Installed packages and their resolved versions |
| `settings` | What the core needs of `docuccino.yaml`, from an adapter that reads the file itself |
| `securitySchemes` | What each scheme named by a `security` fact is. One in `docuccino.yaml` with the same name wins, with a diagnostic when they differ |
| `responses` | Each answer the application shares between operations itself, which a fact names with `sharedResponse` |
| `packs` | Packs the adapter found, inlined (§6) |
| `types` | Every named type: fields, enum cases, another type such as a union, or a literal JSON Schema |
| `operations` | One entry per method, path and host: who may call it, and a list of facts |
| `webhooks` | One entry per name and method the application calls on somebody else, with facts as an operation has them |
| `apiVersions` | Where the document is one version of an API: every version there is, and what changed in each |
| `diagnostics` | What the adapter has to report itself, such as a route it could not read. Each has a `severity`, a `code` and a `message`, and may have a `source`, the `routeSignature` it is about and `help` |

Document settings stay in `docuccino.yaml`, which the core reads directly. A bundle holds one document's operations,
because what is found of one depends on those settings.

PHP reads the file itself, since code of the application can change what it says, and sends `settings`: what the core
needs, by a closed list (`BundleSettings`), and the hash of the whole. The rest is left where it is, because a bundle can
leave the machine and a settings file may hold what its author never meant to send. `servers` has the application's own
URL where the file names none. Tags go through code as well, so PHP sends each operation's as they are published, as a
fact, and no `group`.

A bundle is still not as public as its document. The `allow` lists of the lints and the `patterns` of the leakage lint are
in it, and no document shows those. The core takes a directory that `settings` names only inside the project it runs in.
A part of a setting that cannot be used is left out and named, and what is beside it stays. A `security.document` nested
too deep has the whole bundle refused, as a document without it would say that anybody may call.

### Facts

| Fact | Says |
|---|---|
| `operation` | What is said of the operation as a whole: its operation id, prose and tags, whether it is deprecated or internal, and the `servers` it is on where they are not the document's |
| `parameter` | One path, query, header or cookie parameter, or part of what is known of one |
| `body` | The request body, its media types, and whether it may be left out |
| `response`, `error` | A status, its body, media type and headers. The status may be `5XX` or `default`. An answer at anything else, `5xx` included, is left out and reported as `response.status-invalid`, as it is where an extension writes one |
| `response.examples` | Bodies sent at a status in one media type |
| `response.settled` | Somebody named the status that `3XX` or `default` only stood in for |
| `security` | Which schemes satisfy the operation |
| `authorization` | What a caller must have been granted beyond that: permissions, roles or token abilities |
| `native` | "I saw this and could not translate it" (§6) |
| `openapi` | A literal OpenAPI fragment, for anything no fact covers, see below |

**An `openapi` fact is one write**: a `value` and the `target` it goes to, at the rank of its `producer`, against
whatever else is said there. The target is a JSON Pointer into the operation, with two differences, because a place in a
list depends on what else is in it: a parameter is named, `/parameters/header:X-Tenant/schema/type`, and so is each
member of a `required`, `/parameters/query:filter/schema/required/status`, whose value is true or false.

- **It can go** to any member of the operation, of a parameter, of a response, or of the schema of either, properties
  included, and to an example of the body, `/requestBody/content/application~1json/examples/paid`. A target that is
  none of those is not read. Inside any other value nothing is written: the whole of it is sent.
- **What OpenAPI has no member for** goes to `x-docuccino`: how a schema is made up for a mock (`/mock`), and what was
  found out about a parameter or a schema (`/facts/` and a name). Of a response there are three: `component` is what the
  error is called, `statusUnplaced` that the status only stands in for one nobody could read, and `schemaDescriptions/`
  and a media type the words of the type its body refers to.
- **A value of the wrong type is not read**, where the member has one, such as a `description` of 5. The schema lists
  them.
- **A `$ref` is sent as it was written**, to nothing or to another file too, and is published so. Only one to a type that
  the bundle has, and the core refuses, goes with that type.
- **`{}` at a parameter, a response, a media type or a schema** only says that it is there.
- **`isWhole`** says a schema is the whole shape, as it does for a `response`. **`isNote`** puts the text beneath
  whatever description wins, and `inDescription` leaves it out where that is the producer's own, which says it already.
- **Null takes away** what is there, except at an example, where it is one.
- **Its producer and its layer may be any**, because an application's own extension chooses both, `overlay` and `config`
  included. A `response.settled` fact may too, as the same extension causes one. No other fact may take those two layers:
  the core applies docuccino.yaml and the overlay files itself.

**An extension of an application only writes**, as `$operation->response('403')->setDescription(…)`, and need not know of
facts. Where the facts of an operation are kept, its draft keeps each such write as one: `openapi`, or
`response.examples` and `operation` for an example and for the words about a body, which say the same. Built-in
extensions state a fact with a meaning wherever there is one.

Pagination has no fact, see §5. Nor has a Query Builder: a sort, an include or a filter is a `parameter`, because once an
adapter has read its package's configuration there is nothing left to say of one that a `parameter` does not. We
looked for a difference in grammar between the PHP, Go and Rust packages that a kind of its own would have to state,
and the three examples say the same.

### Literal types

A type may arrive as a finished JSON Schema in `schema`. PHP sends one only where its `fields`, its `cases` or a
`type` would not publish the same, or where a field has a limit or an example, and a test counts what is left. The
`cases` of an enum are all there are. Their names are published as `representation.enums.naming` spells them, and
those in a literal as they were sent. Any type may leave out `identity`, because some shapes stand for no type of the
application.

A `parameter` or a `body` fact may do the same, with a `schema` in place of its `type`. PHP sends one only where no
`type` would publish the same schema, such as an object with properties. A test counts these too. A `$ref` in one, like
a `ref`, names a key of `types`.

### Fields

A field says beside its type what a parameter says beside its own, and publishes the same keywords for it:
`constraints`, a `default`, `examples` (the first is published) and a `description`. It may also be `nullable`,
`deprecated` or `blankAsNull`. So a request type with rules needs no literal `schema`.

- **What cannot be read never makes a field take less.** Without a constraint, a default or an example the field only
  says less, so it stands without that part, with a report. A `nullable` that is no yes or no, or a member the core does
  not know, may mean the field takes more, so the type is left out.
- **`nullable` comes after the constraints**, so null is taken whatever they list.
- **`blankAsNull` says that the server reads an empty string as null.** The type stays as it is, and the document
  carries it as the fact `blankAsNull` for the tools that check what a client sent. Only a field that takes null has it:
  anywhere else the blank becomes a null that is refused.
- **A `default` has to be a value the field takes**, limits and all, because nothing holds it to them later. What a type
  it names takes is not looked up, so there any value but null stands.
- **A field that names another type says `nullable` itself** if it takes null, though that type may too. Without it a
  `default` of null or `blankAsNull` is reported and left out.

Rules with no constraint of their own still need a literal `schema`: that the items of a list differ, how many keys an
object has, and a limit on the values of a map.

### Limits

A bundle comes from another program, so the core reports what goes past one of these. A type past its own is left
out, no type is read past their number and no workflow step past theirs, and nothing at all past the size or the nesting
of the bundle:

| | At most | Largest seen in PHP |
|---|---|---|
| Bytes of a bundle, asked before it is decoded | 16 MiB | 0.5 MB of types |
| Nesting of a bundle, and of what an `openapi` fact writes with its `target` counted | 112 | 17 in our tests |
| Types | 20,000 | 375 |
| Nesting of the schema a type is published as | 64 | 12 |
| Segments of a `namespace` | 32 | 10 |
| Characters of a whole `namespace` | 512 | 78 |
| Characters of a key, `identity`, `name`, `view`, `component` or segment | 512 | 78 |
| Workflow steps of one operation | 1,000 | 1 in our tests |
| Diagnostics | 10,000 | 14 in our tests |
| Characters of a diagnostic's `message` or `help` | 65,536 | 382 in our tests |

A whole document nests at most 128 deep, and one that nested deeper could not be written.

A number too large for a 64-bit float, such as `1e999`, cannot be written either, so nothing is read of a bundle that
has one.

### Rules

- **Facts carry resolved values.** If an application renames `sort` to `order`, the adapter sends
  `"name": "order"`. The core never knows there was a default.
- **`packages` is not an input to the core's code.** Only a pack's `when` may read it. The day the core
  contains "if Go", the boundary has failed.
- **`closed` says a list is complete.** For a set of values it also promises that nothing else is accepted,
  and only then does the core publish an `enum`. A partly read set is `closed: false`, which publishes a
  string and a diagnostic.
- **A list of values is what the server accepts, as a request sends it**: `title` and `-title`, never "`title`, in
  either direction". `delimiter` says they may be sent together in one value.
- **A filter that is not listed** may be refused or ignored. An adapter that knows it is refused states the `error`
  that answers it.
- **A default does not make a value optional.** A framework can apply a default and then refuse it, so the core
  never works `presence` out from `default`. One fact of a parameter has to say it, and the others may leave it out.
  Where none does, a path parameter is reported and published as required, because a path always has all its
  parameters. Any other is published without it, which means optional.
- **A body is required** unless it says `"presence": "optional"`. A `body` fact says all there is to say of the
  body, so facts do not combine: the one that wins is published whole. `mediaTypes` lists each type that may carry
  it. Two media types with bodies that differ cannot be said yet.
- **An adapter says where input is read.** Laravel's rules check the body of a `POST` and the query of a `GET`, so the
  same rules are one `body` fact there and a `parameter` for each field here. What a rule checks in a header is said
  of that header.
- **A field that turns on another is described in words**, such as "Required when `type` is `card`.", where no limit
  says it. The words are part of the field's description.
- **Several facts for one status are parts of one answer**, and what wins is decided keyword by keyword. An
  adapter that finds two bodies of one media type sends their union as one fact. A fact that knows the whole shape
  says `isWhole`, and one that names a media type a range could only stand in for says `namesMediaType`.
- **A body an error sends says `isThrown`**, and its `component` is then the name of that body. The core publishes it
  beside a body the operation returns at the status, in an order made from what they say.
- **An error is stated as it is sent**, after the application's own exception handling. Which bodies are shared, and
  which name wins, the core decides over the whole document.
- **The headers of a status are stated together**, because the document takes them from one producer.
- **An `operation` fact says what will be published**, and may say only part of it: the docblock's summary and
  the attribute's are two facts. PHP's `tags` have been through `tags.map` already, because a mapper can be a
  class of the application's. An adapter that states no tags sends a `group`, such as `Post` for a
  `PostController`, which `tags.default_strategy` may use.
- **An operation's `name` is its operation id where no fact states one**, at the lowest layer, unless
  `representation.operation_id` asks for something else. It is published exactly as it was sent, so nothing another
  operation is called can change it. Two operations of one name are published with one id and a
  `route.duplicate-operation-id` warning. OpenAPI wants an id to be unique, so an adapter states an `operationId` for
  each method of one route, as Laravel's in PHP does: `posts.update` for the `PUT`, `posts.update.patch` for the `PATCH`.
- **An operation's `route` is what reports call it**, where the application writes it another way than it is
  published: `GET /posts/{page?}` for `/posts/{page}`. An adapter reports itself what only it can see: which
  controllers share a default tag, and which security schemes or shared responses wanted one name.
- **`source` and `dependencies` change nothing that is published.** On a type or an operation, `source` is where it is
  written, and `dependencies` lists the files that what is said was read from. The core accepts both and makes nothing
  of them yet.
- **`representation.filters` is the core's to follow**, and no adapter reads it. An adapter says what a request may
  send: `status`, with `"memberOf": "filter"`, its type and its `delimiter`. The core publishes that as
  `filter[status]`, or as a member of one `filter` object, where OpenAPI has no place for the `delimiter`.
- **`keyOptional` says a request may leave the key out.** The Query Builder reads `fields=id` as `fields[_]=id`, so
  the fact is `_`, a member of `fields`, with `"keyOptional": true`. It is published as `fields`, or as `_` in an object.
- **`group` describes the members together**, as "Filter the result set." does. It is sent only as them, so it is
  published only where they are one object.
- **The core spells what is sent.** `keys`, `delimiter` and `memberOf` say how a request looks, and the core knows
  which `style` and `explode` that is. That is why a fact is better than an `openapi` fragment whenever one exists.
- **The core names the values of a closed list**, because an SDK needs an identifier for `-title` and
  `representation.enums.naming` says how it is given one. An adapter sends `names` only where the application has
  them, such as the cases of an enum, and `descriptions` where it has those: one for each value, in their order. The
  list an author declares is published as they wrote it, so an adapter sends `names` with one whose values are no
  identifiers.
- **An operation says what it can be linked by, and the core writes the links.** `links` is no fact, because nothing
  competes for it. It says which record and column each path parameter is looked up by, which columns an answer sends
  as they are stored, and what an author linked. A part that cannot be read is left out whole, which costs a link and
  never makes a wrong one. Where a fact about an answer was not read, what its answers give is not used either.
  The join needs nothing from the adapter: `compileBundle()` makes it over the finished document, before the lints.
- **An operation says which step of a workflow it is, and the core puts the workflow together.** `workflowSteps` is no
  fact either, for the same reason. Each names its `workflow` and its `order` in it, and may have an `id`, a
  `description`, the `parameters` and the `body` it is called with, a `contentType`, and `outputs` for later steps to
  read. The core sorts the steps, finds where each parameter travels, reports what does not add up, and adds the prose
  and inputs that `docuccino.yaml` has for the workflow. A step that cannot be read is left out whole, with a report.
  One an author wrote and the adapter cannot send has `unreadable`, the reason, in place of all but its `workflow`.
- **An adapter says what changed between two versions of an API, and the core makes the older document.** A change has a
  `name`, the version it is `since`, the operations it `appliesTo` and its `edits`, each of a closed list of kinds such as
  `responseField.renamed`. The core orders the changes, applies those newer than the document to the finished document,
  newest first, and then joins the links and the workflows, so those read the names of that version. An edit that
  cannot be read is left out with a report. A change whose version or scope cannot be read is left out whole: it
  would reach operations it was written to leave alone. An adapter reads no code to find a change. What an author did not
  declare stays as it is today in every version.
- **Paths are relative to the project root.** The schema refuses a leading `/`. In the words of a diagnostic only the
  adapter can tell a path from a route, so it makes them relative before it sends them.
- **Every report made before there is a document is in the bundle**, so a document made of the bundle alone reports what
  a normal build does. That goes for what is said once of all the operations together, and for now for what is wrong
  with `docuccino.yaml` and the content pages, which PHP still reads. What is wrong with the finished document is the
  core's to say. An application's own document transformer reports only where it runs.
- **Every fact has a producer and a layer**, so today's precedence rules carry over unchanged. Within a layer
  the higher `specificity` wins, and the first stated wins where that is equal too.
- **An operation's facts are an ordered log.** Every one is applied, and what wins is decided field by field, so
  two facts about one parameter can each supply part of it.
- **What an author declares of a parameter is its whole type.** At the `attribute` layer the type takes the place of
  what was found, and any other fact only adds to it. A declared `filter[status]` is a parameter of its own, unless
  `filter` is published as one object: then it describes that member.
- **The adapter translates validation rules.** `required_if` or `not_in` reaches the core as a neutral
  constraint, never as a rule name. Rule names are a framework's, and what they mean moves between its
  releases, so only the adapter can read them. Each adapter writes its own translation.

### When the two sides are different versions

The schema is strict, because it is what adapters are tested against: an unknown fact or member is refused.
The core fails on a bundle it cannot be sure to have understood, with what to do about it, because a document made of
half an application looks like a whole one:

- **It is not a bundle**: broken JSON, more than 16 MiB, nested more than 112 deep, or a number too large to write.
- **An unknown major version.** An unknown minor one is read.
- **A part it must have is missing**, of the bundle, an operation, a webhook or a fact: whatever the schema requires of
  those.
- **A kind of fact nobody knows.** A `native` fact is one everybody knows, though so far nothing reads it.

Anything else it cannot read it does without, and reports as a `facts.unread` warning:

- **An answer that could not be read** may have been a status no other fact names, or a body unlike the one they
  give. The status it was about stays, or `default` where that is not known, and every body it could have been
  about becomes one of any shape. That goes for a fact of any kind that affects `response`, other than an example.
- **An unknown member of a known fact** is reported and ignored. So a member that would change what the
  others mean may not be added: it has to be a new fact. A `security` or `authorization` fact with one is
  refused all the same, because ignoring a mistake there could publish an operation as easier to call.
- **A type the core refuses** is reported, and every type that leads to it, directly or through others, becomes
  `{}` whole, with a report naming what was lost. So does the type of a fact that leads to it. Widening only the
  reference would not do: under `not` or `oneOf`, accepting more in one place refuses more in another.
- **An author can declare what no request can carry**, such as a header called `Bad Name` or a parameter called `""`.
  The PHP adapter publishes it as it was declared, and sends it as `openapi` facts, since no `parameter` may be
  called that.

### When an operation is left out

An operation published as open when it is not is the one mistake the core may never make. So it reports the
operation and leaves it out of the document wherever it cannot be sure who may call it:

- **A fact that could not be read may have said so.** It affects `security`, or the `operation` as a whole, or does
  not say so that it can be read what it affects. That goes for a fact of any kind, `native` and `openapi` included, and for an `openapi`
  fact whose `target` is outside the parameters, the body and the responses.
- **It does not say who may call it, or its facts say otherwise.** Every entry states the `security` the operation
  ends up with, `[]` where that is none, and in `authorization` what a caller must have been granted beyond it. They
  repeat what the facts add up to, the document's own security included, and that is what they are for: without them
  nobody would notice a fact that went missing. They are compared as they would be published, so the order of the
  alternatives and of their scopes counts, and the order of the schemes in one requirement does not.
- **It has two entries**, meaning one method, path and host. They are not merged, and neither wins.
- **An entry is not written the one way**, such as `get`, `/posts/` or `/a/../posts`. The operation it may have
  meant, here `GET /posts`, is left out with it.

A webhook is left out for a fact that may have restricted it, `internal` included, and for a second entry with its
name and method, however that one spells them. Nobody calls it and it is at no path, so a `security` or `authorization`
fact leaves it out too, and a path parameter is reported and ignored.

An operation the bundle does not have is left out too, as is a route that fails to build.

### What happens when a package differs between languages

| Change | What we update |
|---|---|
| A renamed parameter or delimiter the adapter already reads from config | Nothing |
| A changed default in one language's port | That adapter |
| A feature one port lacks, such as `trashed` filters in the Rust Query Builder | Nothing. That adapter never sends it |
| A new kind of filter | That adapter |
| A new query syntax | That adapter sends `openapi`, and we consider a new fact |

## 5. Identity

Ids are what `diff` pairs on, so none of this may move an id an existing PHP document has published.

- **Operations need no change.** Their id is built from the document, method and normalised path, plus
  the host where there is one. No language is involved, so an application ported from PHP to Go should
  pair operation by operation. "Prove the rewrite kept the contract" is a use case worth testing for.
- **Named types** send `identity`, an opaque string the core hashes and never parses. PHP keeps the bare
  class name it uses now. Other languages prefix theirs: `go:app/models/Post`,
  `rust:app::models::Post`.
- **`namespace` arrives already split and already cased**, because `ComponentNames` walks it to tell two `Post`s
  apart and must not learn `\`, `/` and `::`. A segment goes into a name as it is, so an adapter sends the word
  it wants read: `shop-api` as `ShopApi`. PHP sends its own segments unchanged, so no PHP name moves.
- **`view`** separates several wire shapes of one type. The id hashes `identity`, then `#` and the view where
  there is one, so an identity may not contain `#`. That is how `#request` ids are built today, so no PHP id
  moves.

A type's id does change when an application changes language. `#[SchemaId]` is the existing answer, and
every toolkit owes an equivalent.

### Generic types

An adapter sends **one declaration per instance**, with the shape already substituted. `identity`, `name` and
`namespace` are the generic type's own, and `arguments` holds its type arguments. The core derives the id and
the name. It does not substitute, because it often could not: Laravel Go's
`Paginator[T]` has no public fields and builds its JSON inside a function.

- **The id** hashes `[identity#view, ...arguments]`. With no arguments this is today's hash.
- **What counts in an argument** is whatever changes the JSON or what is accepted: kind, format, presence,
  nullability, constraints and enum values, with keys, fields and union members sorted. A union inside a union counts
  as one, and a union of one type as that type. `description`,
  `examples`, `default`, `deprecated`, `source`, `component` and a `note` do not count. Today's inline schema
  hash is close, but it does count `default` and `deprecated`. A `ref` counts as the tuple of the type it names, which
  is hashed as that type's own id: so an argument stays short however many generic types are inside one another. A type
  with no `identity` has no id to count as. `blankAsNull` does not count either, since the JSON stays the same.
- **Send every argument**, in order, with defaults filled in, even one that never reaches the JSON. Leaving one
  out would move ids whenever an analyser improved. Rust lifetimes are not arguments; a const generic is a
  `literal`.
- **If any argument is not known, send none**, and describe the type at its bounds. An `unknown` or `native`
  anywhere inside one, constraints included, makes it not known. The core leaves out an instance whose arguments it
  cannot read whole, because it would be published for another, and everything that refers to it accepts anything.
  Something unread that does not count, such as a `default` the field refuses, does not leave it out.
- **Two that count the same are one type.** Of declarations with one id, the first by key is published and the others
  refer to it, so its descriptions and the order of its members stand. One that says something else of the JSON is
  reported and left out, and so is a name that another of them asks for.
- **The name** is the arguments, then the type, then the view: `PostPaginator`, `OrderErrorResult`. When two
  collide, the arguments gain namespace segments first, since the generic type's own are the same for both:
  `ShopPostPaginator`. They gain at most 8, then the generic type's own come, then a hash. An argument with no name
  reads as what it is: `PostListResult`, `StringOrNullResult`. The members of a union are in the order of the alphabet
  with null last, however they were sent. Where the arguments make a name of more than 512
  characters, the type's own name stands without them. A `component` beside `arguments` is not read.
- **Recursion.** A type that contains itself with a larger argument never ends. The adapter stops there and
  sends that one without arguments.
- **An argument is not a use.** A type named only in `arguments` is declared but not published.
- **Identities must be unique.** A Go type declared inside a function includes the function's name. Two major
  versions of one Rust crate add the version when both reach the document, the one case where an unrelated
  change can move an id. Rust's `r#` prefix is dropped.

**Pagination needs no fact.** Envelopes differ between frameworks, so the adapter declares its own, and `page`
is an ordinary parameter. PHP keeps what it has: the item's identity with the view `page`,
`simplePage` or `cursorPage`.

What it costs:

- A bundle repeats the shape for every instance.
- An instance's id and name move when an analyser first reads an argument it could not, or a constraint
  inside one.
- Renaming `Post`, or adding a type parameter, moves the id of every instance involved. A pin prevents the first.
- An argument that never reaches the JSON gives two identical components, and shows in their names.
- `ComponentRegistry` takes the segments a bundle declares, and reads them off a PHP class name only where nothing
  declared any.
- **PHP sends no `arguments` for now**, so its documents do not change. Every `Result<X, Y>` still shares one
  `Result`. Splitting them is better, but it renames components, so it will be a separate, announced, opt-in
  change.

The seven layer names stay. `docblock` means the language's doc comments, and `attribute` means whatever
the author wrote for a tool to read: PHP and Rust attributes, or in Go struct tags and calls of a small package.

### What an author writes

[`attributes/catalogue.yaml`](../../attributes/catalogue.yaml) is the one definition of the attributes. Every
language's are made from it, with the same names, the same options in the same order, and the same facts. It gives
a reason for each language that goes without one. The PHP classes and the Go package
([`go/docs`](../../go/docs/README.md)) are generated from it.

An attribute is typed code wherever the language allows it, so an editor completes it and a compiler checks it. Go has
no attributes, so it gets a small package:

```go
func _() {
	docs.Operation(Index,
		docs.Summary("List posts"),
		docs.QueryParameter[string]("sort", docs.Description("Newest first with -created_at.")),
		docs.Response[[]Post](200),
	)
}
```

A function named `_` is compiled and left out of the program, so the calls cost nothing. As `var _ = docs.Operation(…)`
they would run when the program starts, and a handler that is a method of a nil pointer would stop it. The functions
return nothing, so that form does not compile. `docs.Unstated` stands in the brackets where the author states no type.

What is said of a field stands in its struct tag, the one place Go has for it, and prose may stand in a doc comment. There
are no `//docuccino:` comments, because no editor completes one and no compiler refuses a mistake in it.

**What the Go reader owes.** It reads the source and never runs it.

- It reads calls that stand directly in a `func _()`. It reports one that stands anywhere else, such as in `init` or
  in a `var`, and shows the way to write it. It also reports an attribute that stands there alone, such as
  `docs.Summary("x")`, since it says of what only inside `docs.Operation`, `docs.Renderer` or `docs.Type`.
- It reads literals, constants, and composite literals of them. It reports a variable, a call of another function and
  options passed as a slice, and guesses none of them.
- It reports what the compiler lets through: a handler that is not a function by its name, as in
  `docs.Operation("text")`, a status outside 100 to 599, and a list whose values do not fit the type beside it.
- It reads a tag as the [comment of the package](../../go/docs/docs.go) says, and reports every other. The cases in
  [`tag_test.go`](../../go/docs/tag_test.go) are the reader's too.

**Nothing in Go is published before the maintainer has chosen where it lives.** The module's path is in every import, so it
cannot change afterwards. It is either `go/docs` in this repository, with tags such as `go/docs/v1.2.0`, or a repository
of its own that is split off as those of the PHP packages are.

**Constants are not a closed list.** Any value of a Go type can be sent, whatever constants it has, so they are
published as an `enum` only where a rule enforces them. An attribute on one field or parameter may state a closed
list, because its author then vouches for it. No setting does so for all of them.

## 6. Extending the core

Five ways, simplest first. All but packs exist today.

| | What it is | Use it to |
|---|---|---|
| **Config** | `docuccino.yaml` | Choose between things the core already does |
| **Pack** (new) | YAML or JSON | Say what an unfamiliar rule, type, error or middleware means |
| **Overlay** | OpenAPI Overlay files | Correct the finished document |
| **Additions** | Plain OpenAPI files | Add routes the code does not have |
| **Code** | An extension in the host language | Do anything needing logic or the application's own code |

### Packs

An adapter often recognises that something is there without knowing what it means: a custom rule, a money
type, a middleware that requires a header. It sends that as a `native` item:

```json
{ "native": { "kind": "constraint", "id": "Acme\\ApiKit\\Rules\\Words", "args": { "max": 40 } } }
```

A pack supplies the meaning:

```yaml
pack: 1
name: acme-api-kit
when: { package: acme/api-kit, from: '2.0', below: '3.0' }

constraints:
  'Acme\ApiKit\Rules\Words':
    schema: { type: string, maxLength: { $arg: max } }

middleware:
  'Acme\ApiKit\RequireIdempotencyKey':
    parameters:
      - in: header
        name: Idempotency-Key
        required: true
        schema: { type: string, format: uuid }
```

Schema: [`pack.schema.json`](./multi-language/pack.schema.json). Fuller example:
[`pack.yaml`](./multi-language/examples/pack.yaml).

**Where packs come from.** A project lists its own in `docuccino.yaml` under a new `packs:` key. An
installed package may ship one, which the adapter finds the way its ecosystem finds plugins, so
supporting a package can need no configuration. An adapter can carry packs of its own. All of them
travel inside the bundle, so the core opens no vendor directory.

**Named slots, not arbitrary injection.** A pack fills one of four slots: `constraints`, `types`,
`errors` or `middleware`. It cannot patch any path it likes, because overlays do that already, and a
second way in would leave two features arguing over the same bytes.

**No logic.** The only substitution is `{ $arg: name }`, which replaces a whole value and so keeps its
type. There are no conditions, loops or string templates. Once a pack needs an `if`, it should be code;
the alternative is inventing a programming language in YAML.

**Precedence.**
- A pack writes at the `integration` layer, as `integration:<pack name>`. Doc comments, attributes,
  overlays and config still beat it.
- For one native name, `project` beats `package`, which beats `adapter`.
- Two packs of the same origin claiming one name is an error, and **neither** applies. Letting the first
  win would make the document depend on load order.

**When nothing matches**, or an `$arg` is missing, the item stays unresolved and the output widens:

| Kind | Result | Diagnostic |
|---|---|---|
| `constraint` | The field keeps its type, without that restriction | Yes |
| `type` | An unconstrained schema | Yes |
| `error` | The status alone, where it is known | Yes |
| `middleware` | Nothing, where it says which part of the operation it affects. Otherwise the operation is left out (§4) | Only where the operation is left out |

Middleware is silent because most of it has nothing to document, and a warning on every session
middleware would teach people to ignore the channel. An adapter sends none it knows to be harmless, and says
`"affects": "header"` of one that only asks for a header. It says `operation` of one that may turn a caller away.

**Caching.** A pack's bytes and the resolved versions its `when` reads are part of the fragment key.

**What a pack cannot do** is define a new kind of fact. An adapter can already emit the facts or `openapi`
fragment it would expand to.

### Code extensions

Extensions stay in the language of the application. Those that contribute to an operation run in the
adapter, before the bundle is written, so they need nothing new.

Document transformers are harder, because they run in the middle of assembly. The core therefore exposes
two steps, and the adapter drives both:

```
adapter: analyse → bundle
core:    assemble(bundle) → document
adapter: run its own document transformers
core:    finish(document) → lint, canonicalise, validate, emit
```

There are no callbacks across the boundary, so the same shape works for a subprocess, WebAssembly or a
direct call. It does fix an order, which PHP has already: the host's transformers run together, after equal errors are
shared and before an older version of the API is made. One that asks for another place with `#[ExtensionOrder]` is
reported. A bundle carries no code, so whoever writes one names each transformer the document will lack.

### Growing the core itself

- A new fact needs **two adapters that want it**. Until then it is an `openapi` fragment.
- It arrives with conformance cases, a stated `affects`, and a degraded reading.
- An adapter's own integrations use the same facts and packs as a third party's.

## 7. One API, four frameworks

Each application below lists posts, with a sort, and creates one. The bundles are complete files:

| Framework | Bundle |
|---|---|
| Laravel PHP | [`laravel-php.json`](./multi-language/examples/laravel-php.json) |
| Laravel Go | [`laravel-go.json`](./multi-language/examples/laravel-go.json) |
| Laravel Rust | [`laravel-rust.json`](./multi-language/examples/laravel-rust.json) |
| Symfony | [`symfony.json`](./multi-language/examples/symfony.json) |

The Go bundle has one more operation, a paginated list, to show a generic type.

They were written by hand to test the format. They validate against the draft schema, but no analyser
produced them; package versions and the names of framework error types are illustrative. The code below
follows each framework's documentation and has not been compiled.

### Laravel PHP

```php
final class StorePostRequest extends FormRequest
{
    public function rules(): array
    {
        return ['title' => ['required', 'string', 'max:255'], 'body' => ['required', 'string']];
    }
}

public function store(StorePostRequest $request): JsonResponse
{
    return response()->json(Post::create($request->validated()), 201);
}
```

Everything here is recovered today. The work is writing it out as facts. `TypeEngine::trace()` hands
visitors PHP syntax nodes, so it stays inside the PHP toolkit and never crosses the boundary.

The bundle also carries a `native` middleware that the example pack resolves.

### Laravel Go

```go
type StorePost struct {
	Title string `json:"title"`
	Body  string `json:"body"`
}

func (f *StorePost) Rules() validation.Rules {
	return validation.For(f,
		rule.Field(&f.Title, rule.Required, rule.Max(255)),
		rule.Field(&f.Body, rule.Required),
	)
}

func Store(r *web.Request) *web.Response {
	form, err := r.Validate[StorePost]()
	if err != nil {
		return web.Fail(err)
	}
	// ...
	return web.Created(post)
}
```

- **Routes** can come from the running application. `route:list --json` already prints method, URI, name,
  handler and middleware.
- **Every handler has one signature**, `func(*web.Request) *web.Response`, so nothing about the request
  or response is in its type. The analyser follows the body: the `T` in `r.Validate[T]()`, and the
  argument given to `web.JSON` or `web.Created`. Go's own type checker answers what those are.
- **Rules** are read from the `Rules` method's syntax. `Rule` is an interface with only a `Validate`
  method, so a rule value cannot be asked what it means. A `Rules` method may also take the request and
  branch on it, which has to widen.

### Laravel Rust

```rust
#[laravel::input(fills = Post)]
#[validate(authenticated)]
pub struct StorePost {
    #[validate(required, max_length(255))]
    pub title: String,
    #[validate(required)]
    pub body: String,
}

pub async fn store(
    Authenticated(user): Authenticated<User>,
    Valid(input): Valid<StorePost>,
) -> laravel::Result<Created<Post>> {
    let post = create!(Post { user: &user, ..input }).await?;

    Ok(Created(post))
}
```

- **The signature says nearly everything**: `Valid<StorePost>` is the body, `Authenticated<User>` the
  security, `Created<Post>` a 201 with its type. Where a handler returns something opaque, the analyser
  has to read its body as Go's does.
- **Rules are attributes**, so they can be read without running anything.
- **Resolving types is the hard part.** Rust has no runtime reflection and no stable compiler API.

| Way to resolve types | For | Against |
|---|---|---|
| rust-analyzer's crates | Real name and type resolution, no change to the application | No stability promise |
| rustdoc JSON | The compiler's own answer | Needs nightly, and sees signatures only |
| A derive macro of ours | Stable and simple | Every type must be annotated, which fails "best out of the box" |
| The framework's own validation schema | Already exists inside it | Hidden API, and covers input only |

  Start with rust-analyzer's crates, pinned, and ask Laravel whether the validation schema could be
  made public.
- **The Query Builder port** returns its own error type. We found no HTTP status on it, so unlike the
  other two this bundle claims no 400. Whether the framework supplies one needs checking.

### Symfony

```php
final class StorePost
{
    public function __construct(
        #[Assert\NotBlank] #[Assert\Length(max: 255)] public string $title,
        #[Assert\NotBlank] public string $body,
        /** @var list<string> */
        #[Assert\All([new Assert\Length(max: 30)])] public array $tags = [],
    ) {}
}

#[Route('/api/posts', methods: ['POST'])]
public function store(#[MapRequestPayload] StorePost $post): JsonResponse
```

Symfony is here because three frameworks called Laravel share enough ideas to hide a mistake. Trying it
on paper changed the format:

- **Serializer groups** give one class several shapes, which is why types have a `view`. Groups belong to the
  call, not the class, and nested objects follow them. So the view is the groups, sorted and joined
  with commas, on every type below that call. `component` can supply a readable name.
- **Security comes from voters and `access_control` rules**, so `security` is its own fact and middleware is
  only ever a `native` item. Those rules can be the only sign of it, and the first match wins, so the adapter
  has to evaluate them.
- **A normalizer builds an error's body**, not its exception, so the adapter reads the shape there. The default
  is a problem-details body sent as `application/json`; an application may change either. So `error` carries
  both and the core assumes neither.
- **Invalid input is not always a 422.** `#[MapQueryString]` answers 404 by default. The core assumes no status.
- **A date is not always a `date-time`.** An application can print one without seconds, which RFC 3339
  requires. The adapter sends the format only where the output matches it.
- **Blank strings are not turned into null** by default, so `blankAsNull` is set per field by the
  adapter and never assumed.

The format was then checked by hand against two public Symfony applications, by reading them and not running
them. Neither uses webhooks, discriminator maps, API Platform or validation groups, so those are unchecked.

## 8. Why Rust

| | For | Against |
|---|---|---|
| **Rust** | Native in Rust, WebAssembly inside Go without cgo, a binary for PHP, can run in a browser | A port, and PHP installs need a binary per platform |
| **Go** | Simpler to write, easy binaries | Hard to embed in PHP or Rust |
| **TypeScript** | Strong OpenAPI ecosystem | A JavaScript runtime in every install |
| **PHP** | No port | Go and Rust users would ship a PHP runtime |

What the port has to get right:

- **Bytes.** Canonical JSON is a product feature. Number formatting, key order and empty objects must
  match the PHP goldens exactly.
- **Patterns.** Schema patterns are ECMAScript-flavoured and PHP checks them with PCRE. Rust's default
  regex engine has no lookaround, so choose the engine deliberately.
- **PHP's in-process uses.** The contract checker runs inside a test suite, once per request, and the
  viewer runs inside a web request. Starting a process each time would be slow. They stay in PHP until
  something measured says otherwise, held to the core by the conformance suite.

## 9. PHPStan stays

Rewriting the PHP analyser in Rust would discard about 19.6k lines of engine, and what PHPStan and
Larastan know beneath it. PHP would still be needed: the build boots the application to find its real
exception handlers. The core gains nothing from it either, since it only sees facts.

The engine sits behind `TypeEngine`, so a Rust analyser could be tried later. `trace()` would need
redesigning first.

## 10. Conformance suite

"Same behaviour in two languages" needs a test neither one owns.

- **Core cases**: a bundle or document in, exact bytes and diagnostics out. Today's goldens are the start.
- **Adapter cases**: a small application per framework, checked twice, on the bundle it produces and the
  document that follows.
- **Cross-language cases**: the same API in every framework, with an explicit list of where the documents
  may differ. This is what catches two adapters reading one idea two ways.
- **Pack cases**: each slot, a missing argument, a version out of range, a contested name.

Fixtures use idiomatic framework code, as `docs/testing.md` already requires.

## 11. Evidence from tests

A document says what an API promises. **Evidence** says what a test run saw it do. The Laravel package
already records two kinds, contract coverage and example responses. Every language should produce the
same ones, and performance is a third.

| Kind | Says |
|---|---|
| Coverage | This operation and status were exercised, and matched the contract |
| Recordings | This is a real response, redacted |
| Performance | This request ran these queries and took this long |

Evidence never goes inside the document. It differs from run to run, and the document may not. It is a
separate file, joined to the document by operation id, with the commit supplied by whoever uploads it.

### Performance

The question is "what did this change do to this endpoint?", asked of the tests people already have.
**Counts and timings are different kinds of evidence and must not be treated alike.**

One endpoint, written with and without an N+1, over 20 rows. 24 separate processes on a quiet laptop,
with in-memory SQLite. Medians across processes, and for the warm rows of 15 requests in each:

| | Queries | Total time |
|---|---|---|
| First request in the process | 2 in every run | 12.4 ms (11.5 to 24.8) |
| Warm | 2 in every run | 0.33 ms |
| Warm, with the N+1 | 21 in every run | 0.83 ms |

The N+1 added 19 queries, exactly, every time. It added half a millisecond, which is far less than the
spread of a first request, and most tests make only one. A shared CI runner will be noisier. So:

- **Counts are compared exactly** and may fail a build.
- **Timings are a trend.** A very large change may be flagged, under the conditions below. One slow run is
  not a finding.

### What is recorded

Schema: [`performance.schema.json`](./multi-language/performance.schema.json). A complete file, for a request
with an N+1: [`performance.json`](./multi-language/examples/performance.json). One request within it, shortened:

```json
{
  "operation": "op:v1:0123456789abcdef",
  "status": 200,
  "scenario": "Tests\\Feature\\PostsTest::lists posts#1",
  "data": { "class": "sha256:…", "rows": { "posts": 20, "users": 20 } },
  "queries": [
    {
      "sql": "select * from users where id = ? limit 1",
      "tables": ["users"],
      "count": 20,
      "time": 7100,
      "source": { "file": "app/Http/Controllers/PostController.php", "line": 44 }
    }
  ],
  "iterations": [
    { "warm": true, "time": { "total": 14100, "layers": { "application": 6100, "database": 8000, "external": 0 } } }
  ]
}
```

**This format is the part to settle first**, because an observation nobody recorded cannot be recovered later.
Everything built on it can wait. So it holds raw observations: every iteration, and no average, threshold
or verdict. Those belong to whatever reads it, and can change without a new format.

- **Times are whole microseconds**, so no two languages can print one differently.
- **Layers are exclusive and sum to the total.** That is what makes "the slowdown is in the database" a
  subtraction. `application` is what no other layer claimed. A new layer, such as `cache`, takes its time
  out of `application`, so runs are compared by layer only where they measured the same ones.
- **A reader ignores a member it does not know**, so optional detail can be added later.
- **A scenario is compared only with itself**: the test, plus which request within it. A new test that
  loads more data is a new scenario, not a regression.
- **Only like is compared with like**, decided by the two classes below.
- **Only the request is measured**, not the factories that set it up. Transaction statements are left
  out, because test harnesses add their own.
- **Queries are stored as shapes**: placeholders for every literal, and `IN` lists collapsed. No bound
  values, no request or response bodies, and paths relative to the project.
- **"Time in your code" is the remainder** after database and outgoing HTTP time, so it includes the
  framework. Go and Rust can run queries at once, so database time is time with *any* query running,
  not a sum. A query's own `time` can therefore add up to more than its layer.
- **Timing under a coverage driver or debugger is dropped**, since it measures the tool. Counts are kept, and
  the schema refuses the times.

### N+1

- **Suspected**: one query shape repeated from one line within one request.
- **Confirmed**: the count grows when the data does, seen by running the same request over two sizes.

Only the second is proof. The first is still worth reporting, because it names the line. Neither can see
an N+1 in a test that creates one row, so silence is not a clean result and must not be shown as one.

### Query plans, opt-in

A plan says how the database would run a query, which is what an index suggestion needs. It is **off by
default** and has a setting of its own: turning on performance evidence does not turn it on. A project can
also record plans locally and leave them out of what it uploads.

- **Reduced, not redacted.** A database's own plan output repeats values from the query, in conditions and
  elsewhere. So it is never stored. The recorder copies only the members the schema names: the operation, table,
  index, column names and estimated rows. Anything it cannot read becomes `other`.
- **Plain `EXPLAIN`, never `EXPLAIN ANALYZE`**, which runs the query again. Reads only, once per query shape,
  after the measured request so it adds nothing to the timing.
- **Existing indexes come with it**, so nothing suggests an index that is already there.
- **A plan over test data proves little.** With 20 rows a database will often read the whole table and be right
  to, as in the example, where the index exists and goes unused. `statistics` says where the estimates came
  from, and a plan marked `test` supports "worth checking", never "this will be faster".

### Trustworthy timings

An ordinary test gives one cold sample. A useful timing repeats the request after a warm-up, on the same
kind of machine each time. That is a separate, opt-in run over chosen tests, starting with `GET`
requests, since repeating a write changes the data. It suits a nightly job better than a pull request.

### Comparing like with like

| Class | Hashes | Leaves out, and why |
|---|---|---|
| `environment` | CPU model, core count, runtime and database versions | The machine's own identity: hosted CI supplies a new one each run, so it would never match |
| `data` | Database structure, and row counts of the tables the request read | Row contents: factories invent names and emails, so it would never match |

Rows are counted outside the measured request. The `data` class also explains a count: four more queries over
the same data points at the code, and four more over more data may only mean the test changed.

### Flagging a large timing change

All of these have to hold:

1. Both classes match, and neither run was instrumented.
2. The samples are warm. First requests above differed by about 2x with no change of code, warm ones by
   about 10%.
3. The change is large both ways: at least 2x, **and** at least 50 ms. A ratio alone would flag 1 ms
   becoming 2 ms. Both are settings with those defaults, to be corrected from real projects. They belong to
   whatever compares two runs, and are not written into the evidence.
4. It repeats. The best confirmation runs the old and new code alternately on one machine, which needs no
   class to match because everything else is shared.

The result is a warning. A project may choose to make it fail the build.

### What each framework offers

| | Hook | Call site |
|---|---|---|
| Laravel PHP | `DB::listen` | From a backtrace |
| Laravel Go | `QueryListener`; SQL without values | Not supplied, needs a spike |
| Laravel Rust | `db::listen`; SQL, elapsed, values withheld by default | `location` is supplied |
| Symfony | Doctrine middleware | From a backtrace, unchecked |

The Laravel package's `ContractObserver` sees an exchange once it is finished. Measuring needs a start as
well, which is new.

### Where the work happens

Local tools answer questions about **this run**: its query counts, its suspected N+1s, and assertions
against a number written in the test. Comparing builds, following trends and finding change points need
**history**, which belongs to a service that stores it. The core defines the format and keeps no history.

### Operation ids in telemetry

Production traffic needs no recorder of ours. Laravel Go already exports OpenTelemetry traces. An
adapter can add one opt-in attribute, the operation id, to whatever the application sends, which is
enough to join real usage to a contract change.

## 12. Plan

Each step is useful if we stop after it.

1. **Agree this document.**
2. **Divide `php/core`** along §2, inside PHP. Done when no golden moves and an architecture test holds
   the line.
3. **Produce and consume bundles in PHP.** Done when the workbench gives identical bytes through a bundle
   and without one, warm and cold.
4. **Add packs**, in PHP. They are useful to Laravel users immediately, whatever happens to the rest.
5. **Spike Laravel Go** against the PHP core, internally: routes, validation, JSON responses, Query
   Builder. Decide whether to continue.
   Include a port check: the same API in PHP and Go, diffed (§5).
6. **Port the core to Rust**, one stage at a time: read and diff, then canonicalise and emit, then lint,
   then assembly. Each is done when it passes the suite.
7. **Use it on a server first.** A service that only reads and diffs documents needs one platform's
   binary and no extension hand-off, and can run both cores on the same input and compare them.
8. **Release Laravel Go**, then **Laravel Rust**.
9. **Move Laravel PHP onto the Rust core**, and retire the PHP copy where §8 allows.

Go comes before Rust because its type checker is stable and its opaque handlers test the boundary
hardest. Between steps 6 and 9 there are two cores and shared fixes land twice, which is the main reason
not to start step 6 before step 5 has answered its question.

Evidence (§11) does not depend on the port. Query counts and suspected N+1s can ship in Laravel PHP at
any point, and doing so early tests the format before two more languages adopt it.

**Two formats to publish**, beside the document schema: the changeset `diff` produces, and evidence. Both
are read by tools we do not write.

**Not in scope.** Generating client SDKs: the document is the input to tools that do that well. A
telemetry pipeline of our own. Running an application's code anywhere but the developer's machine or CI.

**Repositories.** Keep the monorepo, with `core/`, `php/`, `go/` and `rust/` at the top. `RELEASING.md`
leaves `laravel` unprefixed because it "already says PHP", which is no longer true. Existing names stay;
new ones say their language, as in `docuccino/laravel-go` and `docuccino/laravel-rust`.

**Upstream churn.** Both frameworks were at 0.7.0 on 2026-12-26 and still making breaking changes. An
adapter states the versions it supports and degrades with a diagnostic outside them.

## 13. Open questions

- **Named constraints.** The adapter translates rules (§4), but the draft format cannot yet say a condition on
  another field or an excluded value. Which deserve a neutral name, and which are only ever a `note`.
- **Body formats.** Symfony's `#[MapRequestPayload]` accepts JSON, forms and XML unless told otherwise. Whether
  to publish all of them or JSON alone.
- **Attributes that contradict the code.** An attribute outranks inference, so a wrong one wins. Whether an
  adapter that can see the disagreement should report it.
- **Binary delivery for PHP.** Per-platform Composer packages or a verified download, and what happens on a
  platform we do not build for.
- **Pack trust.** A pack holds no code, but one from a dependency can still change a document. Should the
  build list the packs it applied?
- **Plans per database.** PostgreSQL, MySQL and SQLite describe plans differently. The reduced form is
  unchecked against real output from any of them.
- **Naming a scenario.** Test names differ between runners, and data providers add more. It has to be stable
  across runs and readable in a report.
- **Query shapes across databases.** Whether to normalise with a real SQL parser or a tokeniser, and what to
  do with SQL neither understands.
