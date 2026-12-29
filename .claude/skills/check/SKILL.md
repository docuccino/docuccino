---
name: check
description: Proves a finished change in this repository with the full checks, an old-against-new comparison, a speed measurement and independent reviews. Use when code is ready, before pushing or opening a pull request, and after applying review findings.
---

# Checking a change

Commit first, then keep the tree still: a result only counts for the tree it ran on.

Say what the change claims before proving it. Either *the published document does not change*, diagnostics included, or *exactly this changes*, with the input, today's output and the right one. A correction that turned up during a refactor is neither: it ships first, as its own `fix`.

## 1. Run the checks

| Run | When |
|---|---|
| `composer check` | always |
| `composer check -- coverage` | a few hundred statements of tested source were added or removed |
| `composer compare -- <base>` | anything under `php/*/src` |
| `composer compare:generated -- <base> --seed=N` | anything that decides what an operation publishes: at least five seeds |

`<base>` is a checkout of what the change was cut from, with its own `composer install`. Run long ones in the background. `composer check` queues with other checkouts on the machine; don't start whole suites beside it.

Read the results for what they are:

- **A skipped fixture group is not a pass.** Say it was skipped.
- **Golden files that didn't move prove only what they cover.** Ask which one should have moved. `compare:generated` has found, on its first seed, a defect that the whole suite and two reviewers missed, so never let a review stand in for it.
- **Coverage that rises can fail CI too**, when it passes the figure recorded in `tools/coverage-floors.php` by more than ten statements. Record CI's figures in the commit that crosses the line.
- **"Too noisy to tell" is not "no slower".** Measure again on a quiet machine, with a document large enough to show the cost: a small one has hidden a 7% slowdown.

## 2. Have it reviewed

Start both reviewers at the same time, on models other than the one that wrote the change:

- `review-correctness`: give it the repository path, the base and head commits, and what the change claims.
- `review-simplicity`: it can only read, so write the diff to a file first and give it that path.

Tell them what to doubt, not what you concluded. For a change to what a protected operation publishes, or to anything that reads input from outside, ask `review-correctness` to attack that first.

## 3. Deal with the findings

- Reproduce a finding before fixing it, then add a test that fails without the fix.
- Decline a finding only with a reason, and write the reason down.
- After a fix, run step 1 again on the final tree and have the same reviewer look at what changed.

## Finished means

Report each of these with its result, and anything that was not run:

- all parts of `composer check`, and which were skipped
- output: identical, or exactly the change that was meant
- speed: no slower, with the two figures
- both reviews: what was found, fixed and declined
