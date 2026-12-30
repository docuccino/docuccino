package docs_test

import (
	"encoding"
	"encoding/json"
	"errors"
	"reflect"
	"slices"
	"strconv"
	"strings"
	"testing"
	"time"
)

type UUID [16]byte

func (UUID) MarshalText() ([]byte, error) { return nil, nil }

// Level is a number that is sent as a word.
type Level int

func (*Level) MarshalText() ([]byte, error) { return nil, nil }

type Opaque string

func (Opaque) MarshalJSON() ([]byte, error) { return nil, nil }

// What each tag says, which is what a reader owes too: the grammar is in the package's comment.
func TestATagSaysOneThing(t *testing.T) {
	type State string
	for _, tag := range []struct {
		field any
		tag   reflect.StructTag
		want  map[string][]any
	}{
		{"", `docs:"hidden"`, map[string][]any{"hidden": nil}},
		{State(""), `json:"state" docs:"enum=draft|sent;example=draft"`, map[string][]any{"enum": {"draft", "sent"}, "example": {"draft"}}},
		{"", `docs:"description=one\\;two \\| a\\\\b = c "`, map[string][]any{"description": {`one;two | a\b = c `}}},
		{0, `docs:"enum=-1|20"`, map[string][]any{"enum": {int64(-1), int64(20)}}},
		{new(float64), `docs:"example=1.5"`, map[string][]any{"example": {1.5}}},
		{false, `docs:"example=true"`, map[string][]any{"example": {true}}},
		{[]string{}, `docs:"enum=a|b;example=a|b"`, map[string][]any{"enum": {"a", "b"}, "example": {"a", "b"}}},
		{"", `docs:"example="`, map[string][]any{"example": {""}}},
		{UUID{}, `docs:"example=0b9f-1c"`, map[string][]any{"example": {"0b9f-1c"}}},
		{[]*UUID{}, `docs:"enum=0b9f|1c2d"`, map[string][]any{"enum": {"0b9f", "1c2d"}}},
		{time.Time{}, `docs:"example=2026-09-01T10:00:00Z"`, map[string][]any{"example": {"2026-09-01T10:00:00Z"}}},
		{Level(0), `docs:"enum=low|high"`, map[string][]any{"enum": {"low", "high"}}},
		{[]byte{}, `docs:"example=aGk="`, map[string][]any{"example": {"aGk="}}},
		{[2]byte{}, `docs:"example=1|2"`, map[string][]any{"example": {uint64(1), uint64(2)}}},
		{struct{}{}, `docs:"mock=name"`, map[string][]any{"mock": {"name"}}},

		{"", `docs:"hiden"`, nil},
		{"", `docs:"hidden=yes"`, nil},
		{"", `docs:"enum"`, nil},
		{"", `docs:"example=a|b"`, nil},
		{"", `docs:"example=a;example=b"`, nil},
		{"", `docs:"hidden;"`, nil},
		{"", `docs:"description=a\\n"`, nil},
		{"", `docs:"description=a\\"`, nil},
		{0, `docs:"enum=1|two"`, nil},
		{false, `docs:"example=1"`, nil},
		{int8(0), `docs:"example=300"`, nil},
		{struct{}{}, `docs:"example=a"`, nil},
		{UUID{}, `docs:"example=a|b"`, nil},
		{Opaque(""), `docs:"example=a"`, nil},
	} {
		got, err := read(tag.tag.Get("docs"), reflect.TypeOf(tag.field))
		if (err != nil) != (tag.want == nil) || (err == nil && !reflect.DeepEqual(got, tag.want)) {
			t.Errorf("%s on %T: got %v, %v", tag.tag, tag.field, got, err)
		}
	}
}

func read(tag string, field reflect.Type) (map[string][]any, error) {
	said := map[string][]any{}
	for _, attribute := range split(tag, ';') {
		name, rest, hasValue := strings.Cut(attribute, "=")
		if _, twice := said[name]; twice || !slices.Contains([]string{"hidden", "enum", "example", "description", "mock"}, name) || hasValue == (name == "hidden") {
			return nil, errors.New(name)
		}
		said[name] = nil
		if !hasValue {
			continue
		}

		of := reflect.TypeFor[string]()
		isList := false
		if name == "enum" || name == "example" {
			for of = field; !isText(of) && (of.Kind() == reflect.Pointer || of.Kind() == reflect.Slice || of.Kind() == reflect.Array); of = of.Elem() {
				isList = isList || of.Kind() != reflect.Pointer
			}
		}
		values := split(rest, '|')
		if len(values) > 1 && name != "enum" && !isList {
			return nil, errors.New(name)
		}
		for _, written := range values {
			value, err := typed(written, of)
			if err != nil {
				return nil, err
			}
			said[name] = append(said[name], value)
		}
	}
	return said, nil
}

// split cuts at each separator with no \ before it.
func split(text string, at byte) []string {
	parts, start := []string{}, 0
	for i := 0; i < len(text); i++ {
		if text[i] == '\\' {
			i++
		} else if text[i] == at {
			parts, start = append(parts, text[start:i]), i+1
		}
	}
	return append(parts, text[start:])
}

// isText says whether a type is sent as one text, whatever it is made of.
func isText(of reflect.Type) bool {
	return has[encoding.TextMarshaler](of) || of.Kind() == reflect.Slice && of.Elem().Kind() == reflect.Uint8
}

func has[Method any](of reflect.Type) bool {
	return of.Kind() != reflect.Pointer && reflect.PointerTo(of).Implements(reflect.TypeFor[Method]())
}

func typed(written string, of reflect.Type) (any, error) {
	var text strings.Builder
	for i := 0; i < len(written); i++ {
		if written[i] == '\\' {
			if i++; i == len(written) || !strings.ContainsRune(`;|\`, rune(written[i])) {
				return nil, errors.New(written)
			}
		}
		text.WriteByte(written[i])
	}
	switch {
	case isText(of):
		return text.String(), nil
	case has[json.Marshaler](of):
	case of.Kind() == reflect.String:
		return text.String(), nil
	case of.Kind() == reflect.Bool:
		if text.String() != "true" && text.String() != "false" {
			return nil, errors.New(written)
		}
		return text.String() == "true", nil
	case of.Kind() >= reflect.Int && of.Kind() <= reflect.Int64:
		return strconv.ParseInt(text.String(), 0, of.Bits())
	case of.Kind() >= reflect.Uint && of.Kind() <= reflect.Uint64:
		return strconv.ParseUint(text.String(), 0, of.Bits())
	case of.Kind() == reflect.Float32 || of.Kind() == reflect.Float64:
		return strconv.ParseFloat(text.String(), of.Bits())
	}
	return nil, errors.New("no value of " + of.String())
}
