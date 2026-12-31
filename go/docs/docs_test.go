package docs_test

import (
	"go/ast"
	"go/parser"
	"go/token"
	"net/http"
	"os"
	"os/exec"
	"path/filepath"
	"strings"
	"testing"

	"github.com/docuccino/docuccino/go/docs"
)

type Post struct {
	Title  string   `json:"title"`
	State  string   `json:"state" docs:"enum=draft|sent;example=draft"`
	Notes  string   `json:"notes" docs:"hidden"`
	Author string   `json:"author" docs:"description=Who wrote it.;mock=name"`
	Tags   []string `json:"tags"`
}

type Sort string

const (
	Newest Sort = "-created_at"
	Oldest Sort = "created_at"
)

type (
	State       string
	Money       struct{}
	Missing     struct{ error }
	PostSent    struct{}
	TitleChange struct{}
)

func Index(http.ResponseWriter, *http.Request)             {}
func Store(http.ResponseWriter, *http.Request)             {}
func Fail(http.ResponseWriter, *http.Request, error)       {}
func NewRouter(index, store http.HandlerFunc) http.Handler { return nil }

// Every attribute and option once, as an author writes them.
func _() {
	docs.Operation(Index,
		docs.Summary("List posts"),
		docs.Describe("", docs.File("docs/posts.md")),
		docs.Describe("How to fill it in.", docs.Request(true)),
		docs.OperationID("listPosts"),
		docs.Group("Posts"),
		docs.DeprecatedOperation(docs.Reason("Use the search.")),
		docs.Internal(),
		docs.InDocs("public"),
		docs.ExcludeFromDocs(),
		docs.Response[[]Post](200, docs.Description("The posts."), docs.MediaType("application/json"), docs.SchemaName("Posts"), docs.SchemaDescription("A page of posts.")),
		docs.Response[docs.Unstated](404, docs.ErrorComponent("PostMissing")),
		docs.ResponseHeader[int]("X-Total", docs.Status(200), docs.Required(true)),
		docs.ResponseLink("showPost", docs.Name("first"), docs.Parameters(map[string]any{"post": "$response.body#/0/id"})),
		docs.QueryParameter[Sort]("sort", docs.Enum(Newest, Oldest), docs.Default(Newest), docs.Example(Oldest)),
		docs.QueryParameter[docs.Unstated]("page"),
		docs.PathParameter[string]("blog", docs.Format("uuid")),
		docs.HeaderParameter[string]("X-Tenant"),
		docs.CookieParameter[int]("size", docs.Enum(10, 20)),
		docs.BodyParameter[string]("meta.source"),
		docs.IgnoreParam("debug", docs.In(docs.Query)),
		docs.IgnoreResponse(500),
		docs.ExamplePayload(map[string]any{"title": "Hello"}, docs.MediaType("application/json")),
		docs.ExamplePayload(nil, docs.Name("far"), docs.ExternalValue("https://example.test/post.json")),
		docs.ExamplePayload("2", docs.Parameter("page")),
		docs.Security("oauth2", docs.Scopes("posts:read")),
		docs.OptionallyAuthenticated(),
		docs.Unauthenticated(),
		docs.Abilities("posts:read"),
		docs.WorkflowStep("publish", 1, docs.ID("list"), docs.Body(map[string]any{"draft": true}), docs.ContentType("application/json"), docs.Outputs(map[string]string{"id": "$response.body#/0/id"})),
	)
	docs.Renderer(Fail, docs.ErrorComponent("Problem"))
	docs.Type[Post](docs.SchemaName("BlogPost"), docs.SchemaID("post"), docs.Hidden("Notes"), docs.Mock(docs.Property("title"), docs.Faker("sentence"), docs.SeedGroup("post")))
	docs.Type[Money](docs.RuleSchema("string", docs.Pattern(`^\d+$`), docs.Min(1), docs.Max(9)))
	docs.Type[PostSent](docs.Webhook("post.sent", docs.Method("put"), docs.Payload[Post]()))
	docs.Type[TitleChange](
		docs.APIVersionChange("2026-09-01", "A post has a title."),
		docs.RenamedResponseField[Post]("name", "title"),
		docs.RenamedRequestField[Post]("name", "title"),
		docs.RenamedParameter(docs.Query, "order", "sort"),
		docs.MadeResponseFieldRequired[Post]("title"),
		docs.MadeResponseFieldOptional[Post]("notes"),
		docs.MadeRequestFieldOptional[Post]("notes"),
		docs.RemovedResponseField[Post]("slug", "string", docs.Required(true)),
		docs.AddedEnumValue[State]("sent"),
		docs.RemovedEnumValue[State]("queued", docs.Name("Queued")),
		docs.AddedOperation("GET /posts"),
		docs.AppliesTo("GET /posts/*"),
	)
}

// Every function there is, or the calls above would leave one out in silence.
func TestEveryFunctionIsWrittenOnce(t *testing.T) {
	written := map[string]bool{}
	ast.Inspect(parse(t, "docs_test.go"), func(node ast.Node) bool {
		if name, is := node.(*ast.SelectorExpr); is {
			written[name.Sel.Name] = true
		}
		return true
	})

	functions := 0
	for _, declaration := range parse(t, "attributes.go").Decls {
		if function, is := declaration.(*ast.FuncDecl); is && function.Recv == nil {
			functions++
			if !written[function.Name.Name] {
				t.Errorf("%s is written nowhere in this file", function.Name.Name)
			}
		}
	}
	if functions == 0 {
		t.Error("no function found")
	}
}

func parse(t *testing.T, name string) *ast.File {
	t.Helper()
	file, err := parser.ParseFile(token.NewFileSet(), name, nil, 0)
	if err != nil {
		t.Fatal(err)
	}
	return file
}

func TestTheCompilerRefusesAMistake(t *testing.T) {
	// The first is right, so what refuses the others is the mistake.
	for written, refusal := range map[string]string{
		`docs.Operation(Index, docs.Response[string](200, docs.Description("Yes.")))`: "",
		`docs.Operation(Index, docs.Sumary("List"))`:                                  "undefined: docs.Sumary",
		`docs.Operation(Indx, docs.Summary("List"))`:                                  "undefined: Indx",
		`docs.Operation(Index, docs.Response[Pst](200))`:                              "undefined: Pst",
		`docs.Operation(Index, docs.Response[string]("200"))`:                         "cannot use",
		`docs.Operation(Index, docs.Response[string](200, docs.Scopes("a")))`:         "missing method onResponse",
		`docs.Operation(Index, docs.SchemaID("a"))`:                                   "missing method onOperation",
		`docs.Operation(Index, docs.QueryParameter[string]("a", docs.Enum("a", 1)))`:  "mismatched types",
		`var _ = docs.Operation(Index)`:                                               "used as value",
	} {
		if said, err := run(t, "func Index() {}\n\nfunc _() {\n\t"+written+"\n}"); (err == nil) != (refusal == "") || !strings.Contains(said, refusal) {
			t.Errorf("%s\ngot %v: %s", written, err, said)
		}
	}
}

// A method value of a nil pointer panics where it is evaluated, as this one would be in an init function.
func TestNothingRuns(t *testing.T) {
	const posts = "type Posts struct{ name string }\n\nfunc (p Posts) Index() {}\n\nvar posts *Posts\n\n"
	if said, err := run(t, posts+"func _() { docs.Operation(posts.Index, docs.Summary(\"List\")) }"); err != nil {
		t.Errorf("got %v: %s", err, said)
	}
	if _, err := run(t, posts+"func init() { docs.Operation(posts.Index, docs.Summary(\"List\")) }"); err == nil {
		t.Error("the handler does not panic, so this shows nothing")
	}
}

// run builds and starts a program with the declarations in it.
func run(t *testing.T, declarations string) (string, error) {
	t.Helper()
	here, err := os.Getwd()
	if err != nil {
		t.Fatal(err)
	}
	folder := t.TempDir()
	for name, content := range map[string]string{
		"go.mod":  "module example.test/app\n\ngo 1.24\n\nrequire github.com/docuccino/docuccino/go/docs v0.0.0\n\nreplace github.com/docuccino/docuccino/go/docs => " + here + "\n",
		"main.go": "package main\n\nimport \"github.com/docuccino/docuccino/go/docs\"\n\n" + declarations + "\n\nfunc main() {}\n",
	} {
		if err := os.WriteFile(filepath.Join(folder, name), []byte(content), 0o644); err != nil {
			t.Fatal(err)
		}
	}
	command := exec.Command("go", "run", ".")
	command.Dir = folder
	said, err := command.CombinedOutput()
	return string(said), err
}
