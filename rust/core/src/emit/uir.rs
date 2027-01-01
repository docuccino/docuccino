//! The document in full.

use super::Provenance;
use crate::document::{drop_stranded, lift, reached};
use crate::map::Map;
use crate::value::Value;

pub fn make(document: Map, provenance: Provenance) -> Map {
    if provenance == Provenance::Full {
        return lift(document);
    }
    let before = reached(&document);
    // Levelled before it is lifted: provenance is found under `x-docuccino` alone, and lifting puts it deeper.
    let mut document = Value::from(document);
    level(&mut document, provenance);
    lift(drop_stranded(&before, document.into_array().unwrap_or_default()))
}

/// Applies the level to every `x-docuccino` in the tree.
fn level(node: &mut Value, provenance: Provenance) {
    match node {
        Value::Map(map) => {
            for (key, value) in map.iter_mut() {
                if key == "x-docuccino" && value.is_array() {
                    level_extension(value, provenance);
                } else {
                    level(value, provenance);
                }
            }
        }
        Value::List(items) => items.iter_mut().for_each(|item| level(item, provenance)),
        _ => {}
    }
}

fn level_extension(extension: &mut Value, provenance: Provenance) {
    let mut members = std::mem::take(extension).into_array().unwrap_or_default();
    if provenance == Provenance::None {
        members.take("provenance");
    }
    for (key, value) in members.iter_mut() {
        if key != "provenance" {
            level(value, provenance);
            continue;
        }
        for record in value.items_mut() {
            if let Value::Map(fields) = record
                && fields.take("overrode").is_some()
            {
                *record = std::mem::take(fields).into();
            }
        }
    }
    *extension = members.into();
}
