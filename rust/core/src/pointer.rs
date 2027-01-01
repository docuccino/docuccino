//! JSON Pointers (RFC 6901).

pub fn escape(token: &str) -> String {
    token.replace('~', "~0").replace('/', "~1")
}

pub fn unescape(token: &str) -> String {
    token.replace("~1", "/").replace("~0", "~")
}

pub fn child(parent: &str, token: &str) -> String {
    if token.contains(['~', '/']) { format!("{parent}/{}", escape(token)) } else { format!("{parent}/{token}") }
}
