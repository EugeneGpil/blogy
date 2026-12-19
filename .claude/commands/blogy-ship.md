# /blogy-ship - development orchestrator (plan -> **gate** -> code -> review + early manual -> test -> comments -> manual re-check -> gates)

Every change to this project goes through this pipeline. The name is `blogy-ship`, not `ship`: the built-in
`/ship` skill (commit + push + PR) shadows a project command of that name.

**Speed comes from removing waiting, not checks.** Every agent below still runs. Time is won by: asking all
questions once at the gate; scoping review re-runs to what a fix touched; starting `manual-tester` early in
parallel with the review.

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
  that `.claude/ship/review-scopes.md` says RUN + `tester`. Read that file before step 4. `reviewer`,
  `commentator`, `doc-length`, `query-cost` and `security` are never skipped.
- **`manual-tester`** - whenever the change has a page, a URL or a CLI script (`bin/*.php`). Skip it only for a
  change with nothing to run and say why. Details: `.claude/ship/manual.md`.
- **TDD, honest tests.** Code with logic (anything but templates, SCSS, Docker, config) is covered by tests that
  `tester` writes **from the plan's contract in parallel with `coder`, without reading the implementation**. `coder`
  never writes or edits tests. Until PHPUnit exists, the tester lists the tests that should exist and the gate asks
  whether to add it to `require-dev`.
- **`planner` by size:** a genuine one-liner goes straight to `coder`; everything else, `planner` first.
- **Stack discipline:** a task that seems to need a package outside `smarty/smarty` (or a service beyond nginx,
  php-fpm and mysql) is a gate question, never an agent's call.
- **Models:** every agent runs on `sonnet` or `haiku`, never on anything larger. Never pass a bigger `model`
  override when launching an agent, and never set one in an agent's frontmatter.
- **Language:** English everywhere - code, comments, commit messages, prompts, questions, reports.
- Every subagent starts clean. Give it what it needs: `coder` - the plan **and the owner's gate answers
  verbatim**, plus the rule "English, no stray mentions of anything outside the project"; reviewers and
  `tester` pass 1 - the task and the **contract only** (never the diff or code paths of the change); `tester` pass 2 and
  the lenses - the task, the file list and the acceptance checklist; a repeat `coder` - the findings verbatim.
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
2.5. **GATE - the owner approves the plan; the only mandatory stop.** No agent can answer "is this what is
   wanted?", so a human confirms the direction **before** code exists. Show 5-10 lines: what was understood in
   one phrase; the files that change and what is deliberately not done; each planner decision as a question
   with 2-3 options and your recommendation via `AskUserQuestion` (up to 4 per call, most consequential first -
   ask all now); the acceptance checklist. If the decisions section is `none`, show one paragraph and continue
   without waiting. The answers go verbatim into the `coder` prompt.
3. **code + tests, in parallel.** In **one message** launch `coder` (plan + contract + gate answers) and `tester`
   pass 1 (task + contract + `.claude/rules/`, told explicitly: do not read the files this change creates or
   modifies). `coder` implements to the contract and runs the verification commands that exist
   (`composer.json` scripts, `bash .claude/ship/check.sh`); `tester` writes the tests blind. Skip `tester` pass 1 when
   the contract lists no logic (a template or style change). Forward each `AMBIGUOUS` question from `tester` to the
   contract: settle it yourself with the most literal reading and say so in the report, or ask the owner when the
   visitor-visible behaviour changes.
4. **review - scopes in parallel, plus the early manual pass.** Triage with `.claude/ship/review-scopes.md`, then
   in **one message** launch `reviewer`, `commentator`, `doc-length`, `query-cost`, `security` and exactly the other RUN
   lenses, and - when the change has a page or CLI path and `coder` reported its checks green - `manual-tester` for the
   early pass. Each answers APPROVE in one line, or findings with `file:line`. On CHANGES REQUESTED, send **all**
   findings verbatim to **one** `coder` run; who re-runs and the 2-3 round limit are in `.claude/ship/review.md`.
5. **test.** `tester` pass 2: runs the suite, classifies each failure `CODE` / `TEST` / `CONTRACT`, then adds edge
   cases from the requirements. `CODE` -> `coder`, repeat from step 4; `TEST` -> `tester` fixes it; `CONTRACT` ->
   you settle it (or the owner, if a visitor sees the difference), record it as a planner miss, and re-run the
   affected side. Let an early `manual-tester` pass finish first (shared MySQL).
6. **comments - the second, short `commentator` pass** over only what appeared after step 4. Routing:
   `.claude/ship/review.md`, "Step 6".
7. **manual re-check** only if later rounds changed the tested path: `.claude/ship/manual.md`.
8. **Final gate - run it yourself:** `bash .claude/ship/check.sh` (silent, exit 0), and every verification command
   that exists at this stage (`composer validate`, `php -l` on changed files, static analysis, the test suite;
   in the container once Docker exists). Quote the real result; write "not run: <why>" for what could not run.
9. **Report** in plain language: what was done and the files to review (`git status --short`); tests added and
   their real output; which lenses ran and which were skipped (the triage lines), what each found and what was
   fixed (DTOs introduced, chains straightened, queries rewritten, comments cut); what `manual-tester` walked
   (URLs, edge cases, screenshots) and anything not tested; **how to see it** (the exact commands and URL);
   leftovers and risks. Propose the commit message, then stop - the owner commits; never offer to do it.

The fix always goes to the agent whose files they are: `src/`, templates, SCSS, Docker -> `coder`; tests ->
`tester`. Findings go **one step back**, not to the start of the pipeline.
