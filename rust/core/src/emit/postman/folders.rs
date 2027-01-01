//! Folders, made of tags. A tag may name another as its parent.

#![expect(clippy::indexing_slicing, reason = "every index is a place in the list of folders, which only grows")]

use super::{description, set_text};
use crate::map::Map;
use crate::value::Value;
use std::collections::HashMap;

/// A folder deeper than this is more than JSON output may hold, so no more than this many are made.
const MOST_LEVELS: usize = 128;

pub struct Operation {
    pub tags: Vec<String>,
    pub item: Value,
}

struct Folder {
    name: String,
    tag: Map,
    children: Vec<usize>,
    requests: Vec<Value>,
}

/// The tags in the order they are declared, then the rest by name; each operation in the first of its tags, and
/// those with none at the end.
pub fn tree(tags: &[&Value], operations: Vec<Operation>) -> Value {
    let mut folders: Vec<Folder> = Vec::new();
    let mut places: HashMap<String, usize> = HashMap::new();
    let declared = tags.iter().filter_map(|tag| tag.as_map().map(|tag| (tag.text("name").unwrap_or_default(), tag.clone())));
    let mut used: Vec<&str> = operations.iter().flat_map(|operation| &operation.tags).map(String::as_str).collect();
    used.sort_unstable();
    for (name, tag) in declared.chain(used.into_iter().map(|name| (name, Map::new()))) {
        if !name.is_empty() && !places.contains_key(name) {
            places.insert(name.to_owned(), folders.len());
            folders.push(Folder { name: name.to_owned(), tag, children: Vec::new(), requests: Vec::new() });
        }
    }

    let parents: Vec<Option<usize>> = folders.iter().map(|folder| places.get(folder.tag.text("parent")?).copied()).collect();
    let (roots, order) = arrange(&mut folders, &parents);

    let mut loose = Vec::new();
    for operation in operations {
        match operation.tags.iter().filter_map(|tag| places.get(tag)).min() {
            Some(place) => folders[*place].requests.push(operation.item),
            None => loose.push(operation.item),
        }
    }

    // From the innermost out, so that what a folder holds is made before it is.
    let mut made: Vec<Option<Value>> = folders.iter().map(|_| None).collect();
    for (place, level) in order.into_iter().rev() {
        let folder = &mut folders[place];
        let children: Vec<Value> = folder.children.iter().filter_map(|child| made[*child].take()).collect();
        if folder.requests.is_empty() && children.is_empty() {
            continue;
        }
        let mut out = Map::new().with("name", folder.name.as_str());
        set_text(&mut out, "description", description::folder(&folder.tag));
        let held = if level > MOST_LEVELS { Vec::new() } else { [std::mem::take(&mut folder.requests), children].concat() };
        out.set("item", held);
        made[place] = Some(out.into());
    }
    let mut items: Vec<Value> = roots.into_iter().filter_map(|root| made[root].take()).collect();
    items.append(&mut loose);
    Value::List(items)
}

/// Puts each folder in its parent. Gives the ones with none, and all of them with their level, each after its parent.
/// A chain of parents that comes back to itself has no top, so every folder that leads into one stands by itself.
fn arrange(folders: &mut [Folder], parents: &[Option<usize>]) -> (Vec<usize>, Vec<(usize, usize)>) {
    // A chain longer than there are folders has been somewhere twice.
    let mut endless = vec![false; folders.len()];
    let mut ends = vec![false; folders.len()];
    for start in 0..folders.len() {
        let mut chain = Vec::new();
        let mut next = Some(start);
        let loops = loop {
            match next {
                None => break false,
                Some(at) if ends[at] => break false,
                Some(at) if endless[at] || chain.len() > folders.len() => break true,
                Some(at) => {
                    chain.push(at);
                    next = parents[at];
                }
            }
        };
        let known = if loops { &mut endless } else { &mut ends };
        chain.into_iter().for_each(|at| known[at] = true);
    }

    let mut roots = Vec::new();
    for place in 0..folders.len() {
        match parents[place].filter(|_| !endless[place]) {
            Some(parent) => folders[parent].children.push(place),
            None => roots.push(place),
        }
    }
    let mut order: Vec<(usize, usize)> = roots.iter().map(|root| (*root, 0)).collect();
    let mut at = 0;
    while let Some((place, level)) = order.get(at).copied() {
        order.extend(folders[place].children.iter().map(|child| (*child, level + 1)));
        at += 1;
    }
    (roots, order)
}
