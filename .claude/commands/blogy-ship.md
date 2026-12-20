# /blogy-ship - development orchestrator (plan -> **gate** -> code -> review -> **owner review loop** -> tests + manual -> gates)

Every change to this project goes through this pipeline. The name is `blogy-ship`, not `ship`: the built-in
`/ship` skill (commit + push + PR) shadows a project command of that name.

**Tokens are saved by ordering, not by dropping checks.** The owner's manual review finds many things, so the
expensive, slow checks (`tester`, `manual-tester`) run **once, after the owner approves**, never per round. Before
that the loop is cheap: `coder` -> scoped review -> the owner. Also: all questions asked once at the gate; every
re-run scoped to what a fix touched.

Take the task through to a finished, tested change by running the agents in `.claude/agents/`: `planner`,
`coder`, `reviewer`, `security`, `data-shape`, `porto`, `query-cost`, `naming`, `flag-parameter`, `early-return`,
`polymorphism`, `bem`, `doc-length`, `commentator`, `tester`, `manual-tester` (each on the model in its own
frontmatter). **You are the orchestrator in the main loop**: subagents cannot call other subagents, so you
coordinate them and pass context through your prompts and the shared working tree.

The task:

$ARGUMENTS

## Rules

- **Never commit, stage, branch or push** - not you, not any agent. The owner reviews and commits by hand. Nothing
  is committed, so a change includes **untracked files**: give every agent the file list from `git status --short`.
- **No worktrees, no isolation:** every agent works in this folder on the current branch.
- **Always:** `coder` + `reviewer` + `commentator` + `doc-length` + `query-cost` + `security` + the other lenses
  that `.claude/ship/review-scopes.md` says RUN; after approval also `tester`. Read that file before step 4. `reviewer`,
  `commentator`, `doc-length`, `query-cost` and `security` are never skipped.
- **`manual-tester`** - whenever the change has a page, a URL or a CLI script (`bin/*.php`), **only after the owner
  approves** (step 8). Skip it only for a change with nothing to run and say why. Details: `.claude/ship/manual.md`.
- **Honest tests.** Code with logic (anything but templates, SCSS, Docker, config) is covered by tests that
  `tester` writes **after the owner's approval, from the plan's contract, and is told not to read the
  implementation in pass 1**. `coder` never writes or edits tests. Until PHPUnit exists, the tester lists the tests
  that should exist and the gate asks whether to add it to `require-dev`.
- **`planner` by size:** a genuine one-liner goes straight to `coder`; everything else, `planner` first.
- **Stack discipline:** a task that seems to need a package outside `smarty/smarty` (or a service beyond nginx,
  php-fpm and mysql) is a gate question, never an agent's call.
- **Models:** every agent runs on `sonnet` or `haiku`, never on anything larger. Never pass a bigger `model`
  override when launching an agent, and never set one in an agent's frontmatter.
- **Language:** English everywhere - code, comments, commit messages, prompts, questions, reports.
- Every subagent starts clean. Give it what it needs: `coder` - the plan **and the owner's gate answers
  verbatim**, plus the rule "English, no stray mentions of anything outside the project"; reviewers and
  `tester` pass 1 - the task and the **contract only** (never the diff or code paths of the change); `tester` pass 2 and
  the lenses - the task, the file list and the acceptance checklist; in an owner fix round the lenses get only the
  files of that round and their own previous findings; a repeat `coder` - the findings verbatim.
- **Stop and ask the owner** mid-run only for what the gate could not foresee: the review loop has not
  converged in 2-3 rounds; a fix would change the schema or a URL; `query-cost` returned `ASK`; `security` found a secret in git history; a bug the change
  merely exposed blocks the path. Phrase it with options and your recommendation, and note in the report what
  the planner missed.
- **Run log:** `<scratchpad>/blogy-ship-<slug>/run.md`, one or two lines per step (who ran, verdict, findings
  applied, real command results, the owner's gate answers verbatim). Write as you go so a shrunk context can
  resume. Delete it on success; keep it and name its path on failure.

## Pipeline

1. **Assess the size.** Trivial -> step 3. Otherwise step 2. Start the run log.
2. **plan.** Launch `planner` with the task and the current tree. It returns files, steps, test plan, risks,
   **decisions for the owner**, what is deliberately not done, and an **acceptance checklist**.
2.5. **GATE - the owner approves the plan.** No agent can answer "is this what is wanted?", so a human confirms
   the direction **before** code exists. Show 5-10 lines: what was understood in one phrase; the files that change
   and what is deliberately not done; each planner decision as a question with 2-3 options and your
   recommendation via `AskUserQuestion` (up to 4 per call, most consequential first - ask all now); the
   acceptance checklist. If the decisions section is `none`, show one paragraph and continue without waiting.
   The answers go verbatim into the `coder` prompt.
3. **code.** Launch `coder` alone (plan + contract + gate answers). It implements to the contract and runs the
   verification commands that exist (the `make` targets: `lint`, `validate`, `stan`, `cs`, `check`). No tests
   yet: do not launch `tester` or `manual-tester`.
4. **review - scopes in parallel.** Triage with `.claude/ship/review-scopes.md`, then in **one message** launch
   `reviewer`, `commentator`, `doc-length`, `query-cost`, `security` and exactly the other RUN lenses. Each answers
   APPROVE in one line, or findings with `file:line`. On CHANGES REQUESTED, send **all** findings verbatim to
   **one** `coder` run; who re-runs and the 2-3 round limit are in `.claude/ship/review.md`.
5. **STOP for the owner's manual review.** Run `make check` yourself, then report briefly: what was done, the files
   (`git status --short`), **how to see it** (exact commands and URL), which lenses ran or were skipped, leftovers
   and risks. Do not run `tester` or `manual-tester`. Wait. The owner answers with fixes, or with approval.
6. **owner fix round (repeat as many times as needed).** The owner's findings go **verbatim** into the run log.
   - `planner` runs again **only** when the fixes change the contract, add a class or a chain link, or touch a
     schema or a URL; give it the findings and the existing plan, ask for a delta. Otherwise skip it.
   - One `coder` run gets all the findings (and the delta plan, if any).
   - Re-review scoped to the fix, per `.claude/ship/review.md`: only the files of this round, only the lenses the
     fix's own diff enters, each given its previous findings. `reviewer` always runs.
   - Run `make check`, report in a few lines what changed, and stop again (step 5).
7. **After the owner's approval only** (any clear "approved", "ok, ship it"): launch `tester` pass 1 (task +
   contract + `.claude/rules/`, told not to read the files of this change); skip it when the contract lists no
   logic. Then `tester` pass 2: runs the suite, classifies each failure `CODE` / `TEST` / `CONTRACT`, then adds
   edge cases. `CODE` -> `coder` -> scoped review per step 6, then `tester` again; `TEST` -> `tester` fixes it;
   `CONTRACT` -> you settle it (the owner, if a visitor sees the difference) and record it as a planner miss.
   Forward each `AMBIGUOUS` question from `tester` the same way. A fix that changes what the owner approved
   goes back to step 5.
8. **manual-tester** (when the change has a page, URL or CLI path), after `tester` has finished (shared MySQL):
   `.claude/ship/manual.md`. A bug it finds -> `coder` -> scoped review -> `tester` re-run on the touched
   area -> `manual-tester` re-checks that finding only.
9. **comments - short `commentator` pass** over what appeared after step 4 (tests from `tester`, code rewritten
   in step 7-8). Routing: `.claude/ship/review.md`, "Step 9".
10. **Final gate - run it yourself, through the Makefile only:** `make check` (silent, exit 0), and every target
   that exists at this stage (`make lint`, `make validate`, `make stan`, `make cs`, `make test`; the PHP ones need
   the stack up). Quote the real result; write "not run: <why>" for what could not run.
11. **Report** in plain language: what was done and the files to review (`git status --short`); owner rounds and
    what each changed; tests added and their real output; which lenses ran and which were skipped; what
    `manual-tester` walked (URLs, edge cases, screenshots) and anything not tested; leftovers and risks. Propose
    the commit message, then stop - the owner commits; never offer to do it.

The fix always goes to the agent whose files they are: `src/`, templates, SCSS, Docker -> `coder`; tests ->
`tester`. Findings go **one step back**, not to the start of the pipeline.
