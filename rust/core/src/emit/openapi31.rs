//! OpenAPI 3.1: 3.2 with every member that version added taken out, and each one reported.

use super::copies::{Copies, Part, Use};
use super::{Options, openapi32, server_variables};
use crate::diagnostic::Diagnostic;
use crate::document::METHODS;
use crate::json::Refusal;
use crate::map::Map;
use crate::pointer::child;
use crate::value::Value;
use std::collections::HashMap;

#[derive(Clone, Copy, PartialEq, Eq)]
enum Kind {
    Components,
    PathItem,
    Operation,
    RequestBody,
    Response,
    Parameter,
    Header,
    MediaType,
    Encoding,
    Example,
    Link,
    Server,
    SecurityScheme,
    OauthFlows,
}

#[derive(Clone, Copy)]
enum Shape {
    One,
    List,
    Map,
    /// A map whose `x-` members are extensions and not names.
    ExtensibleMap,
    PathItems,
    Callbacks,
}

fn children(kind: Kind) -> &'static [(&'static str, Shape, Kind)] {
    use Shape::{Callbacks, ExtensibleMap, List, Map, One, PathItems};
    match kind {
        Kind::Components => &[
            ("responses", Map, Kind::Response),
            ("parameters", Map, Kind::Parameter),
            ("examples", Map, Kind::Example),
            ("requestBodies", Map, Kind::RequestBody),
            ("headers", Map, Kind::Header),
            ("securitySchemes", Map, Kind::SecurityScheme),
            ("links", Map, Kind::Link),
            ("callbacks", Callbacks, Kind::PathItem),
            ("pathItems", PathItems, Kind::PathItem),
        ],
        Kind::Operation => &[
            ("servers", List, Kind::Server),
            ("parameters", List, Kind::Parameter),
            ("requestBody", One, Kind::RequestBody),
            ("responses", ExtensibleMap, Kind::Response),
            ("callbacks", Callbacks, Kind::PathItem),
        ],
        Kind::RequestBody => &[("content", Map, Kind::MediaType)],
        Kind::Response => &[("headers", Map, Kind::Header), ("content", Map, Kind::MediaType), ("links", Map, Kind::Link)],
        Kind::Parameter | Kind::Header => &[("content", Map, Kind::MediaType), ("examples", Map, Kind::Example)],
        Kind::MediaType => &[("encoding", Map, Kind::Encoding), ("examples", Map, Kind::Example)],
        Kind::Encoding => &[("headers", Map, Kind::Header)],
        Kind::Link => &[("server", One, Kind::Server)],
        Kind::SecurityScheme => &[("flows", One, Kind::OauthFlows)],
        Kind::PathItem | Kind::Example | Kind::Server | Kind::OauthFlows => &[],
    }
}

/// The members 3.2 added to each kind of object.
fn new_members(kind: Kind) -> &'static [&'static str] {
    match kind {
        Kind::Components => &["mediaTypes"],
        Kind::Response => &["summary"],
        Kind::MediaType => &["description", "itemSchema", "prefixEncoding", "itemEncoding"],
        Kind::Encoding => &["encoding", "prefixEncoding", "itemEncoding"],
        Kind::Example => &["dataValue", "serializedValue"],
        Kind::Server => &["name"],
        Kind::SecurityScheme => &["deprecated", "oauth2MetadataUrl"],
        Kind::OauthFlows => &["deviceAuthorization"],
        _ => &[],
    }
}

/// 3.2 lets a parameter be `in: querystring`. Nothing in 3.1 says that, so the whole parameter goes.
const QUERY_STRING_HELP: &str = "Keep the 3.2 artifact for consumers that need this input: OpenAPI 3.1 has no way to describe the raw query string as one value, and a `query` parameter is a different contract rather than the same one renamed.";

/// 3.2 lets a parameter have `style: cookie`. Without the member it stands at the one cookie style of 3.1.
const COOKIE_STYLE_HELP: &str = "The parameter stands at `form`, the only cookie style OpenAPI 3.1 spells and its default there, and nothing is written in the dropped member's place: both styles default `explode` to true, so an exploded value stays exploded. What the older artifacts cannot say is the rest of RFC 6265 — `form` percent-encodes where `cookie` escapes nothing, and joins an exploded array or object on `&` rather than `; `. Keep the 3.2 artifact for consumers that need the cookie wire format.";

const TAG_MEMBERS: [(&str, &str, &str); 3] = [
    ("summary", "downlevel.tag-summary", "Tags fall back to their `name` for display."),
    ("parent", "downlevel.tag-parent", "The tag hierarchy flattens; nest the naming instead (e.g. \"Billing / Invoices\")."),
    ("kind", "downlevel.tag-kind", "Tag categorisation is lost; 3.1 consumers treat every tag the same."),
];

const SHARED_PARAMETER: &str = "#/components/parameters/";
const SHARED_MEDIA_TYPE: &str = "#/components/mediaTypes/";

/// `for_30` says that a 3.0 output is being made of the result.
pub fn make(document: Map, options: &Options, for_30: bool, diagnostics: &mut Vec<Diagnostic>) -> Result<Map, Refusal> {
    let made = openapi32::make(document, options, for_30, diagnostics);
    let mut document = server_variables::complete(made, diagnostics);

    document.set("openapi", "3.1.1");
    if document.text("jsonSchemaDialect") == Some("https://spec.openapis.org/oas/3.2/dialect/base") {
        document.set("jsonSchemaDialect", "https://spec.openapis.org/oas/3.1/dialect/base");
    }

    let shared = |section: &str| {
        let components = document.raw("components").and_then(Value::as_map);
        components.and_then(|components| components.raw(section)).cloned().and_then(Value::into_array).unwrap_or_default()
    };
    let media_types = shared("mediaTypes");
    let dropped_parameters = dropped_parameters(&shared("parameters"));
    let copies = Copies::new(media_types.iter().filter_map(|(name, media_type)| Some((name.clone(), part(media_type)?))).collect(), false);
    let mut downlevel = Downlevel { media_types, copies, copying: false, dropped_parameters, diagnostics };

    let has_groups = document.get("x-tagGroups").is_some();
    document.change_array("tags", |tags| downlevel.tags(tags, has_groups));
    document.change_array("servers", |servers| downlevel.list(Kind::Server, servers, "#/servers"));
    for section in ["paths", "webhooks"] {
        document.change_array(section, |items| downlevel.path_items(items, &child("#", section)));
    }
    document.change_array("components", |components| downlevel.object(Kind::Components, components, "#/components"));
    downlevel.copies.result(document)
}

/// A shared media type as what it takes to write it out.
fn part(media_type: &Value) -> Option<Part> {
    let mut uses = Vec::new();
    media_types_in(Kind::MediaType, media_type.as_map()?, 0, &mut uses);
    Some(Part { bytes: media_type.bytes(), next: None, uses })
}

/// Every place in a part of a media type where [`Downlevel::inlined`] writes a shared one out.
fn media_types_in(kind: Kind, node: &Map, level: usize, uses: &mut Vec<Use>) {
    for (member, shape, kind) in children(kind) {
        let Some(held) = node.raw(member) else { continue };
        let (nodes, level): (Vec<&Value>, usize) =
            if let Shape::One = shape { (vec![held], level + 1) } else { (held.items().collect(), level + 2) };
        for node in nodes.into_iter().filter_map(Value::as_map) {
            match node.text("$ref").and_then(|reference| reference.strip_prefix(SHARED_MEDIA_TYPE)) {
                Some(name) if *kind == Kind::MediaType => uses.push(Use { name: name.to_owned(), level }),
                _ => media_types_in(*kind, node, level, uses),
            }
        }
    }
}

/// Why a shared parameter goes: it is `in: querystring`, or its `$ref` leads to one that is.
struct Loss {
    through: Option<String>,
}

/// Every shared parameter that goes. A `$ref` is followed to where it ends, and one that comes back to itself ends
/// nowhere.
fn dropped_parameters(shared: &Map) -> HashMap<String, Loss> {
    let mut goes: HashMap<&str, bool> = HashMap::new();
    for name in shared.keys() {
        let mut chain = Vec::new();
        let mut next = Some(name.as_str());
        let found = loop {
            let Some(name) = next else { break false };
            if let Some(known) = goes.get(name) {
                break *known;
            }
            goes.insert(name, false);
            chain.push(name);
            let Some(parameter) = shared.raw(name).and_then(Value::as_map) else { break false };
            if is_query_string(parameter) {
                break true;
            }
            next = parameter.text("$ref").and_then(|reference| reference.strip_prefix(SHARED_PARAMETER));
        };
        if found {
            goes.extend(chain.into_iter().map(|name| (name, true)));
        }
    }

    let lost = shared.iter().filter(|(name, _)| goes.get(name.as_str()) == Some(&true));
    let losses = lost.filter_map(|(name, parameter)| {
        let parameter = parameter.as_map()?;
        let through = if is_query_string(parameter) { None } else { parameter.text("$ref").map(str::to_owned) };
        Some((name.clone(), Loss { through }))
    });
    losses.collect()
}

fn is_query_string(parameter: &Map) -> bool {
    parameter.text("in") == Some("querystring")
}

struct Downlevel<'a> {
    media_types: Map,
    copies: Copies,
    /// Whether this is inside a shared media type being written out, which was counted with it.
    copying: bool,
    dropped_parameters: HashMap<String, Loss>,
    diagnostics: &'a mut Vec<Diagnostic>,
}

impl Downlevel<'_> {
    fn tags(&mut self, tags: Value, has_groups: bool) -> Value {
        let mut dropped: [Vec<String>; 3] = Default::default();
        let mut tags = Value::List(tags.into_items());
        for tag in tags.items_mut() {
            let Value::Map(map) = tag else { continue };
            let name = map.text("name").unwrap_or("(unnamed)").to_owned();
            for ((member, ..), dropped) in TAG_MEMBERS.iter().zip(&mut dropped) {
                if map.get(member).is_some() {
                    map.take(member);
                    dropped.push(name.clone());
                }
            }
            *tag = std::mem::take(map).into();
        }

        for ((member, code, help), names) in TAG_MEMBERS.into_iter().zip(dropped) {
            let from = match names.as_slice() {
                [] => continue,
                [name] => format!("tag `{name}`"),
                many => format!("{} tags ({})", many.len(), many.iter().map(|name| format!("`{name}`")).collect::<Vec<_>>().join(", ")),
            };
            let message = format!("Dropped the OpenAPI 3.2 `{member}` member from {from}, which OpenAPI 3.1 does not define.");
            self.diagnostics.push(if member == "parent" && has_groups {
                Diagnostic::info(code, message).help("Only the 3.2 `parent` member is dropped; this document also states the hierarchy as `x-tagGroups`, which the renderers reading that convention still group by.")
            } else {
                Diagnostic::warning(code, message).help(help)
            });
        }
        tags
    }

    fn path_items(&mut self, items: Value, at: &str) -> Value {
        let mut items = items.into_array().unwrap_or_default();
        for (template, item) in items.iter_mut().filter(|(_, item)| item.is_array()) {
            let node = std::mem::take(item).into_array().unwrap_or_default();
            *item = self.path_item(template, node, &child(at, template)).into();
        }
        items.into()
    }

    fn path_item(&mut self, template: &str, mut item: Map, at: &str) -> Map {
        if item.get("query").is_some() {
            item.take("query");
            self.diagnostics.push(
                Diagnostic::warning(
                    "downlevel.query-method",
                    "Dropped the OpenAPI 3.2 `query` HTTP method, which OpenAPI 3.1 and below do not define.",
                )
                .route(Some(format!("QUERY {template}")))
                .help("Consumers on 3.1 toolchains will not see this operation; keep the 3.2 artifact for full fidelity."),
            );
        }
        if item.get("additionalOperations").is_some() {
            item.take("additionalOperations");
            self.diagnostics.push(
                Diagnostic::warning(
                    "downlevel.additional-operations",
                    "Dropped the OpenAPI 3.2 `additionalOperations` member, which OpenAPI 3.1 and below do not define.",
                )
                .route(Some(template.to_owned()))
                .help("Model custom HTTP methods with a standard method on 3.1 toolchains."),
            );
        }
        item.change_array("servers", |servers| self.list(Kind::Server, servers, &child(at, "servers")));
        self.parameters(&mut item, &child(at, "parameters"));
        for method in METHODS {
            item.change_array(method, |operation| self.object(Kind::Operation, operation, &child(at, method)));
        }
        item
    }

    /// A list of parameters none of which is left is taken out, unless it was empty before.
    fn parameters(&mut self, node: &mut Map, at: &str) {
        let had_some = node.raw("parameters").is_some_and(|parameters| parameters.is_array() && !parameters.is_empty());
        node.change_array("parameters", |parameters| self.list(Kind::Parameter, parameters, at));
        if had_some && node.raw("parameters").is_some_and(Value::is_empty_array) {
            node.take("parameters");
        }
    }

    fn object(&mut self, kind: Kind, node: Value, at: &str) -> Value {
        let mut node = node.into_array().unwrap_or_default();
        let had_members = !node.is_empty();

        for member in new_members(kind) {
            if node.take(member).is_some() {
                let message = format!(
                    "Dropped the OpenAPI 3.2 `{member}` member ({}), which OpenAPI 3.1 and below do not define.",
                    child(at, member)
                );
                self.diagnostics.push(
                    Diagnostic::warning("downlevel.member-not-in-3.1", message)
                        .help("Keep the 3.2 artifact for full fidelity; 3.1 and 3.0 consumers cannot be told this."),
                );
            }
        }
        if kind == Kind::Parameter && node.text("style") == Some("cookie") {
            node.take("style");
            let message = format!("Dropped the OpenAPI 3.2 `style: cookie` value ({at}/style), which OpenAPI 3.1 and below do not define.");
            self.diagnostics.push(Diagnostic::warning("downlevel.value-not-in-3.1", message).help(COOKIE_STYLE_HELP));
        }

        for (member, shape, kind) in children(kind) {
            let at = child(at, member);
            if let (Shape::List, Kind::Parameter) = (shape, kind) {
                self.parameters(&mut node, &at);
                continue;
            }
            let had_some = node.raw(member).is_some_and(|value| !value.is_empty());
            node.change_array(member, |value| match shape {
                Shape::One => self.object(*kind, value, &at),
                Shape::List => self.list(*kind, value, &at),
                Shape::PathItems => self.path_items(value, &at),
                Shape::Callbacks => self.callbacks(value, &at),
                Shape::Map => self.map(*kind, value, &at, false),
                Shape::ExtensibleMap => self.map(*kind, value, &at, true),
            });
            if *kind == Kind::Parameter && had_some && node.raw(member).is_some_and(Value::is_empty_array) {
                node.take(member);
            }
        }
        if node.is_empty() && had_members { Value::empty_object() } else { node.into() }
    }

    fn list(&mut self, kind: Kind, list: Value, at: &str) -> Value {
        let mut out = Vec::new();
        for (index, item) in list.into_items().into_iter().enumerate() {
            if !item.is_array() {
                out.push(item);
                continue;
            }
            let at = child(at, &index.to_string());
            if kind == Kind::Parameter && self.drops(&item, &at) {
                continue;
            }
            out.push(self.object(kind, item, &at));
        }
        out.into()
    }

    /// Whether a parameter in a list goes. One that is a `$ref` was reported where the shared parameter was.
    fn drops(&mut self, parameter: &Value, at: &str) -> bool {
        let Some(parameter) = parameter.as_map() else { return false };
        if let Some(name) = parameter.text("$ref").and_then(|reference| reference.strip_prefix(SHARED_PARAMETER)) {
            return self.dropped_parameters.contains_key(name);
        }
        if !is_query_string(parameter) {
            return false;
        }
        let name = parameter.text("name").unwrap_or("(unnamed)");
        let message = format!(
            "Dropped the parameter `{name}` ({at}), whose OpenAPI 3.2 `in: querystring` value OpenAPI 3.1 and below do not define."
        );
        self.diagnostics.push(Diagnostic::warning("downlevel.value-not-in-3.1", message).help(QUERY_STRING_HELP));
        true
    }

    fn callbacks(&mut self, callbacks: Value, at: &str) -> Value {
        let mut callbacks = callbacks.into_array().unwrap_or_default();
        for (name, callback) in callbacks.iter_mut().filter(|(_, callback)| callback.is_array()) {
            *callback = self.path_items(std::mem::take(callback), &child(at, name));
        }
        callbacks.into()
    }

    fn map(&mut self, kind: Kind, map: Value, at: &str, extensible: bool) -> Value {
        let mut out = Map::new();
        for (name, member) in map.into_array().unwrap_or_default() {
            if (extensible && name.starts_with("x-")) || !member.is_array() {
                out.set(name, member);
                continue;
            }
            let at = child(at, &name);
            if kind == Kind::Parameter
                && let Some(loss) = self.dropped_parameters.get(&name)
            {
                let why = match &loss.through {
                    None => "whose".to_owned(),
                    Some(through) => format!("which resolves through `{through}` to an"),
                };
                let message = format!(
                    "Dropped the shared parameter `{name}` ({at}), {why} OpenAPI 3.2 `in: querystring` value OpenAPI 3.1 and below do not define, along with every `$ref` naming it."
                );
                self.diagnostics.push(Diagnostic::warning("downlevel.value-not-in-3.1", message).help(QUERY_STRING_HELP));
                continue;
            }
            let inlined = if kind == Kind::MediaType { self.inlined(&member, &at) } else { None };
            let outside = self.copying;
            self.copying |= inlined.is_some();
            let member = self.object(kind, inlined.unwrap_or(member), &at);
            self.copying = outside;
            out.set(name, member);
        }
        out.into()
    }

    /// `components.mediaTypes` is new in 3.2, so what a media type refers to there is written out.
    fn inlined(&mut self, media_type: &Value, at: &str) -> Option<Value> {
        let name = media_type.as_map()?.text("$ref")?.strip_prefix(SHARED_MEDIA_TYPE)?;
        let shared = self.media_types.raw(name).filter(|shared| shared.is_array())?;
        (self.copying || self.copies.allows(name, at)).then(|| shared.clone())
    }
}
