# Project rules: stack, routes, chain, SQL

## Stack (hard limits)

- PHP 8.6, `declare(strict_types=1)` in every file, PSR-12, PSR-4 `App\` -> `src/`.
- Runtime `require`: **only `smarty/smarty`** (plus `php` and `ext-*`). Dev tools go in `require-dev`
  (Faker, PHPUnit, PHPStan, a formatter). No framework, ORM, query builder, router package, DI container or
  validation library. No Redis, no cache layer, no extra services: nginx + php-fpm + mysql only.
- MySQL 9.7 LTS through PDO: `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES = false`, charset `utf8mb4`.
- Images for the seeder: PHP GD, drawn locally. Styles: SCSS compiled with Dart Sass by the `node` tool container through `make css`.
- JS: none, or very little. Sorting and pagination are plain links.
- Modern PHP (enums, readonly classes, property hooks, asymmetric visibility, the pipe operator) only where it
  makes the code simpler. The author must be able to explain every line.

## Routes

All pages are GET; parameters are in the query string, never in the path (`/category?id=3`).

| Page | URL | Parameters |
|---|---|---|
| Home | `/` | none |
| Category | `/category` | `id` (int > 0, required), `sort` (`date`\|`views`, default `date`), `page` (int >= 1, default 1) |
| Article | `/article` | `id` (int > 0, required) |

Unknown path -> 404. Bad or missing `id`, or a missing record -> 404. `sort` outside the whitelist -> default.
`page` < 1 or not a number -> 1; past the last page -> 404. Methods other than GET -> 405.
404 and 500 use the same layout; 500 shows no stack trace unless `APP_DEBUG=1`.

## The call chain

```
public/index.php -> Router -> Controller::__invoke -> Action::run -> [Task::run ->] Repository -> Database (PDO)
                                                                   \-> View (Smarty) renders what the Action returned
```

- **Controller** - one class per route, one public method `__invoke()`. It builds a typed query DTO from
  `Request` (validation lives in `Request` typed getters), calls exactly **one** Action, passes the result to
  the view. No SQL, no HTML building, no superglobals, no second call next to the Action.
- **Action** - one use case (`ShowHomeAction`, `ShowCategoryAction`, `ShowArticleAction`), one public method
  `run()`. It calls repositories (directly, or through a Task) and assembles the page data object. It never
  touches PDO.
- **Task** - optional. Add one only when a step has logic of its own or two Actions need it (`FindSimilarArticlesTask`
  that ranks and trims). Otherwise the Action calls the repository itself. One public method `run()`. A Task
  is the leaf: it calls a Repository, never another Task or an Action. The chain is never deeper than
  Controller -> Action -> Task. Helpers a Task needs are plain classes with a domain verb, never `run()`.
- **Repository** - holds all SQL for one table family and runs it only through `Database`. Returns Entities.
- **Entity / DTO** - `readonly` value objects. A known field set never travels as an array or `stdClass`.
- Collaborators come through the constructor (`private readonly`). A service is never built with `new` or a
  static call inside a method; a data object is built with `new`. No globals, no static state, no locator.
- A Task never calls another Task. Logic two Tasks share goes into a plain class both call, or the Action calls both.

## SQL

- Every statement is prepared with bound parameters. `ORDER BY` comes from the `ArticleSort` enum whitelist,
  never from input. `LIMIT`/`OFFSET` bind as ints.
- **Query budget** per page, checked in the dev panel (the single source; agents link here, never repeat it).
  No N+1, no query in a loop.

  | Page | Queries |
  |---|---|
  | Home | 1 |
  | Category | 3 |
  | Article | 4 |

- Every `WHERE`, `JOIN` and `ORDER BY` is served by an index in `database/schema.sql`.
- `views` changes only through `UPDATE articles SET views = views + 1 WHERE id = ?`.
- Home page: one `ROW_NUMBER() OVER (PARTITION BY c.id ORDER BY a.published_at DESC, a.id DESC)` query, grouped
  in PHP. Ties always break on `id`.
- Seeder: one transaction, statements prepared once and reused, fixed `mt_srand` seed.
- Schema: InnoDB, utf8mb4, foreign keys `ON DELETE CASCADE`, `CREATE TABLE IF NOT EXISTS` in the migrate script.

## Dev query panel

`Database` is the only entry for SQL and logs every query (sql, params, ms, rows, caller) into `QueryLog`,
which is a null object when `APP_DEBUG=0`. The panel (`debug-bar`) is rendered only when `APP_DEBUG=1`; slow
(> 10 ms) and duplicate queries are highlighted. All panel output is escaped.

## Docker and delivery

`make up` (`docker compose up -d --build`), then `make composer`, `make css` and `make migrate`, must give a working site with no manual SQL: nginx (host port from `.env`, root `public/`),
php-fpm (8.6, `pdo_mysql`, `gd`, Composer, a `node` tool container, run by `make css`, that builds the CSS), mysql 9.7 with a healthcheck.
Credentials, the published port (`APP_PORT`) and the base URL (`APP_URL`, for example `http://blogy.lc`) come
from `.env`, never committed; `.env.example` ships `APP_DEBUG=1`. No document, agent or test hardcodes a port: read `APP_URL`.
