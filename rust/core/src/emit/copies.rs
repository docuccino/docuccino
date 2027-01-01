//! Writing out what a `$ref` names, where a version has no place to share it.
//!
//! A few shared parts that name each other can ask for more than any machine holds. So what a copy comes to, with all
//! it asks for in turn, is counted before anything is copied.

use crate::json::Refusal;
use std::collections::HashMap;

/// How much may be copied in all, as JSON with no space in it. An API of 500 operations, every answer of them
/// written out from one shared part of 80 KB, comes to less than half of this.
const MOST_BYTES: usize = 100_000_000;

/// How deep a copy may go, which is far deeper than an output that can be read.
const MOST_LEVELS: usize = 1_000;

/// A part of the document that is shared.
pub struct Part {
    pub bytes: usize,
    /// The part it is itself a `$ref` to, whose members it takes.
    pub next: Option<String>,
    pub uses: Vec<Use>,
}

/// A `$ref` to a shared part inside another, and how many levels down it is.
pub struct Use {
    pub name: String,
    pub level: usize,
}

pub struct Copies {
    parts: HashMap<String, Part>,
    /// Whether a part inside itself is left out, and so has an end.
    cuts_cycles: bool,
    bytes: usize,
    refusal: Option<Refusal>,
}

impl Copies {
    pub fn new(parts: HashMap<String, Part>, cuts_cycles: bool) -> Self {
        Self { parts, cuts_cycles, bytes: 0, refusal: None }
    }

    /// Whether a part may be written out at a pointer, with every part inside it. Once one may not, none may, and the
    /// output is refused.
    pub fn allows(&mut self, name: &str, at: &str) -> bool {
        if self.refusal.is_none() {
            self.refusal = self.count(name, at.matches('/').count()).err();
        }
        self.refusal.is_none()
    }

    pub fn result<T>(self, made: T) -> Result<T, Refusal> {
        self.refusal.map_or(Ok(made), Err)
    }

    fn count(&mut self, name: &str, level: usize) -> Result<(), Refusal> {
        let count = Count { parts: &self.parts, cuts_cycles: self.cuts_cycles };
        count.add(name, level, &mut Vec::new(), &mut self.bytes)
    }
}

struct Count<'a> {
    parts: &'a HashMap<String, Part>,
    cuts_cycles: bool,
}

impl<'a> Count<'a> {
    /// `within` is the parts this one is inside.
    fn add(&self, name: &str, level: usize, within: &mut Vec<&'a str>, bytes: &mut usize) -> Result<(), Refusal> {
        if level > MOST_LEVELS {
            return Err(Refusal::TooDeep);
        }
        let outside = within.len();
        let mut chain = Vec::new();
        let mut next = Some(name);
        while let Some((name, part)) = next.and_then(|name| self.parts.get_key_value(name)) {
            if within.contains(&name.as_str()) {
                within.truncate(outside);
                return if self.cuts_cycles { Ok(()) } else { Err(Refusal::Endless) };
            }
            within.push(name);
            chain.push(part);
            next = part.next.as_deref();
        }
        for part in chain {
            *bytes += part.bytes;
            if *bytes > MOST_BYTES {
                return Err(Refusal::TooLarge);
            }
            for inside in &part.uses {
                self.add(&inside.name, level + inside.level, within, bytes)?;
            }
        }
        within.truncate(outside);
        Ok(())
    }
}
