// Package docs says of an API what its code cannot: which statuses an operation answers with, what a parameter is
// for, what stays out of the document. Docuccino reads the calls in the source.
//
// They stand in a function named _, which the compiler checks and leaves out of the program. A file may have any
// number of these, each with any number of declarations:
//
//	func _() {
//		docs.Operation(Index, docs.Summary("List posts"))
//		docs.Operation((*Posts).Show, docs.Response[Post](200))
//		docs.Type[Post](docs.SchemaName("BlogPost"))
//	}
//
// Where a file or a URL holds the text or the value, the argument itself is "" or nil:
//
//	docs.Describe("", docs.File("docs/posts.md"))
//
// # Fields
//
// What is said of a field stands in its tag, under the key docs, and the compiler does not check it:
//
//	State string `json:"state" docs:"enum=draft|sent;example=draft"`
//
//	hidden              Hidden: leave the field out of the type
//	enum=draft|sent     Enum: every value the field takes, or each item of a list
//	example=draft       Example: an example value
//	description=...     Description: what the field holds, where a doc comment does not say it
//	mock=safeEmail      Mock: the expression a mock server evaluates for it
//
// A ; ends an attribute and a | ends a value, and nothing around them is trimmed. A \ before either, or before
// another \, means the character itself. Go reads the tag as a quoted string first, so between back quotes it is
// written twice: `docs:"description=one\\;two"`.
//
// A value of enum or example has the field's own type: text for a string, and a number, true or false as Go writes
// them. A type with a MarshalText method, such as time.Time or a UUID, and a []byte take one text, as they are sent. A
// pointer takes what it points at, and any other slice or array takes values of its items. A field of any other type
// takes neither, and nor does one with a MarshalJSON method alone, because the source does not show what that writes.
//
// An attribute that is not listed here or is there twice, a value too many or missing, one that does not fit the
// field, and any other use of \ are reported, and none is ignored.
package docs

// Unstated stands in place of a type that is not stated: Response[docs.Unstated](404).
type Unstated struct{}

// Value is one value of a closed list.
type Value interface {
	~string | ~bool | ~float32 | ~float64 |
		~int | ~int8 | ~int16 | ~int32 | ~int64 | ~uint | ~uint8 | ~uint16 | ~uint32 | ~uint64
}

// Where a parameter travels, for In and RenamedParameter.
const (
	Query  = "query"
	Path   = "path"
	Header = "header"
	Cookie = "cookie"
)

// An OperationAttribute can be written on a function that answers a request.
type OperationAttribute interface{ onOperation() }

// A RendererAttribute can be written on a function that turns an error into a response.
type RendererAttribute interface{ onRenderer() }

// A TypeAttribute can be written on a type.
type TypeAttribute interface{ onType() }

// Operation documents a function that answers a request. It is any function or method, by its name, since frameworks
// differ. It returns nothing, so call it in a function named _:
//
//	func _() {
//		docs.Operation(Index, docs.Summary("List posts"))
//	}
func Operation(handler any, attributes ...OperationAttribute) {}

// Renderer documents a function that turns an error into a response. Call it in a function named _:
//
//	func _() {
//		docs.Renderer(WriteError, docs.ErrorComponent("Problem"))
//	}
func Renderer(function any, attributes ...RendererAttribute) {}

// Type documents a type: a body, an error, a webhook the application sends, a validation rule, or a change of the API's
// version. Call it in a function named _:
//
//	func _() {
//		docs.Type[Post](docs.SchemaName("BlogPost"))
//	}
func Type[T any](attributes ...TypeAttribute) {}
