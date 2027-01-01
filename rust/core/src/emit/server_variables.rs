//! Every OpenAPI version requires a server variable to have a default, and a document may state one without.

use crate::diagnostic::Diagnostic;
use crate::map::Map;
use crate::value::Value;

/// Gives a variable with no default the first value of its enum, and leaves out one that has neither.
pub fn complete(mut document: Map, diagnostics: &mut Vec<Diagnostic>) -> Map {
    document.change_array("servers", |servers| {
        let servers = servers.into_items().into_iter().map(|server| match server {
            Value::Map(server) => complete_server(server, diagnostics).into(),
            other => other,
        });
        Value::List(servers.collect())
    });
    document
}

fn complete_server(mut server: Map, diagnostics: &mut Vec<Diagnostic>) -> Map {
    let Some(value) = server.raw_mut("variables").filter(|variables| variables.is_array()) else {
        return server;
    };
    let mut declared = std::mem::take(value).into_array().unwrap_or_default();
    declared.sort_keys();

    let mut variables = Map::new();
    for (name, variable) in declared {
        if !variable.is_array() {
            variables.set(name, variable);
            continue;
        }
        let mut variable = variable.into_array().unwrap_or_default();
        if variable.text("default").is_none_or(str::is_empty) {
            let first = first_of_enum(&variable).map(str::to_owned);
            diagnostics.push(no_default(&name, first.as_deref(), "it declares no `enum` to take one from either, so it is left out of the emitted document rather than resolving the server URL to a value nobody serves."));
            let Some(first) = first else { continue };
            variable.set("default", first);
        }
        variables.set(name, variable);
    }
    if variables.is_empty() {
        server.take("variables");
    } else {
        server.set("variables", variables);
    }
    server
}

pub fn first_of_enum(variable: &Map) -> Option<&str> {
    variable.raw("enum")?.items().next()?.as_str().filter(|first| !first.is_empty())
}

/// `unresolved` says what becomes of a variable with no enum either.
pub fn no_default(name: &str, first: Option<&str>, unresolved: &str) -> Diagnostic {
    let instead = match first {
        Some(first) => format!("the first value of the `enum` it declares (`{first}`) stands in as one."),
        None => unresolved.to_owned(),
    };
    Diagnostic::warning(
        "server.variable-no-default",
        format!("Server variable `{name}` declares no default, which every OpenAPI version requires of one: {instead}"),
    )
    .help("Give the variable a `default` in the server definition — one of its `enum` values, where it declares an enum.")
}
