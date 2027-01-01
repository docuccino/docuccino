//! What each JSON Schema keyword holds, and which members of a document hold data and not structure.

use crate::value::Value;

/// Where a keyword's subschemas sit in its value.
#[derive(Clone, Copy, Debug, PartialEq, Eq)]
pub enum Position {
    Schema,
    SchemaMap,
    SchemaList,
    /// Names, each with a list of names: `dependentRequired`.
    StringListMap,
}

pub fn position_of(keyword: &str) -> Option<Position> {
    Some(match keyword {
        "additionalItems"
        | "additionalProperties"
        | "contains"
        | "contentSchema"
        | "else"
        | "if"
        | "items"
        | "not"
        | "propertyNames"
        | "then"
        | "unevaluatedItems"
        | "unevaluatedProperties" => Position::Schema,
        "$defs" | "definitions" | "dependentSchemas" | "patternProperties" | "properties" => Position::SchemaMap,
        "allOf" | "anyOf" | "oneOf" | "prefixItems" => Position::SchemaList,
        "dependentRequired" => Position::StringListMap,
        _ => return None,
    })
}

/// The types a keyword says something about, or nothing where it speaks about all of them or none.
pub fn types_of(keyword: &str) -> Option<&'static [&'static str]> {
    Some(match keyword {
        "format" => &["string", "integer", "number"],
        "maxLength" | "minLength" | "pattern" | "contentEncoding" | "contentMediaType" | "contentSchema" => &["string"],
        "multipleOf" | "maximum" | "exclusiveMaximum" | "minimum" | "exclusiveMinimum" => &["integer", "number"],
        "maxItems" | "minItems" | "uniqueItems" | "maxContains" | "minContains" | "items" | "prefixItems" | "additionalItems"
        | "contains" | "unevaluatedItems" => &["array"],
        "maxProperties"
        | "minProperties"
        | "properties"
        | "required"
        | "additionalProperties"
        | "patternProperties"
        | "propertyNames"
        | "unevaluatedProperties"
        | "dependentRequired"
        | "dependentSchemas" => &["object"],
        _ => return None,
    })
}

/// Whether a keyword describes the schema and asserts nothing about a value.
pub fn is_annotation(keyword: &str) -> bool {
    matches!(
        keyword,
        "x-docuccino"
            | "$id"
            | "$anchor"
            | "$schema"
            | "$comment"
            | "$defs"
            | "definitions"
            | "title"
            | "description"
            | "default"
            | "externalDocs"
            | "example"
            | "examples"
            | "readOnly"
            | "writeOnly"
            | "deprecated"
    )
}

/// Whether a member's value is data of the application, published as written: an example, or an extension.
/// `names` is the map of names the member is in, if it is in one.
pub fn holds_data(key: &str, value: &Value, names: Option<&str>) -> bool {
    match names {
        Some(names) => key.starts_with("x-") && matches!(names, "paths" | "responses"),
        None => {
            matches!(key, "example" | "default" | "const" | "enum" | "value" | "dataValue")
                || key.starts_with("x-")
                || (key == "examples" && value.json_object().is_none())
        }
    }
}

/// The member's own name where its value is a map whose keys are names and not keywords.
pub fn name_map<'a>(key: &'a str, names: Option<&str>) -> Option<&'a str> {
    let holds_names = matches!(
        key,
        "additionalOperations"
            | "callbacks"
            | "content"
            | "encoding"
            | "examples"
            | "headers"
            | "links"
            | "mapping"
            | "mediaTypes"
            | "parameters"
            | "paths"
            | "pathItems"
            | "requestBodies"
            | "responses"
            | "schemas"
            | "scopes"
            | "securitySchemes"
            | "variables"
            | "webhooks"
    ) || matches!(position_of(key), Some(Position::SchemaMap | Position::StringListMap));

    (names.is_none() && holds_names).then_some(key)
}
