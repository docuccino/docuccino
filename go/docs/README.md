# docs

Say about an API, in Go, what its code cannot show: which statuses an operation answers with, what a parameter is for,
what stays out of the document.

> **Not published yet.** Nothing reads these calls so far, no version is tagged, and names may still change, that of
> the module too.

## An operation

Write the calls in a function named `_`, beside the code they are about:

```go
import "github.com/docuccino/docuccino/go/docs"

func _() {
	docs.Operation(Index,
		docs.Summary("List posts"),
		docs.QueryParameter[Sort]("sort", docs.Description("The order."), docs.Enum(Newest, Oldest)),
		docs.Response[[]Post](200, docs.Description("The posts.")),
		docs.Response[docs.Unstated](404),
		docs.Security("oauth2", docs.Scopes("posts:read")),
	)
	docs.Operation((*Posts).Show, docs.Response[Post](200))
}

func Index(w http.ResponseWriter, r *http.Request) { /* ... */ }
```

The compiler checks such a function and leaves it out of the program, so the calls cost nothing and never run. A file may
have several, each with as many calls as you like.

The handler is any function or method, so any router will do. A type goes between brackets, and `docs.Unstated` says that
you state none. A misspelt name, a wrong type or an option in the wrong place does not compile.

Does your project already have a package `docs`, such as the one swag generates? Import this one under another name:
`import apidocs "github.com/docuccino/docuccino/go/docs"`.

## A type

```go
type Post struct {
	Title string `json:"title"`
	State string `json:"state" docs:"enum=draft|sent;example=draft"`
	Notes string `json:"notes" docs:"hidden"`
}

func _() {
	docs.Type[Post](docs.SchemaName("BlogPost"))
}
```

What is said of a field stands in its tag: `hidden`, `enum`, `example`, `description` or `mock`. The compiler does not
check a tag, so Docuccino will report one it cannot read. The [package's comment](docs.go) has the exact rules.

## What is read

The source is read and never run, so write what can be seen in it:

- Literals, constants, and slices, maps and structs made of them are read.
- The handler is named: `Index`, `(*Posts).Show` or `posts.Show`, not a function literal or a call.
- The calls stand directly in a `func _()`, not in an `if`, a loop or another function.
- Variables, calls of your own functions, and options passed as a slice (`options...`) are not read.
- What is not read is reported, with the place, and never guessed.

## Closed lists

Go lets a caller send any value of a type, whatever constants it has, so constants alone are not published as a closed
list. `docs.Enum` and `enum=` are your word that the server takes no other value.

## The rest

`docs.Renderer` documents the function that turns an error into a response. A type that stands for an error, a webhook or
a change of the API's version is documented with `docs.Type` too. Your editor lists every attribute after `docs.`, each
with what it does and where it can be used.

`attributes.go` is generated. To change it, edit `attributes/catalogue.yaml` at the top of the repository and run
`composer sync-attributes`. To test the package, run `go vet ./... && go test ./...` here.
