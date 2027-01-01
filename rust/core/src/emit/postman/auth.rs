//! Security schemes as Postman's `auth`, which holds one where OpenAPI may ask for several.

use super::Collection;
use crate::diagnostic::Diagnostic;
use crate::map::Map;
use crate::php::{compare_text, sort_by};
use crate::value::Value;

/// Which grant to use of several.
const GRANTS: [&str; 4] = ["authorizationCode", "clientCredentials", "password", "implicit"];

/// Which scheme to use where a request needs more than one.
const SCHEMES: [&str; 5] = ["http:bearer", "oauth2", "apiKey", "http:basic", "http:digest"];

#[derive(PartialEq, Eq)]
pub struct Auth {
    kind: &'static str,
    entries: Vec<(&'static str, String)>,
}

impl Auth {
    pub fn into_value(self) -> Value {
        let entry = |(key, value): (&str, String)| Map::new().with("key", key).with("value", value).with("type", "string").into();
        let entries: Vec<Value> = self.entries.into_iter().map(entry).collect();
        Map::new().with("type", self.kind).with(self.kind, entries).into()
    }
}

impl Collection<'_> {
    /// What an operation sends where that is not what the whole document does.
    pub fn operation_auth(&mut self, operation: &Map, document: &Map, signature: &str) -> Option<Value> {
        operation.raw("security").filter(|security| security.is_array())?;
        let security = operation.list("security");
        if security.is_empty() {
            return Some(Map::new().with("type", "noauth").into());
        }
        self.report_auth(&security, Some(signature));
        let auth = self.auth(&security);
        if auth == self.auth(&document.list("security")) { None } else { auth.map(Auth::into_value) }
    }

    /// The first of the alternatives, as far as Postman can hold it.
    pub fn auth(&self, security: &[&Value]) -> Option<Auth> {
        let requirement = first_requirement(security);
        let schemes = self.components.array("securitySchemes");
        let key = preferred(&requirement, &schemes)?;
        let scopes = requirement.list(&key).into_iter().filter_map(Value::as_str).collect();
        auth(&key, &schemes.array(&key), scopes)
    }

    pub fn report_auth(&mut self, security: &[&Value], signature: Option<&str>) {
        let requirement = first_requirement(security);
        let schemes = self.components.array("securitySchemes");
        let mut names: Vec<&str> = requirement.keys().map(String::as_str).collect();
        names.sort_unstable();
        let route = signature.map(str::to_owned);

        let Some(key) = preferred(&requirement, &schemes) else {
            for name in names {
                let scheme = schemes.array(name);
                let kind = scheme.text("type").unwrap_or("an unknown type");
                self.diagnostics.push(Diagnostic::warning("postman.auth-unsupported", format!("Security scheme `{name}` ({kind}) has no Postman equivalent; requests are sent unauthenticated and the credential must be added by hand.")).route(route.clone()));
            }
            return;
        };
        if names.len() > 1 {
            let quoted = |names: &[&str]| names.iter().map(|name| format!("`{name}`")).collect::<Vec<_>>().join(" and ");
            let others: Vec<&str> = names.iter().copied().filter(|name| *name != key).collect();
            self.diagnostics.push(Diagnostic::warning("postman.auth-multi-scheme", format!("Requires {} together, but a Postman request carries one credential; the collection sends `{key}` — supply {} yourself.", quoted(&names), quoted(&others))).route(route));
        }
    }
}

fn first_requirement(security: &[&Value]) -> Map {
    security.first().filter(|first| first.is_array()).and_then(|first| (*first).clone().into_array()).unwrap_or_default()
}

fn preferred(requirement: &Map, schemes: &Map) -> Option<String> {
    let usable = requirement.keys().filter_map(|key| {
        let scheme = schemes.array(key);
        let kind = scheme.text("type")?;
        let (fits, name) = match kind {
            "http" => {
                let name = http_scheme(&scheme);
                (matches!(name.as_str(), "bearer" | "basic" | "digest"), format!("http:{name}"))
            }
            "apiKey" => (scheme.text("in") != Some("cookie"), kind.to_owned()),
            _ => (kind == "oauth2", kind.to_owned()),
        };
        fits.then(|| (SCHEMES.iter().position(|scheme| *scheme == name), key))
    });
    let ranked = sort_by(usable.collect(), |a, b| a.0.cmp(&b.0).then_with(|| compare_text(a.1, b.1)));
    ranked.first().map(|(_, key)| (*key).clone())
}

fn http_scheme(scheme: &Map) -> String {
    scheme.text("scheme").unwrap_or_default().to_ascii_lowercase()
}

/// The credentials are variables named after the scheme, for whoever imports the collection to fill in.
fn auth(key: &str, scheme: &Map, scopes: Vec<&str>) -> Option<Auth> {
    let login = || vec![("username", format!("{{{{{key}Username}}}}")), ("password", format!("{{{{{key}Password}}}}"))];
    let token = format!("{{{{{key}}}}}");
    Some(match scheme.text("type")? {
        "http" => match http_scheme(scheme).as_str() {
            "bearer" => Auth { kind: "bearer", entries: vec![("token", token)] },
            "basic" => Auth { kind: "basic", entries: login() },
            "digest" => Auth { kind: "digest", entries: login() },
            _ => return None,
        },
        "apiKey" => {
            let place = scheme.text("in").unwrap_or("header");
            let name = scheme.text("name").unwrap_or(key);
            let entries = vec![("key", name.to_owned()), ("value", token), ("in", place.to_owned())];
            return matches!(place, "header" | "query").then_some(Auth { kind: "apikey", entries });
        }
        "oauth2" => return oauth2(key, scheme, scopes),
        _ => return None,
    })
}

fn oauth2(key: &str, scheme: &Map, scopes: Vec<&str>) -> Option<Auth> {
    let flows = scheme.array("flows");
    let (grant, flow) = GRANTS.into_iter().find_map(|grant| Some((grant, flows.raw(grant).filter(|flow| flow.is_array())?)))?;
    let flow = flow.clone().into_array().unwrap_or_default();
    let declared = flow.array("scopes");
    let mut scopes: Vec<&str> = if scopes.is_empty() { declared.keys().map(String::as_str).collect() } else { scopes };
    scopes.sort_unstable();

    let mut entries = vec![
        ("grant_type", grant.to_owned()),
        ("clientId", format!("{{{{{key}ClientId}}}}")),
        ("clientSecret", format!("{{{{{key}ClientSecret}}}}")),
        ("addTokenTo", "header".to_owned()),
    ];
    for (from, to) in [("authorizationUrl", "authUrl"), ("tokenUrl", "accessTokenUrl"), ("refreshUrl", "refreshTokenUrl")] {
        if let Some(url) = flow.text(from).filter(|url| !url.is_empty()) {
            entries.push((to, url.to_owned()));
        }
    }
    if !scopes.is_empty() {
        entries.push(("scope", scopes.join(" ")));
    }
    Some(Auth { kind: "oauth2", entries })
}
