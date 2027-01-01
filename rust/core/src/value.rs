//! One value of a document.

use crate::map::Map;
use crate::php;

/// A document's values, as PHP holds them. PHP has one array for lists and maps both, so a JSON object it reads
/// becomes an array **unless that would lose which one it was**: `{}` and `{"0": …}` are kept as objects.
///
/// - `List` is an array whose keys are 0, 1, …, the empty array included;
/// - `Map` is an array with any other keys;
/// - `Object` is a `stdClass`. Most of the core reads arrays only and passes an object through as it is.
///
/// A map is turned into a value with `Value::from`, which decides between the first two, so a `Map` never holds
/// the keys of a list.
#[derive(Clone, Debug, Default)]
pub enum Value {
    #[default]
    Null,
    Bool(bool),
    Int(i64),
    Float(f64),
    Text(String),
    List(Vec<Value>),
    Map(Map),
    Object(Map),
}

impl Value {
    /// An object with nothing in it, written `{}`.
    pub fn empty_object() -> Self {
        Value::Object(Map::new())
    }

    pub fn as_str(&self) -> Option<&str> {
        match self {
            Value::Text(text) => Some(text),
            _ => None,
        }
    }

    /// PHP's `is_array`, which an object is not.
    pub fn is_array(&self) -> bool {
        matches!(self, Value::List(_) | Value::Map(_))
    }

    pub fn is_empty_array(&self) -> bool {
        matches!(self, Value::List(items) if items.is_empty())
    }

    pub fn is_number(&self) -> bool {
        matches!(self, Value::Int(_) | Value::Float(_))
    }

    /// The members of an array that has names. A list has none a reader could ask for.
    pub fn as_map(&self) -> Option<&Map> {
        match self {
            Value::Map(map) => Some(map),
            _ => None,
        }
    }

    /// An array as a map, a list's items named `0`, `1`, …; nothing for any other value.
    pub fn into_array(self) -> Option<Map> {
        match self {
            Value::Map(map) => Some(map),
            Value::List(items) => Some(numbered(items)),
            _ => None,
        }
    }

    /// As [`Value::into_array`], with an object read as one too.
    pub fn into_members(self) -> Option<Map> {
        match self {
            Value::Object(map) => Some(map),
            other => other.into_array(),
        }
    }

    /// The items of an array whatever its keys are. PHP's `array_values`.
    pub fn into_items(self) -> Vec<Value> {
        match self {
            Value::List(items) => items,
            Value::Map(map) => map.into_iter().map(|(_, value)| value).collect(),
            _ => Vec::new(),
        }
    }

    /// What PHP has under a key of an array, a list's keys being its places.
    pub fn member(&self, key: &str) -> Option<&Value> {
        match self {
            Value::Map(map) => map.raw(key),
            Value::List(items) => items.iter().enumerate().find(|(index, _)| php::is_index(key, *index)).map(|(_, item)| item),
            _ => None,
        }
    }

    pub fn items(&self) -> Box<dyn Iterator<Item = &Value> + '_> {
        match self {
            Value::List(items) => Box::new(items.iter()),
            Value::Map(map) => Box::new(map.values()),
            _ => Box::new(std::iter::empty()),
        }
    }

    pub fn items_mut(&mut self) -> Box<dyn Iterator<Item = &mut Value> + '_> {
        match self {
            Value::List(items) => Box::new(items.iter_mut()),
            Value::Map(map) => Box::new(map.values_mut()),
            _ => Box::new(std::iter::empty()),
        }
    }

    pub fn len(&self) -> usize {
        match self {
            Value::List(items) => items.len(),
            Value::Map(map) | Value::Object(map) => map.len(),
            _ => 0,
        }
    }

    /// About how long it is as JSON with no space in it.
    pub fn bytes(&self) -> usize {
        2 + match self {
            Value::Text(text) => text.len(),
            Value::List(items) => items.iter().map(|item| 1 + item.bytes()).sum(),
            Value::Map(map) | Value::Object(map) => map.iter().map(|(key, value)| 4 + key.len() + value.bytes()).sum::<usize>(),
            _ => 2,
        }
    }

    pub fn is_empty(&self) -> bool {
        self.len() == 0
    }

    /// Whether the value is an array holding exactly this one member of text.
    pub fn is_only(&self, key: &str, text: &str) -> bool {
        self.as_map().is_some_and(|map| map.len() == 1 && map.text(key) == Some(text))
    }

    /// What JSON calls an object. Once a value is written the difference between `Map` and `Object` is gone.
    pub fn json_object(&self) -> Option<&Map> {
        match self {
            Value::Map(map) | Value::Object(map) => Some(map),
            _ => None,
        }
    }
}

/// A list's items as the members PHP has them under.
pub fn numbered(items: Vec<Value>) -> Map {
    items.into_iter().enumerate().map(|(index, item)| (index.to_string(), item)).collect()
}

impl From<Map> for Value {
    fn from(map: Map) -> Self {
        if map.is_list_like() { Value::List(map.into_iter().map(|(_, value)| value).collect()) } else { Value::Map(map) }
    }
}

impl From<Vec<Value>> for Value {
    fn from(items: Vec<Value>) -> Self {
        Value::List(items)
    }
}

impl From<&str> for Value {
    fn from(text: &str) -> Self {
        Value::Text(text.to_owned())
    }
}

impl From<String> for Value {
    fn from(text: String) -> Self {
        Value::Text(text)
    }
}

impl From<bool> for Value {
    fn from(value: bool) -> Self {
        Value::Bool(value)
    }
}
