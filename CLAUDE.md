# Blogy

A small blog in plain PHP 8.6, MySQL 9.7 LTS (PDO) and Smarty 5. No framework. Categories, articles, a home page
with the latest articles per category, a category page with sorting and pagination, an article page with
a view counter and similar articles, a dev query panel, a seeder, SCSS (BEM), Docker.

## How work is done here

Every change goes through `/blogy-ship <task>` (`.claude/commands/blogy-ship.md`): plan, a human gate, code,
parallel review by narrow agents, the owner's manual review loop, then tests, a manual pass, final gates. Agents live in `.claude/agents/`, the
rules they enforce in `.claude/rules/`. Open the rules file for the area you touch before writing code.

| Rules file | Topic |
|---|---|
| `.claude/rules/project.md` | stack limits, routes, call chain, SQL budget, Docker |
| `.claude/rules/php-style.md` | formatting, naming, class structure, DTOs |
| `.claude/rules/comments.md` | comments and docblocks |
| `.claude/rules/frontend.md` | Smarty templates, SCSS, BEM |

## Short checklist

- `declare(strict_types=1)`, PSR-4 `App\` -> `src/`; the only runtime dependency is `smarty/smarty`.
- Path parameters are allowed (a category is `/category/{slug}`; an article stays `/article?id=N` for now); the rest goes in the query string. All pages are GET.
- Chain: `Controller::__invoke -> Action::run -> [Task::run ->] Repository`; console: `bin/console.php -> CommandRunner -> src/Command/...Command::run(Input) -> Action::run -> [Task::run ->] Repository`. A Task is optional: only for a step an Action cannot hold alone. All SQL in repositories; blog repositories go through `Database`, the Ship migrate and scheduler tooling stays on PDO.
- A known field set is a DTO or Entity, never an array or `stdClass`.
- Early return, no flag parameters, only positive names and conditions, booleans read as questions.
- Comments only for a why the code cannot say. English everywhere. ASCII punctuation.
- Only `App\Ship\Container`, in entries, `App\Ship\ContainerFactory` and tests only; no `app()` helper, no container inside `src/`.
- Never commit, stage, branch or push from an agent. The owner commits by hand, one commit per milestone.
