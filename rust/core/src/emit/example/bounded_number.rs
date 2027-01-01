//! The number nearest to zero that a schema's bounds let through.

use crate::map::Map;
use crate::php::Number;
use crate::value::Value;

struct Range {
    low: Option<Number>,
    low_open: bool,
    high: Option<Number>,
    high_open: bool,
}

/// Nothing where no number fits the bounds, or none was found that does.
pub fn nearest_to_zero(schema: &Map, whole: bool) -> Option<Value> {
    let step = bound(schema, "multipleOf");
    let range = range(schema, whole)?;
    if step.is_some_and(|step| !step.is_finite()) {
        return None;
    }

    let mut value = Number::Int(0);
    let mut from_above = false;
    if let Some(low) = range.low.filter(|low| value < *low) {
        value = low;
    }
    if let Some(high) = range.high.filter(|high| value > *high) {
        value = high;
        from_above = true;
    }
    if let Some(low) = range.low.filter(|low| range.low_open && value <= *low) {
        value = step_off(low, range.high, range.high_open, true);
        from_above = false;
    }
    if let Some(high) = range.high.filter(|high| range.high_open && value >= *high) {
        value = step_off(high, range.low, range.low_open, false);
        from_above = true;
    }

    let fits = candidates(value, step, from_above).into_iter().find(|candidate| admits(*candidate, &range, step, whole));
    fits.map(|number| shortest(number).into())
}

fn candidates(value: Number, step: Option<Number>, from_above: bool) -> Vec<Number> {
    let Some(step) = step.filter(|step| *step > Number::Int(0)) else { return vec![value] };
    let steps = value.divided_by(step).as_float();
    let [up, down] = [steps.ceil(), steps.floor()].map(|steps| Number::Float(steps * step.as_float()));
    if from_above { vec![down, up] } else { vec![up, down] }
}

/// One past a bound that is not itself allowed, or half way to the other bound where that is nearer.
fn step_off(bound: Number, other: Option<Number>, other_open: bool, up: bool) -> Number {
    let stepped = bound.plus(Number::Int(if up { 1 } else { -1 }));
    let Some(other) = other else { return stepped };
    let past = if up { stepped > other } else { stepped < other };
    if past || (other_open && stepped == other) {
        return bound.plus(other.minus(bound).divided_by(Number::Int(2)));
    }
    stepped
}

fn admits(value: Number, range: &Range, step: Option<Number>, whole: bool) -> bool {
    let above = range.low.is_none_or(|low| value > low || (!range.low_open && value == low));
    let below = range.high.is_none_or(|high| value < high || (!range.high_open && value == high));
    let steps = step.filter(|step| *step > Number::Int(0)).map(|step| value.divided_by(step).as_float());
    value.is_finite() && above && below && steps.is_none_or(|steps| steps == steps.floor()) && (!whole || as_whole(value).is_some())
}

fn shortest(value: Number) -> Number {
    as_whole(value).map_or(value, Number::Int)
}

fn as_whole(value: Number) -> Option<i64> {
    match value {
        Number::Int(number) => Some(number),
        Number::Float(number) => (number == number.floor() && number.abs() < i64::MAX as f64).then_some(number as i64),
    }
}

fn range(schema: &Map, whole: bool) -> Option<Range> {
    let bounds = ["minimum", "maximum", "exclusiveMinimum", "exclusiveMaximum"].map(|name| bound(schema, name));
    if bounds.iter().flatten().any(|bound| !bound.is_finite()) {
        return None;
    }
    let [low, high, above, below] = bounds;
    if whole {
        let [low, high, above, below] = bounds.map(|bound| bound.map(Number::as_float));
        let low = [low, above.map(|above| above.floor() + 1.0)].into_iter().flatten().reduce(f64::max);
        let high = [high, below.map(|below| below.ceil() - 1.0)].into_iter().flatten().reduce(f64::min);
        let [low, high] = [low.map(f64::ceil), high.map(f64::floor)].map(|bound| bound.map(Number::Float));
        return Some(Range { low, low_open: false, high, high_open: false });
    }
    let low_open = above.is_some_and(|above| low.is_none_or(|low| above >= low));
    let high_open = below.is_some_and(|below| high.is_none_or(|high| below <= high));
    Some(Range { low: if low_open { above } else { low }, low_open, high: if high_open { below } else { high }, high_open })
}

fn bound(schema: &Map, name: &str) -> Option<Number> {
    schema.raw(name).and_then(Number::of)
}

#[cfg(test)]
mod tests {
    use super::nearest_to_zero;
    use crate::json;
    use crate::value::Value;

    #[test]
    fn finds_the_nearest_number_that_fits() {
        for (schema, whole, number) in [
            (r#"{"minimum":5}"#, true, "5"),
            (r#"{"maximum":-2.5}"#, true, "-3"),
            (r#"{"exclusiveMinimum":0}"#, false, "1"),
            (r#"{"exclusiveMinimum":0,"exclusiveMaximum":1}"#, false, "0.5"),
            (r#"{"exclusiveMinimum":0,"exclusiveMaximum":1}"#, true, ""),
            (r#"{"minimum":7,"multipleOf":5}"#, true, "10"),
            (r#"{"maximum":-7,"multipleOf":5}"#, true, "-10"),
            (r#"{"minimum":1,"maximum":4,"multipleOf":5}"#, true, ""),
            (r#"{"minimum":0.1,"multipleOf":0.25}"#, false, "0.25"),
            (r#"{"multipleOf":-3}"#, false, "0"),
            (r#"{"minimum":1e999}"#, false, ""),
        ] {
            let Ok(Value::Map(map)) = json::read(schema.as_bytes()) else { panic!("{schema}") };
            let found = nearest_to_zero(&map, whole).map(|value| json::write(&value).expect("a number"));
            assert_eq!(found.as_deref().unwrap_or_default().trim_end(), number, "{schema}");
        }
    }
}
