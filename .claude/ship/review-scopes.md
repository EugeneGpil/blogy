# /blogy-ship - the review scopes and when each is skipped

Part of `/blogy-ship`. Read before step 4. What to do with the findings is in `.claude/ship/review.md`.

## The scopes

- `reviewer` - rules, bugs, security, coverage. Not the zones below.
- `data-shape` - arrays/`stdClass` where a DTO belongs, request parsing below the controller, encoding in the chain.
- `porto` - the chain `Controller (or console Command) -> Action -> [Task ->] Repository`, one `Action` per entry point, a Task is optional and a leaf,
  one public method per link, SQL only in repositories, constructor injection, placement and suffixes.
- `query-cost` - indexes, growth at millions of rows, query budget per page, N+1, schema changes.
- `security` - injection (SQL, XSS, PHP code, shell, header, template), traversal, redirects, information
  disclosure, secrets, nginx/Docker/Composer exposure.
- `naming` - non-positive names and negated flag conditions, bool names, role-free names, interface names, bare state literals.
- `flag-parameter` - bool/mode parameters that switch behaviour, and literals at call sites.
- `early-return` - the main path wrapped in an `if`, `else` after a leave, nested guards.
- `polymorphism` - `instanceof`/`method_exists`/`match` over our own types or kinds, dead fallbacks.
- `bem` - Smarty templates and SCSS against `.claude/rules/frontend.md`.
- `doc-length` - prose files over 200 lines (always the whole `.claude/`, `CLAUDE.md`, `README.md`).
- `commentator` - only comments and docblocks, and English for everything a developer reads.

## When a scope is skipped

`porto` - unless the diff touches a controller, Action, Task, repository, `public/index.php` or router, or adds a `new`
or constructor parameter. `data-shape` - unless it changes a signature, a return type, an array shape, a DTO,
`Request`, or adds a class. `query-cost` and `security` triage themselves (one-line APPROVE off their surface) and are never
skipped. `naming` - unless the diff adds or renames an identifier. `flag-parameter` - unless it adds or changes a
signature or a call. `early-return` - unless it changes a function body. `polymorphism` - unless it adds a type
check, a `match`/`switch` over kinds, or a reflection test. `bem` - unless it touches `templates/`,
`assets/scss/` or PHP that changes what a template prints. `doc-length` and `commentator` and `reviewer` are
**never skipped**.

Any doubt, an empty or unreadable diff, or a change over about 300 lines: RUN. Do not argue with a SKIP; list
the SKIP lines in the report.

## Where `query-cost` findings go

`query-cost` judges queries as if the tables held millions of rows, so it raises problems nothing local shows.

- `INDEX`, `REWRITE`, `LOOP`, `ATOMIC`, `TXN` and a `BOUND` that changes nothing the visitor sees go to
  `coder` (CHANGES REQUESTED). The project is new, so a schema or index change is cheap: apply it, do not defer it.
- `ASK` stops the run and goes to the owner with options and a recommendation: a `BOUND` or `REWRITE` that
  changes what the visitor sees or does (keyset pagination instead of page numbers, a capped page number, an
  approximate count), a change that moves the query budget, or a `HOT` option that adds a table.
- `UNMEASURED` is not a blocker: record the reasoning and the SQL in the report. The 1-2 million row measurement
  runs only when `query-cost` says reasoning is not enough or the owner asks, and only with enough free disk.

## Where `security` findings go

- Every exploitable finding (`SQLI`, `XSS`, `CODE-EXEC`, `SSRF`, `TRAVERSAL`, `REDIRECT`, `HEADER`, `DISCLOSURE`,
  `SECRET`, `EXPOSURE`) is a Blocker and goes to `coder` first in the findings round, with the exploit input so a
  test can pin it (`tester` adds a test per exploit: it must fail without the fix).
- `HARDEN` goes to `coder` unless it needs a new header policy or a config choice that changes behaviour (a strict
  CSP that blocks something); that goes to the owner as a question.
- `SUSPECT` is confirmed by the agent with a local read-only `curl`, or reported as a leftover. A `SECRET` found in
  git history stops the run: tell the owner, the history needs rewriting before anything is pushed.
