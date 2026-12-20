# /blogy-ship - applying review findings (steps 4, 6 and 9)

Read before launching step 4 and again before step 9. The scopes are in `.claude/ship/review-scopes.md`.

If any scope returned **CHANGES REQUESTED**, the findings of all scopes go verbatim into **one** `coder` run
(fixes conflict, so `coder` must see them together). Put `porto`, `polymorphism` and `data-shape` findings first:
a move, a rename or a new class shifts what the others point at.

**Who re-runs is decided by what the fix changed** (read the fix's `git diff`, not the agent's report):
- **Executable code was touched** -> re-run the union of: `reviewer` (always); every scope that returned
  CHANGES REQUESTED this round; every scope whose skip rule the fix's own diff now enters (`security` for any change to input handling, output, config or Docker files); `commentator` for any
  comment or docblock, and always after a `data-shape` or `porto` fix (a moved class or new shape makes
  neighbouring comments false).
- **Only comments were touched** -> only `commentator` (and `doc-length` when a text file grew).
- A scope that approved and whose area the fix does not enter is **not** re-run. When unsure, it re-runs.

**Scope the re-run to the fix:** give each repeat run (1) the files changed this round and (2) its own previous
findings, so it checks they are closed instead of searching the approved code afresh.

**Limiter:** 2-3 rounds. If the third round only brings new trifles in places nobody changed, stop: close the
blockers and list the rest as leftovers in the report.

**Step 9 (the second, short `commentator` pass)** covers only what appeared after the last owner round: tests from
`tester`, code rewritten in steps 7-8. Findings in test files go to `tester`, in `src/` to `coder` ("comments only, do
not touch logic"). If a fix changed an executable line, that part goes back to a scoped review.

**Owner fix rounds (step 6)** use the same rules, but the re-run input is the owner's findings plus this round's
changed files; scopes the fix does not enter are not launched at all.
