//! An ordered map with text keys.

use crate::php;
use crate::value::Value;
use indexmap::IndexMap;
use std::borrow::Cow;

/// Members in the order they were added. Setting a member that is there keeps its place, and one that was taken
/// out and set again goes last, as in a PHP array.
#[derive(Clone, Debug, Default)]
pub struct Map(IndexMap<String, Value>);

impl Map {
    pub fn new() -> Self {
        Self::default()
    }

    pub fn len(&self) -> usize {
        self.0.len()
    }

    pub fn is_empty(&self) -> bool {
        self.0.is_empty()
    }

    /// Whether the member is there, whatever it holds. PHP's `array_key_exists`.
    pub fn has(&self, key: &str) -> bool {
        self.0.contains_key(key)
    }

    /// The member, or nothing where it is absent **or null**. PHP's `$map[$key] ?? null`.
    pub fn get(&self, key: &str) -> Option<&Value> {
        self.0.get(key).filter(|value| !matches!(value, Value::Null))
    }

    /// The member as it stands, null included.
    pub fn raw(&self, key: &str) -> Option<&Value> {
        self.0.get(key)
    }

    pub fn raw_mut(&mut self, key: &str) -> Option<&mut Value> {
        self.0.get_mut(key)
    }

    pub fn text(&self, key: &str) -> Option<&str> {
        self.0.get(key).and_then(Value::as_str)
    }

    /// The member as a map, a list's items named `0`, `1`, …; an empty one where it is not an array.
    pub fn array(&self, key: &str) -> Cow<'_, Map> {
        match self.0.get(key) {
            Some(Value::Map(map)) => Cow::Borrowed(map),
            other => Cow::Owned(other.cloned().and_then(Value::into_array).unwrap_or_default()),
        }
    }

    /// The items of the member whatever its keys are; none where it is not an array.
    pub fn list(&self, key: &str) -> Vec<&Value> {
        self.0.get(key).map(|value| value.items().collect()).unwrap_or_default()
    }

    pub fn set(&mut self, key: impl Into<String>, value: impl Into<Value>) {
        self.0.insert(key.into(), value.into());
    }

    /// The same map with one member more, for writing a small one out in place.
    pub fn with(mut self, key: &str, value: impl Into<Value>) -> Self {
        self.set(key, value);
        self
    }

    /// Takes a member out and closes the gap, so the others keep their order.
    pub fn take(&mut self, key: &str) -> Option<Value> {
        self.0.shift_remove(key)
    }

    /// Takes a member out without keeping the others in order, for a caller about to sort them.
    pub fn take_unordered(&mut self, key: &str) -> Option<Value> {
        self.0.swap_remove(key)
    }

    /// Replaces an array member with what `change` makes of it, in its place. Anything else is left alone.
    pub fn change_array(&mut self, key: &str, change: impl FnOnce(Value) -> Value) {
        if let Some(value) = self.0.get_mut(key).filter(|value| value.is_array()) {
            *value = change(std::mem::take(value));
        }
    }

    pub fn keys(&self) -> impl Iterator<Item = &String> {
        self.0.keys()
    }

    pub fn values(&self) -> impl Iterator<Item = &Value> {
        self.0.values()
    }

    pub fn values_mut(&mut self) -> impl Iterator<Item = &mut Value> {
        self.0.values_mut()
    }

    pub fn iter(&self) -> impl Iterator<Item = (&String, &Value)> {
        self.0.iter()
    }

    pub fn iter_mut(&mut self) -> impl Iterator<Item = (&String, &mut Value)> {
        self.0.iter_mut()
    }

    pub fn retain(&mut self, keep: impl FnMut(&String, &mut Value) -> bool) {
        self.0.retain(keep);
    }

    /// By the bytes of the key, which for UTF-8 is the order of its code points.
    pub fn sort_keys(&mut self) {
        self.0.sort_unstable_keys();
    }

    /// Adds the members of `other` this map has no answer to. PHP's `$map + $other`.
    pub fn fill_from(&mut self, other: Map) {
        for (key, value) in other {
            self.0.entry(key).or_insert(value);
        }
    }

    /// Whether the keys are exactly `0`, `1`, … in order, which makes a PHP array a list.
    pub fn is_list_like(&self) -> bool {
        self.0.keys().enumerate().all(|(index, key)| php::is_index(key, index))
    }

    /// PHP's `[...$a, ...$b]`. A member with a text key replaces the one before it, and one whose key is a whole
    /// number is **numbered again from 0**, so `{"5": x}` comes out as `{"0": x}`.
    pub fn spread<const N: usize>(maps: [Map; N]) -> Map {
        let mut out = Map::new();
        let mut next = 0;
        for (key, value) in maps.into_iter().flatten() {
            if php::is_int_key(&key) {
                out.set(next.to_string(), value);
                next += 1;
            } else {
                out.set(key, value);
            }
        }
        out
    }
}

impl IntoIterator for Map {
    type Item = (String, Value);
    type IntoIter = indexmap::map::IntoIter<String, Value>;

    fn into_iter(self) -> Self::IntoIter {
        self.0.into_iter()
    }
}

impl FromIterator<(String, Value)> for Map {
    fn from_iter<T: IntoIterator<Item = (String, Value)>>(members: T) -> Self {
        Self(members.into_iter().collect())
    }
}
