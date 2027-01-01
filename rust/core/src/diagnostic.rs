//! What a run says about the document beside its output.

use crate::json;
use crate::map::Map;
use crate::value::Value;

#[derive(Clone, Copy, Debug, PartialEq, Eq)]
pub enum Severity {
    Error,
    Warning,
    Info,
}

impl Severity {
    pub fn name(self) -> &'static str {
        match self {
            Severity::Error => "error",
            Severity::Warning => "warning",
            Severity::Info => "info",
        }
    }
}

#[derive(Clone, Debug)]
pub struct Diagnostic {
    pub severity: Severity,
    pub code: &'static str,
    pub message: String,
    pub route: Option<String>,
    pub help: Option<&'static str>,
}

impl Diagnostic {
    fn new(severity: Severity, code: &'static str, message: impl AsRef<str>) -> Self {
        Self { severity, code, message: plain(message.as_ref()), route: None, help: None }
    }

    pub fn error(code: &'static str, message: impl AsRef<str>) -> Self {
        Self::new(Severity::Error, code, message)
    }

    pub fn warning(code: &'static str, message: impl AsRef<str>) -> Self {
        Self::new(Severity::Warning, code, message)
    }

    pub fn info(code: &'static str, message: impl AsRef<str>) -> Self {
        Self::new(Severity::Info, code, message)
    }

    pub fn help(mut self, help: &'static str) -> Self {
        self.help = Some(help);
        self
    }

    pub fn route(mut self, route: Option<String>) -> Self {
        self.route = route;
        self
    }

    fn into_value(self) -> Value {
        let mut out = Map::new().with("severity", self.severity.name()).with("code", self.code).with("message", self.message);
        if let Some(route) = self.route {
            out.set("routeSignature", route);
        }
        if let Some(help) = self.help {
            out.set("help", help);
        }
        out.into()
    }
}

/// The list as JSON, in the same canonical form as a document.
pub fn to_json(diagnostics: Vec<Diagnostic>) -> String {
    let list: Vec<Value> = diagnostics.into_iter().map(Diagnostic::into_value).collect();
    json::write(&list.into()).unwrap_or_default()
}

/// Text safe to print in a terminal: anything that moves the cursor or turns the direction of writing round is
/// spelled out.
pub fn plain(text: &str) -> String {
    let mut out = String::with_capacity(text.len());
    for character in text.chars() {
        match character {
            '\0'..='\u{1f}' | '\u{7f}' => out.push_str(&format!("\\x{:02X}", character as u32)),
            '\u{80}'..='\u{9f}' | '\u{61c}' | '\u{200e}' | '\u{200f}' | '\u{2028}'..='\u{202e}' | '\u{2066}'..='\u{2069}' => {
                out.push_str(&format!("\\u{{{:04X}}}", character as u32));
            }
            _ => out.push(character),
        }
    }
    out
}

/// As [`plain`], with line breaks kept.
pub fn plain_lines(text: &str) -> String {
    text.replace("\r\n", "\n").replace('\r', "\n").split('\n').map(plain).collect::<Vec<_>>().join("\n")
}
