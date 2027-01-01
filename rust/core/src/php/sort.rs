//! PHP's sort.

#![expect(clippy::indexing_slicing, reason = "a copy of PHP's own, whose places are all inside the list")]

use std::cmp::Ordering;

/// Sorts as PHP does, by the same comparisons in the same turn. Any stable sort gives the same answer where the
/// order is a real one; [`super::compare_text`] is not, and there the answer depends on which pairs are asked about.
/// This follows `Zend/zend_sort.c`: insertion up to 16 items, quicksort above. PHP makes it stable by asking
/// where two items stood when they tie.
pub fn sort_by<T>(items: Vec<T>, compare: impl Fn(&T, &T) -> Ordering) -> Vec<T> {
    let after = |a: usize, b: usize| compare(&items[a], &items[b]).then(a.cmp(&b)) == Ordering::Greater;
    let mut places: Vec<usize> = (0..items.len()).collect();
    sort(&mut places, &after);

    let mut items: Vec<Option<T>> = items.into_iter().map(Some).collect();
    places.into_iter().filter_map(|place| items[place].take()).collect()
}

fn sort(mut v: &mut [usize], after: &impl Fn(usize, usize) -> bool) {
    while v.len() > 16 {
        let (last, middle) = (v.len() - 1, v.len() / 2);
        if v.len() >= 1024 {
            let step = middle / 2;
            sort_these(v, &[0, step, middle, middle + step, last], after);
        } else {
            sort_these(v, &[0, middle, last], after);
        }
        v.swap(1, middle);
        let pivot = 1;
        let (mut i, mut j) = (2, last);
        'partition: loop {
            while after(v[pivot], v[i]) {
                i += 1;
                if i == j {
                    break 'partition;
                }
            }
            j -= 1;
            if j == i {
                break;
            }
            while after(v[j], v[pivot]) {
                j -= 1;
                if j == i {
                    break 'partition;
                }
            }
            v.swap(i, j);
            i += 1;
            if i == j {
                break;
            }
        }
        v.swap(pivot, i - 1);
        // The pivot is in its place; the shorter side is sorted first and the longer one next time round.
        let (left, right) = v.split_at_mut(i);
        let left = &mut left[..i - 1];
        if left.len() < right.len() {
            sort(left, after);
            v = right;
        } else {
            sort(right, after);
            v = left;
        }
    }
    insertion_sort(v, after);
}

fn insertion_sort(v: &mut [usize], after: &impl Fn(usize, usize) -> bool) {
    match v.len() {
        0 | 1 => {}
        2 => sort_these(v, &[0, 1], after),
        3 => sort_these(v, &[0, 1, 2], after),
        4 => sort_these(v, &[0, 1, 2, 3], after),
        5 => sort_these(v, &[0, 1, 2, 3, 4], after),
        _ => {
            for i in 1..v.len() {
                if !after(v[i - 1], v[i]) {
                    continue;
                }
                let place = if i < 6 { place_by_one(v, i, after) } else { place_by_two(v, i, after) };
                v[place..=i].rotate_right(1);
            }
        }
    }
}

/// Looks back one item at a time for the place of item `i`.
fn place_by_one(v: &[usize], i: usize, after: &impl Fn(usize, usize) -> bool) -> usize {
    let mut j = i - 1;
    while j != 0 {
        j -= 1;
        if !after(v[j], v[i]) {
            return j + 1;
        }
    }
    j
}

/// Looks back two items at a time, then asks about the one it stepped over.
fn place_by_two(v: &[usize], i: usize, after: &impl Fn(usize, usize) -> bool) -> usize {
    let mut j = i - 1;
    loop {
        j -= 2;
        if !after(v[j], v[i]) {
            j += 1;
            return if after(v[j], v[i]) { j } else { j + 1 };
        }
        if j == 0 {
            return 0;
        }
        if j == 1 {
            return if after(v[i], v[0]) { 1 } else { 0 };
        }
    }
}

/// Sorts two to five items at the places given: three of them, then each one more let in from the end.
fn sort_these(v: &mut [usize], at: &[usize], after: &impl Fn(usize, usize) -> bool) {
    if let [a, b] = *at {
        if after(v[a], v[b]) {
            v.swap(a, b);
        }
        return;
    }
    let (a, b, c) = (at[0], at[1], at[2]);
    if !after(v[a], v[b]) {
        if after(v[b], v[c]) {
            v.swap(b, c);
            if after(v[a], v[b]) {
                v.swap(a, b);
            }
        }
    } else if !after(v[c], v[b]) {
        v.swap(a, c);
    } else {
        v.swap(a, b);
        if after(v[b], v[c]) {
            v.swap(b, c);
        }
    }
    for next in 3..at.len() {
        for pair in (1..=next).rev() {
            if !after(v[at[pair - 1]], v[at[pair]]) {
                break;
            }
            v.swap(at[pair - 1], at[pair]);
        }
    }
}

#[cfg(test)]
mod tests {
    use super::sort_by;

    #[test]
    fn sorts_and_keeps_ties_in_their_order() {
        for size in [0, 1, 2, 3, 4, 5, 6, 7, 16, 17, 40, 1023, 1024, 3000] {
            let items: Vec<(usize, usize)> = (0..size).map(|i| (i * 7919 % 101, i)).collect();
            let mut expected = items.clone();
            expected.sort();
            assert_eq!(sort_by(items, |a, b| a.0.cmp(&b.0)), expected, "{size} items");
        }
    }
}
