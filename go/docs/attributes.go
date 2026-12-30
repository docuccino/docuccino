// Code generated from attributes/catalogue.yaml by `composer sync-attributes`. DO NOT EDIT.

package docs

// Response: Declare or refine a response for a status.
//
//   - status: The HTTP status
//   - the type argument: The type of the body
//
// Repeat it to document several statuses.
//
// `ErrorComponent` on the error itself names it wherever it is sent; an `ErrorComponent` here names it at one
// status of one operation, and nothing below 400. `SchemaName` on a type names its schema; a `SchemaName` here
// names that of the body, for a union or a body the application wraps, where there is no type to write it on.
//
// On a webhook only `status`, the type argument, `Description` and `MediaType` are read; the others are ignored without a
// report.
//
// Use in: Operation, Type.
func Response[Type any](status int, options ...ResponseOption) responseAttribute {
	return responseAttribute{}
}

type responseAttribute struct{}

func (responseAttribute) onOperation() {}

func (responseAttribute) onType() {}

// ResponseOption is what Response takes after its arguments.
type ResponseOption interface{ onResponse() }

// ResponseHeader: Document a response header on a status.
//
//   - name: The header's name
//   - the type argument: The type of its value
//
// `name` and `Status` say which header this is. The other options say what it looks like, and one that is not
// written leaves what is already known of the header as it is.
//
// Use in: Operation.
func ResponseHeader[Type any](name string, options ...ResponseHeaderOption) responseHeaderAttribute {
	return responseHeaderAttribute{}
}

type responseHeaderAttribute struct{}

func (responseHeaderAttribute) onOperation() {}

// ResponseHeaderOption is what ResponseHeader takes after its arguments.
type ResponseHeaderOption interface{ onResponseHeader() }

// ResponseLink: Link a response to the operation a client can call next.
//
//   - operation: The operation it leads to: an operation id, or `GET /api/things/{thing}`
//
// Links the code proves, such as an id in a response that another route looks its record up by, need no
// declaration. This is for the rest: a body no model shapes, a value a route takes under a name of its own.
//
// A target, status, parameter or response member the document does not have is reported and not linked.
//
// Use in: Operation.
func ResponseLink(operation string, options ...ResponseLinkOption) responseLinkAttribute {
	return responseLinkAttribute{}
}

type responseLinkAttribute struct{}

func (responseLinkAttribute) onOperation() {}

// ResponseLinkOption is what ResponseLink takes after its arguments.
type ResponseLinkOption interface{ onResponseLink() }

// QueryParameter: Add or patch a query parameter.
//
//   - name: The parameter's name, as the request spells it; required on an operation
//   - the type argument: The type of its value
//
// Use in: Operation.
func QueryParameter[Type any](name string, options ...QueryParameterOption) queryParameterAttribute {
	return queryParameterAttribute{}
}

type queryParameterAttribute struct{}

func (queryParameterAttribute) onOperation() {}

// QueryParameterOption is what QueryParameter takes after its arguments.
type QueryParameterOption interface{ onQueryParameter() }

// PathParameter: Refine a path parameter (type, format, example).
//
//   - name: The parameter's name in the path
//   - the type argument: The type of its value
//
// A path parameter is always required, and one the path does not have is reported and not published.
//
// Use in: Operation.
func PathParameter[Type any](name string, options ...PathParameterOption) pathParameterAttribute {
	return pathParameterAttribute{}
}

type pathParameterAttribute struct{}

func (pathParameterAttribute) onOperation() {}

// PathParameterOption is what PathParameter takes after its arguments.
type PathParameterOption interface{ onPathParameter() }

// HeaderParameter: Add or patch a request header parameter.
//
//   - name: The header's name
//   - the type argument: The type of its value
//
// Use in: Operation.
func HeaderParameter[Type any](name string, options ...HeaderParameterOption) headerParameterAttribute {
	return headerParameterAttribute{}
}

type headerParameterAttribute struct{}

func (headerParameterAttribute) onOperation() {}

// HeaderParameterOption is what HeaderParameter takes after its arguments.
type HeaderParameterOption interface{ onHeaderParameter() }

// CookieParameter: Add or patch a cookie parameter.
//
//   - name: The cookie's name
//   - the type argument: The type of its value
//
// Use in: Operation.
func CookieParameter[Type any](name string, options ...CookieParameterOption) cookieParameterAttribute {
	return cookieParameterAttribute{}
}

type cookieParameterAttribute struct{}

func (cookieParameterAttribute) onOperation() {}

// CookieParameterOption is what CookieParameter takes after its arguments.
type CookieParameterOption interface{ onCookieParameter() }

// BodyParameter: Add or patch one property of the request body.
//
//   - name: The property's name; `meta.source` and `lines.*.quantity` reach inside
//   - the type argument: The type of its value
//
// On an operation it patches that operation's body. On a request type it patches the type, for every
// operation that takes it.
//
// Use in: Operation, Type.
func BodyParameter[Type any](name string, options ...BodyParameterOption) bodyParameterAttribute {
	return bodyParameterAttribute{}
}

type bodyParameterAttribute struct{}

func (bodyParameterAttribute) onOperation() {}

func (bodyParameterAttribute) onType() {}

// BodyParameterOption is what BodyParameter takes after its arguments.
type BodyParameterOption interface{ onBodyParameter() }

// RuleSchema: Document what a custom validation rule accepts.
//
//   - kind: A JSON Schema type name, or a type rule's name such as `email`
//
// Written once, on the rule itself: every field validated by it picks this up. Without options it says that
// the rule has nothing a schema can state.
//
// Use in: Type.
func RuleSchema(kind string, options ...RuleSchemaOption) ruleSchemaAttribute {
	return ruleSchemaAttribute{}
}

type ruleSchemaAttribute struct{}

func (ruleSchemaAttribute) onType() {}

// RuleSchemaOption is what RuleSchema takes after its arguments.
type RuleSchemaOption interface{ onRuleSchema() }

// Hidden: Remove properties from a type's schema.
//
//   - properties: The fields to remove; only on a type
//
// On a field it removes that field. On a type it removes the fields it names.
//
// Use in: Type.
func Hidden(properties ...string) hiddenAttribute {
	return hiddenAttribute{}
}

type hiddenAttribute struct{}

func (hiddenAttribute) onType() {}

// ExcludeFromDocs: Drop an operation from the docs.
//
// Use in: Operation, Type.
func ExcludeFromDocs() excludeFromDocsAttribute {
	return excludeFromDocsAttribute{}
}

type excludeFromDocsAttribute struct{}

func (excludeFromDocsAttribute) onOperation() {}

func (excludeFromDocsAttribute) onType() {}

// Internal: Flag an operation `x-internal: true`.
//
// The operation stays in the document.
//
// Use in: Operation, Type.
func Internal() internalAttribute {
	return internalAttribute{}
}

type internalAttribute struct{}

func (internalAttribute) onOperation() {}

func (internalAttribute) onType() {}

// InDocs: Restrict a route to named output documents.
//
//   - documents: The keys of the documents it belongs to
//
// Use in: Operation, Type.
func InDocs(documents ...string) inDocsAttribute {
	return inDocsAttribute{}
}

type inDocsAttribute struct{}

func (inDocsAttribute) onOperation() {}

func (inDocsAttribute) onType() {}

// IgnoreParam: Drop an inferred parameter by name.
//
//   - name: The parameter's name, as the request spells it
//
// Use in: Operation.
func IgnoreParam(name string, options ...IgnoreParamOption) ignoreParamAttribute {
	return ignoreParamAttribute{}
}

type ignoreParamAttribute struct{}

func (ignoreParamAttribute) onOperation() {}

// IgnoreParamOption is what IgnoreParam takes after its arguments.
type IgnoreParamOption interface{ onIgnoreParam() }

// IgnoreResponse: Drop an inferred response by status.
//
//   - status: The HTTP status
//
// Use in: Operation.
func IgnoreResponse(status int) ignoreResponseAttribute {
	return ignoreResponseAttribute{}
}

type ignoreResponseAttribute struct{}

func (ignoreResponseAttribute) onOperation() {}

// Summary: Set the one-line `summary` an API consumer reads.
//
//   - text: The summary
//
// The comment above the code is then free to talk to whoever maintains it.
//
// As an option:
//
//   - ExamplePayload: One line about a named example
//
// Use in: Operation, ExamplePayload.
func Summary(text string) summaryAttribute {
	return summaryAttribute{}
}

type summaryAttribute struct{}

func (summaryAttribute) onOperation() {}

func (summaryAttribute) onExamplePayload() {}

// Describe: Set the `description`, inline or from a Markdown file.
//
//   - text: The description itself
//
// It takes exactly one of `text` and `File`; both, or neither, is reported and says nothing. An operation may
// have one that describes it and one with `Request`, which describes how to fill in its body.
//
// Use in: Operation, Type.
func Describe(text string, options ...DescribeOption) describeAttribute {
	return describeAttribute{}
}

type describeAttribute struct{}

func (describeAttribute) onOperation() {}

func (describeAttribute) onType() {}

// DescribeOption is what Describe takes after its arguments.
type DescribeOption interface{ onDescribe() }

// Group: Assign an operation to an OAS tag.
//
//   - name: The tag's name
//
// Repeat it to place an operation under several tags.
//
// Use in: Operation, Type.
func Group(name string) groupAttribute {
	return groupAttribute{}
}

type groupAttribute struct{}

func (groupAttribute) onOperation() {}

func (groupAttribute) onType() {}

// OperationID: Override the `operationId`.
//
//   - id: The operation id
//
// Use in: Operation.
func OperationID(id string) operationIDAttribute {
	return operationIDAttribute{}
}

type operationIDAttribute struct{}

func (operationIDAttribute) onOperation() {}

// DeprecatedOperation: Mark an operation deprecated.
//
// Use in: Operation, Type.
func DeprecatedOperation(options ...DeprecatedOperationOption) deprecatedOperationAttribute {
	return deprecatedOperationAttribute{}
}

type deprecatedOperationAttribute struct{}

func (deprecatedOperationAttribute) onOperation() {}

func (deprecatedOperationAttribute) onType() {}

// DeprecatedOperationOption is what DeprecatedOperation takes after its arguments.
type DeprecatedOperationOption interface{ onDeprecatedOperation() }

// Unauthenticated: Clear the inferred security requirement.
//
// Use in: Operation.
func Unauthenticated() unauthenticatedAttribute {
	return unauthenticatedAttribute{}
}

type unauthenticatedAttribute struct{}

func (unauthenticatedAttribute) onOperation() {}

// Security: Declare a security requirement (repeatable OR-list).
//
//   - scheme: The security scheme's name, from `security.schemes` in `docuccino.yaml` or an integration
//
// For a requirement the middleware does not show, such as a check in the operation's own code. Each one is an
// alternative, and any of them is enough. All the scopes of one are needed.
//
// Use in: Operation.
func Security(scheme string, options ...SecurityOption) securityAttribute {
	return securityAttribute{}
}

type securityAttribute struct{}

func (securityAttribute) onOperation() {}

// SecurityOption is what Security takes after its arguments.
type SecurityOption interface{ onSecurity() }

// OptionallyAuthenticated: Allow anonymous **or** authenticated access.
//
// For an operation that works without credentials and recognises them when they are sent. What is inferred, or
// declared with `Security`, stays as the alternative.
//
// Use in: Operation.
func OptionallyAuthenticated() optionallyAuthenticatedAttribute {
	return optionallyAuthenticatedAttribute{}
}

type optionallyAuthenticatedAttribute struct{}

func (optionallyAuthenticatedAttribute) onOperation() {}

// Abilities: Declare required token abilities.
//
//   - abilities: The abilities the token must have
//
// All of them are needed. For a check in the operation's own code and not in middleware. A bearer token has no
// scopes in OpenAPI, so they are published as `x-abilities` and a line of the description.
//
// Use in: Operation.
func Abilities(abilities ...string) abilitiesAttribute {
	return abilitiesAttribute{}
}

type abilitiesAttribute struct{}

func (abilitiesAttribute) onOperation() {}

// SchemaID: Pin a type's stable diff identity.
//
//   - id: The identity
//
// Renaming the type then does not read as a new schema.
//
// Use in: Type.
func SchemaID(id string) schemaIDAttribute {
	return schemaIDAttribute{}
}

type schemaIDAttribute struct{}

func (schemaIDAttribute) onType() {}

// SchemaName: Set a type's component display name.
//
//   - name: The component's name
//
// Its identity, which `SchemaID` pins, is another matter.
//
// As an option:
//
//   - Response: The name of the body's schema
//
// Use in: Type, Response.
func SchemaName(name string) schemaNameAttribute {
	return schemaNameAttribute{}
}

type schemaNameAttribute struct{}

func (schemaNameAttribute) onType() {}

func (schemaNameAttribute) onResponse() {}

// ErrorComponent: Name the shared component an error publishes under, on the error itself or on the function that renders it.
//
//   - name: The component's name
//
// A client then catches a `ResourceMissing` and not an `Error404`. On the error it names what that error stands
// for. On a function that renders errors it names the body that function answers with, which is the only way to
// tell apart several bodies rendered from one error.
//
// As an option:
//
//   - Response: The shared component an error at this status is published under
//
// Use in: Renderer, Type, Response.
func ErrorComponent(name string) errorComponentAttribute {
	return errorComponentAttribute{}
}

type errorComponentAttribute struct{}

func (errorComponentAttribute) onRenderer() {}

func (errorComponentAttribute) onType() {}

func (errorComponentAttribute) onResponse() {}

// ExamplePayload: Pin example payloads — one, or several named ones — on a response, the request body or a parameter.
//
//   - value: The example itself
//
// The value comes from exactly one of `value`, `File` and `ExternalValue`. At most one of `Status`, `Request`
// and `Parameter` says what it illustrates; without one it is the success response. A field takes only `value`.
//
// Use in: Operation.
func ExamplePayload(value any, options ...ExamplePayloadOption) examplePayloadAttribute {
	return examplePayloadAttribute{}
}

type examplePayloadAttribute struct{}

func (examplePayloadAttribute) onOperation() {}

// ExamplePayloadOption is what ExamplePayload takes after its arguments.
type ExamplePayloadOption interface{ onExamplePayload() }

// Mock: Hint how a mock server should fake a property.
//
// The hint is published as `x-docuccino.mock` and evaluated by nobody here. On a field it applies to that field.
// On a type it needs `Property`, for a member with no field of its own to write it on.
//
// Use in: Type.
func Mock(options ...MockOption) mockAttribute {
	return mockAttribute{}
}

type mockAttribute struct{}

func (mockAttribute) onType() {}

// MockOption is what Mock takes after its arguments.
type MockOption interface{ onMock() }

// Webhook: Publish a type as a webhook your API delivers.
//
//   - name: The key it is published under
//
// The type it is on is the payload, unless `Payload` names another. `Group`, `Response`, `DeprecatedOperation`,
// `Internal`, `InDocs` and `ExcludeFromDocs` can stand beside it.
//
// Use in: Type.
func Webhook(name string, options ...WebhookOption) webhookAttribute {
	return webhookAttribute{}
}

type webhookAttribute struct{}

func (webhookAttribute) onType() {}

// WebhookOption is what Webhook takes after its arguments.
type WebhookOption interface{ onWebhook() }

// WorkflowStep: Make this operation a step of a named workflow, published as Arazzo.
//
//   - workflow: The workflow it is a step of
//   - order: Where the step runs, low to high
//
// The workflow needs declaring nowhere else: it is put together from the steps, and `workflows` in
// `docuccino.yaml` only adds to one.
//
// `Parameters`, `Body` and `Outputs` take Arazzo's runtime expressions, such as `$inputs.x`,
// `$steps.<id>.outputs.<name>` and `$response.body#/pointer`, so a step can use what an earlier one returned.
//
// Use in: Operation.
func WorkflowStep(workflow string, order int, options ...WorkflowStepOption) workflowStepAttribute {
	return workflowStepAttribute{}
}

type workflowStepAttribute struct{}

func (workflowStepAttribute) onOperation() {}

// WorkflowStepOption is what WorkflowStep takes after its arguments.
type WorkflowStepOption interface{ onWorkflowStep() }

// APIVersionChange: Register one API version change, and the sentence consumers read about it.
//
//   - since: The API version the change shipped in, such as `2026-09-01`
//   - description: One sentence, for the consumer who has to migrate
//
// It stands with the attributes that say what changed. They describe what the API did before `since`, never
// anything the code still does.
//
// Use in: Type.
func APIVersionChange(since string, description string) apiVersionChangeAttribute {
	return apiVersionChangeAttribute{}
}

type apiVersionChangeAttribute struct{}

func (apiVersionChangeAttribute) onType() {}

// RenamedResponseField: Declare a response field that older versions publish under another name.
//
//   - the type argument: The type that makes the response
//   - from: The field's name before the change
//   - to: The field's name in the code today
//
// Use in: Type.
func RenamedResponseField[Schema any](from string, to string) renamedResponseFieldAttribute {
	return renamedResponseFieldAttribute{}
}

type renamedResponseFieldAttribute struct{}

func (renamedResponseFieldAttribute) onType() {}

// RenamedRequestField: Declare a request field that older versions accept under another name.
//
//   - the type argument: The type the request body is read from
//   - from: The field's name before the change
//   - to: The field's name in the code today
//
// Use in: Type.
func RenamedRequestField[Schema any](from string, to string) renamedRequestFieldAttribute {
	return renamedRequestFieldAttribute{}
}

type renamedRequestFieldAttribute struct{}

func (renamedRequestFieldAttribute) onType() {}

// RenamedParameter: Declare a query, header or cookie parameter that older versions call something else.
//
//   - in: Where it travels: `query`, `header` or `cookie`
//   - from: The parameter's name before the change
//   - to: The parameter's name in the code today
//
// A path parameter is refused: a client sends the path and never the parameter's name.
//
// Use in: Type.
func RenamedParameter(in string, from string, to string) renamedParameterAttribute {
	return renamedParameterAttribute{}
}

type renamedParameterAttribute struct{}

func (renamedParameterAttribute) onType() {}

// MadeResponseFieldRequired: Declare a response field that older versions did not promise to send.
//
//   - the type argument: The type that makes the response
//   - field: The field's name in the code today
//
// Use in: Type.
func MadeResponseFieldRequired[Schema any](field string) madeResponseFieldRequiredAttribute {
	return madeResponseFieldRequiredAttribute{}
}

type madeResponseFieldRequiredAttribute struct{}

func (madeResponseFieldRequiredAttribute) onType() {}

// MadeResponseFieldOptional: Declare a response field that older versions always sent.
//
//   - the type argument: The type that makes the response
//   - field: The field's name in the code today
//
// The older document is only true if the application still puts the field back for a caller of that version,
// which a contract test with the version pinned can show.
//
// Use in: Type.
func MadeResponseFieldOptional[Schema any](field string) madeResponseFieldOptionalAttribute {
	return madeResponseFieldOptionalAttribute{}
}

type madeResponseFieldOptionalAttribute struct{}

func (madeResponseFieldOptionalAttribute) onType() {}

// MadeRequestFieldOptional: Declare a request field that older versions demanded.
//
//   - the type argument: The type the request body is read from
//   - field: The field's name in the code today
//
// Use in: Type.
func MadeRequestFieldOptional[Schema any](field string) madeRequestFieldOptionalAttribute {
	return madeRequestFieldOptionalAttribute{}
}

type madeRequestFieldOptionalAttribute struct{}

func (madeRequestFieldOptionalAttribute) onType() {}

// RemovedResponseField: Declare a response field older versions published that your code no longer has.
//
//   - the type argument: The type that makes the response
//   - field: The field's name before the change
//   - kind: The type of its value, or empty where nobody knows
//
// `kind` is a type this document publishes for a response, or one of OpenAPI's type names, with `[]` for a list
// of them and `?` for one that may be null. Anything else is reported, and the field is published without a type.
//
// Use in: Type.
func RemovedResponseField[Schema any](field string, kind string, options ...RemovedResponseFieldOption) removedResponseFieldAttribute {
	return removedResponseFieldAttribute{}
}

type removedResponseFieldAttribute struct{}

func (removedResponseFieldAttribute) onType() {}

// RemovedResponseFieldOption is what RemovedResponseField takes after its arguments.
type RemovedResponseFieldOption interface{ onRemovedResponseField() }

// AddedEnumValue: Declare a value this version added to a published enum, which older versions never sent or accepted.
//
//   - the type argument: The enum
//   - value: The value, exactly as it is sent
//
// Use in: Type.
func AddedEnumValue[Enum any, V Value](value V) addedEnumValueAttribute {
	return addedEnumValueAttribute{}
}

type addedEnumValueAttribute struct{}

func (addedEnumValueAttribute) onType() {}

// RemovedEnumValue: Declare a value older versions published that your enum no longer has.
//
//   - the type argument: The enum
//   - value: The value, exactly as it was sent
//
// Use in: Type.
func RemovedEnumValue[Enum any, V Value](value V, options ...RemovedEnumValueOption) removedEnumValueAttribute {
	return removedEnumValueAttribute{}
}

type removedEnumValueAttribute struct{}

func (removedEnumValueAttribute) onType() {}

// RemovedEnumValueOption is what RemovedEnumValue takes after its arguments.
type RemovedEnumValueOption interface{ onRemovedEnumValue() }

// AddedOperation: Declare an operation this version added, which older versions did not serve.
//
//   - operation: `POST /api/invoices`, an operation id, or either with `*` for any characters
//
// Use in: Type.
func AddedOperation(operation string) addedOperationAttribute {
	return addedOperationAttribute{}
}

type addedOperationAttribute struct{}

func (addedOperationAttribute) onType() {}

// AppliesTo: Narrow a version change to the operations it names.
//
//   - operation: `GET /api/users/*`, an operation id, or either with `*` for any characters
//
// Without it a change applies wherever the schema it names is published.
//
// Use in: Type.
func AppliesTo(operation string) appliesToAttribute {
	return appliesToAttribute{}
}

type appliesToAttribute struct{}

func (appliesToAttribute) onType() {}

// Description is an option of several attributes:
//
//   - Response: What the response means, for the consumer
//   - ResponseHeader: What it holds, for the consumer
//   - ResponseLink: What following the link does, for the consumer
//   - QueryParameter: What it does, for the consumer
//   - PathParameter: What it identifies, for the consumer
//   - HeaderParameter: What it does, for the consumer
//   - CookieParameter: What it does, for the consumer
//   - BodyParameter: What it holds, for the consumer
//   - RuleSchema: What the rule asks for, for the consumer
//   - ExamplePayload: More about a named example
//   - WorkflowStep: What the step does, for the consumer
//   - RemovedResponseField: What the field held, for the consumer
//   - RemovedEnumValue: What the value meant, for the consumer
func Description(value string) descriptionOption {
	return descriptionOption{}
}

type descriptionOption struct{}

func (descriptionOption) onResponse() {}

func (descriptionOption) onResponseHeader() {}

func (descriptionOption) onResponseLink() {}

func (descriptionOption) onQueryParameter() {}

func (descriptionOption) onPathParameter() {}

func (descriptionOption) onHeaderParameter() {}

func (descriptionOption) onCookieParameter() {}

func (descriptionOption) onBodyParameter() {}

func (descriptionOption) onRuleSchema() {}

func (descriptionOption) onExamplePayload() {}

func (descriptionOption) onWorkflowStep() {}

func (descriptionOption) onRemovedResponseField() {}

func (descriptionOption) onRemovedEnumValue() {}

// MediaType is an option of several attributes:
//
//   - Response: The media type of the body
//   - ExamplePayload: The media type it illustrates; not stated, the first
//   - Webhook: The media type the body is delivered as
func MediaType(value string) mediaTypeOption {
	return mediaTypeOption{}
}

type mediaTypeOption struct{}

func (mediaTypeOption) onResponse() {}

func (mediaTypeOption) onExamplePayload() {}

func (mediaTypeOption) onWebhook() {}

// SchemaDescription: What the schema `SchemaName` names is; every declaration naming one schema must agree.
//
// Use in: Response.
func SchemaDescription(value string) schemaDescriptionOption {
	return schemaDescriptionOption{}
}

type schemaDescriptionOption struct{}

func (schemaDescriptionOption) onResponse() {}

// Status is an option of several attributes:
//
//   - ResponseHeader: The status it is sent with
//   - ResponseLink: The response it sits on; not stated, the first success response
//   - ExamplePayload: The response it illustrates
func Status[V Value](value V) statusOption {
	return statusOption{}
}

type statusOption struct{}

func (statusOption) onResponseHeader() {}

func (statusOption) onResponseLink() {}

func (statusOption) onExamplePayload() {}

// Required is an option of several attributes:
//
//   - ResponseHeader: Whether every response at that status has it; not stated, what is known stays
//   - QueryParameter: Whether the server insists on it; not stated, what is known stays
//   - HeaderParameter: Whether the server insists on it; not stated, what is known stays
//   - CookieParameter: Whether the server insists on it; not stated, what is known stays
//   - BodyParameter: Whether the server insists on it; not stated, what is known stays
//   - RemovedResponseField: Whether older versions always sent it
func Required(value bool) requiredOption {
	return requiredOption{}
}

type requiredOption struct{}

func (requiredOption) onResponseHeader() {}

func (requiredOption) onQueryParameter() {}

func (requiredOption) onHeaderParameter() {}

func (requiredOption) onCookieParameter() {}

func (requiredOption) onBodyParameter() {}

func (requiredOption) onRemovedResponseField() {}

// Parameters is an option of several attributes:
//
//   - ResponseLink: For each parameter of the target, as `id` or `path.id`, a runtime expression such as `$response.body#/data/id`, or a literal
//   - WorkflowStep: For each parameter, as the operation names it, a literal or a runtime expression
func Parameters(value map[string]any) parametersOption {
	return parametersOption{}
}

type parametersOption struct{}

func (parametersOption) onResponseLink() {}

func (parametersOption) onWorkflowStep() {}

// Name is an option of several attributes:
//
//   - ResponseLink: The link's name, or empty for the target's operation id
//   - ExamplePayload: Its name, where there are several
//   - RemovedEnumValue: The name older clients know it by, or empty to make one from the value
func Name(value string) nameOption {
	return nameOption{}
}

type nameOption struct{}

func (nameOption) onResponseLink() {}

func (nameOption) onExamplePayload() {}

func (nameOption) onRemovedEnumValue() {}

// Format is an option of several attributes:
//
//   - QueryParameter: The JSON Schema format, such as `date-time`
//   - PathParameter: The JSON Schema format, such as `uuid`
//   - HeaderParameter: The JSON Schema format, such as `uuid`
//   - CookieParameter: The JSON Schema format, such as `uuid`
//   - BodyParameter: The JSON Schema format, such as `date`
//   - RuleSchema: The JSON Schema format
func Format(value string) formatOption {
	return formatOption{}
}

type formatOption struct{}

func (formatOption) onQueryParameter() {}

func (formatOption) onPathParameter() {}

func (formatOption) onHeaderParameter() {}

func (formatOption) onCookieParameter() {}

func (formatOption) onBodyParameter() {}

func (formatOption) onRuleSchema() {}

// Default: What the server uses where it is not sent.
//
// Use in: QueryParameter.
func Default(value any) defaultOption {
	return defaultOption{}
}

type defaultOption struct{}

func (defaultOption) onQueryParameter() {}

// Example is an option of several attributes:
//
//   - QueryParameter: An example value
//   - PathParameter: An example value
//   - HeaderParameter: An example value
//   - CookieParameter: An example value
//   - BodyParameter: An example value
//   - RuleSchema: A value the rule accepts
func Example(value any) exampleOption {
	return exampleOption{}
}

type exampleOption struct{}

func (exampleOption) onQueryParameter() {}

func (exampleOption) onPathParameter() {}

func (exampleOption) onHeaderParameter() {}

func (exampleOption) onCookieParameter() {}

func (exampleOption) onBodyParameter() {}

func (exampleOption) onRuleSchema() {}

// Enum is an option of several attributes:
//
//   - QueryParameter: Every value the server takes; where no type is stated, it is that of the values
//   - PathParameter: Every value the server takes; where no type is stated, it is that of the values
//   - HeaderParameter: Every value the server takes; where no type is stated, it is that of the values
//   - CookieParameter: Every value the server takes; where no type is stated, it is that of the values
//   - BodyParameter: Every value the server takes; in a list, every value of an item
//   - RuleSchema: The allowed values
func Enum[V Value](value ...V) enumOption {
	return enumOption{}
}

type enumOption struct{}

func (enumOption) onQueryParameter() {}

func (enumOption) onPathParameter() {}

func (enumOption) onHeaderParameter() {}

func (enumOption) onCookieParameter() {}

func (enumOption) onBodyParameter() {}

func (enumOption) onRuleSchema() {}

// Pattern: A regular expression the value matches.
//
// Use in: RuleSchema.
func Pattern(value string) patternOption {
	return patternOption{}
}

type patternOption struct{}

func (patternOption) onRuleSchema() {}

// Min: The least value, length or number of items.
//
// Use in: RuleSchema.
func Min(value float64) minOption {
	return minOption{}
}

type minOption struct{}

func (minOption) onRuleSchema() {}

// Max: The greatest value, length or number of items.
//
// Use in: RuleSchema.
func Max(value float64) maxOption {
	return maxOption{}
}

type maxOption struct{}

func (maxOption) onRuleSchema() {}

// In: `query`, `path`, `header` or `cookie`; not stated, wherever it appears.
//
// Use in: IgnoreParam.
func In(value string) inOption {
	return inOption{}
}

type inOption struct{}

func (inOption) onIgnoreParam() {}

// File is an option of several attributes:
//
//   - Describe: A Markdown file under the application root; only on an operation
//   - ExamplePayload: A JSON or YAML file under the application root
func File(value string) fileOption {
	return fileOption{}
}

type fileOption struct{}

func (fileOption) onDescribe() {}

func (fileOption) onExamplePayload() {}

// Request is an option of several attributes:
//
//   - Describe: Describe the request body and not the operation; only on an operation
//   - ExamplePayload: Whether it illustrates the request body
func Request(value bool) requestOption {
	return requestOption{}
}

type requestOption struct{}

func (requestOption) onDescribe() {}

func (requestOption) onExamplePayload() {}

// Reason: Why, and what to use instead; added to the description.
//
// Use in: DeprecatedOperation.
func Reason(value string) reasonOption {
	return reasonOption{}
}

type reasonOption struct{}

func (reasonOption) onDeprecatedOperation() {}

// Scopes: The scopes needed, all of them.
//
// Use in: Security.
func Scopes(value ...string) scopesOption {
	return scopesOption{}
}

type scopesOption struct{}

func (scopesOption) onSecurity() {}

// ExternalValue: A URL the example is served from.
//
// Use in: ExamplePayload.
func ExternalValue(value string) externalValueOption {
	return externalValueOption{}
}

type externalValueOption struct{}

func (externalValueOption) onExamplePayload() {}

// Parameter: The parameter it illustrates.
//
// Use in: ExamplePayload.
func Parameter(value string) parameterOption {
	return parameterOption{}
}

type parameterOption struct{}

func (parameterOption) onExamplePayload() {}

// Faker: The expression a mock server evaluates.
//
// Use in: Mock.
func Faker(value string) fakerOption {
	return fakerOption{}
}

type fakerOption struct{}

func (fakerOption) onMock() {}

// SeedGroup: A name shared by properties whose mock values should correlate.
//
// Use in: Mock.
func SeedGroup(value string) seedGroupOption {
	return seedGroupOption{}
}

type seedGroupOption struct{}

func (seedGroupOption) onMock() {}

// Property: The published property it applies to; required on a type.
//
// Use in: Mock.
func Property(value string) propertyOption {
	return propertyOption{}
}

type propertyOption struct{}

func (propertyOption) onMock() {}

// Method: The HTTP method the receiving endpoint implements.
//
// Use in: Webhook.
func Method(value string) methodOption {
	return methodOption{}
}

type methodOption struct{}

func (methodOption) onWebhook() {}

// Payload: The type of the body; not stated, the type it is on.
//
// Use in: Webhook.
func Payload[Value any]() payloadOption {
	return payloadOption{}
}

type payloadOption struct{}

func (payloadOption) onWebhook() {}

// ID: What later steps call this one, or empty to make one from the operation id.
//
// Use in: WorkflowStep.
func ID(value string) idOption {
	return idOption{}
}

type idOption struct{}

func (idOption) onWorkflowStep() {}

// Body: The request payload, its members literals or runtime expressions.
//
// Use in: WorkflowStep.
func Body(value map[string]any) bodyOption {
	return bodyOption{}
}

type bodyOption struct{}

func (bodyOption) onWorkflowStep() {}

// ContentType: The media type the body is sent as.
//
// Use in: WorkflowStep.
func ContentType(value string) contentTypeOption {
	return contentTypeOption{}
}

type contentTypeOption struct{}

func (contentTypeOption) onWorkflowStep() {}

// Outputs: For each name, the runtime expression that reads it.
//
// Use in: WorkflowStep.
func Outputs(value map[string]string) outputsOption {
	return outputsOption{}
}

type outputsOption struct{}

func (outputsOption) onWorkflowStep() {}
