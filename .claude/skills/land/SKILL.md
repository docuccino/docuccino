---
name: land
description: Opens, stacks, updates and merges pull requests in this repository.
disable-model-invocation: true
argument-hint: "[branch or pull request numbers]"
---

# Landing a change

Only what the `check` skill has proved gets this far. If something there was not run, say so and stop.

**Permission.** Being asked to open pull requests is not being asked to merge them. Merge what the user said may be merged, under the conditions they gave, and check each condition again just before. Never merge the release pull request, tag or publish unless asked for that by name.

## Open

1. `php tools/pr-title-lint.php --title=… --body=…` for each. The title is the changelog entry.
2. The body is for somebody who uses the package: what changes for them, or that the published document does not, and who is affected. Leave out how the work went, and never name a private application or its numbers.
3. More than one: base each on the one below, then `gh stack link <numbers, bottom first>`.

## Update

`main` only takes a branch that is up to date with it, so what is still open has to move after each merge.

1. In a worktree: `git rebase --onto origin/main <old base>`.
2. `git diff <old tip> HEAD` is empty, or exactly what landed in between.
3. Push a stack in one go: `git push --atomic --force-with-lease=<branch>:<old tip> … origin <branch> …`.

## Red checks

- **"CI gate" failed and every job is `cancelled`**: pushing a stack starts two runs for a pull request and cancels one. Wait for the other.
- **Coverage gate `STALE`**: coverage moved past its record, no test failed. The `check` skill says what to do.
- **Anything else is real.** Read the log. Don't start it again to see whether it goes away.

## Merge

1. Every check is green on the commit that was tested: compare the head commit, not only the colour.
2. One: `gh pr merge <n> --squash`. A stack: `gh stack merge <top number> --yes --squash`, never one at a time from the bottom.
3. Fetch: `git diff <tested commit> origin/main` is empty.
4. Say what was merged and what was not.
