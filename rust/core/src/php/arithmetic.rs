//! PHP's sums on a whole number and a float.

use crate::value::Value;
use std::cmp::Ordering;

/// A number as PHP holds it. A sum of two whole ones stays whole until it no longer fits in 64 bits.
#[derive(Clone, Copy, Debug)]
pub enum Number {
    Int(i64),
    Float(f64),
}

impl Number {
    pub fn of(value: &Value) -> Option<Self> {
        match value {
            Value::Int(number) => Some(Number::Int(*number)),
            Value::Float(number) => Some(Number::Float(*number)),
            _ => None,
        }
    }

    pub fn as_float(self) -> f64 {
        match self {
            Number::Int(number) => number as f64,
            Number::Float(number) => number,
        }
    }

    pub fn is_finite(self) -> bool {
        self.as_float().is_finite()
    }

    pub fn plus(self, other: Number) -> Number {
        self.sum(other, i64::checked_add, |a, b| a + b)
    }

    pub fn minus(self, other: Number) -> Number {
        self.sum(other, i64::checked_sub, |a, b| a - b)
    }

    /// Two whole numbers make a whole one where nothing is left over.
    pub fn divided_by(self, other: Number) -> Number {
        self.sum(other, |a, b| if a.checked_rem(b) == Some(0) { a.checked_div(b) } else { None }, |a, b| a / b)
    }

    fn sum(self, other: Number, whole: fn(i64, i64) -> Option<i64>, float: fn(f64, f64) -> f64) -> Number {
        if let (Number::Int(a), Number::Int(b)) = (self, other)
            && let Some(sum) = whole(a, b)
        {
            return Number::Int(sum);
        }
        Number::Float(float(self.as_float(), other.as_float()))
    }
}

impl PartialEq for Number {
    fn eq(&self, other: &Self) -> bool {
        self.partial_cmp(other) == Some(Ordering::Equal)
    }
}

impl PartialOrd for Number {
    fn partial_cmp(&self, other: &Self) -> Option<Ordering> {
        match (self, other) {
            (Number::Int(a), Number::Int(b)) => Some(a.cmp(b)),
            _ => self.as_float().partial_cmp(&other.as_float()),
        }
    }
}

impl From<Number> for Value {
    fn from(number: Number) -> Self {
        match number {
            Number::Int(number) => Value::Int(number),
            Number::Float(number) => Value::Float(number),
        }
    }
}
