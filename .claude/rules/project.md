# Project rules: stack, routes, chain, SQL

## Stack (hard limits)

- PHP 8.6, `declare(strict_types=1)` in every file, PSR-12, PSR-4 `App\` -> `src/`.
- Runtime `require`: **only `smarty/smarty`** (plus `php` and `ext-*`). Dev tools go in `require-dev`
  (Faker, PHPUnit, PHPStan, a formatter). No framework, ORM, query builder, router package or
  validation library; the only container is the tiny own `App\Ship\Container`, used in entry scripts
  (`bin/console.php`, `public/index.php`), `App\Ship\ContainerFactory` and tests only. No Redis, no cache layer, no extra services: nginx + php-fpm + mysql, plus one scheduler
  container (the php image looping `bin/console.php schedule:run`).
- MySQL 9.7 LTS through PDO: `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES = false`, charset `utf8mb4`.
- Images for the seeder: PHP GD, drawn locally. Styles: SCSS compiled with Dart Sass by the `node` tool container through `make css`.
- JS: none, or very little. Sorting and pagination are plain links.
- Modern PHP (enums, readonly classes, property hooks, asymmetric visibility, the pipe operator) only where it
  makes the code simpler. The author must be able to explain every line.

## Routes

All pages are GET. A route is an exact path or a prefix ending in `/{slug}` in `config/routes.php`; the Router validates the one segment and hands it on, and controllers read it through `Request::getRequiredSlug()` (throws `NotFoundException` when missing). Other parameters are in the query string (`/category/travel?page=2`).

| Page | URL | Parameters |
|---|---|---|
| Home | `/` | none |
| Category | `/category/{slug}` | path `slug` (required, lower case a-z0-9 and single hyphens, <= 100 chars), query `sort` (`date`\|`views`, default `date`), `order` (`asc`\|`desc`, default `desc`, anything else -> `desc`), `page` (int >= 1, default 1) |
| Article | `/article/{slug}` | path `slug` (required, same rule as the category slug) |

`/robots.txt` and `/sitemap*.xml` are static files in `public/`, served by nginx (a missing one is a 404 from nginx, never PHP). `sitemap:generate` writes them (daily via `config/schedule.php`; `make sitemap` or `make console sitemap:generate` runs it now). Files hold at most 49,000 URLs: `sitemap.xml` (the index), `sitemap-categories-N.xml` (home URL first), `sitemap-articles-N.xml` (id ranges of 49,000, empty ranges skipped). The command needs `APP_URL` and exits 1 without it. SEO tags come from `SeoMeta` on every page (`App\Seo\SeoMetaBuilder`); `APP_URL` is required and its absence is a 500. Non-default category sorts are `noindex,follow` with the default-order canonical.

Page URLs are built only by `App\Ship\Http\UrlGenerator`; templates reach it through the `home_url`, `article_url` and `category_url` functions registered in `View`, never a hardcoded href.

Unknown path -> 404. A slug failing the Router pattern or a missing record -> 404; `/category`, `/category/`, `/article`, `/article/` and `/article?id=3` -> 404. A HEAD request does not count a view. `sort` outside the whitelist -> default.
`page` < 1 or not a number -> 1; past the last page -> the last page. Methods other than GET and HEAD -> 405 (HEAD is served like GET).
A missing record is a `NotFoundException` (`App\Ship\Http`), thrown by `findBySlugOrFail` in the repositories and by the Router for an unknown path; `Request::getRequiredSlug()` throws it when a route has no slug. `ExceptionHandler`, called once by `public/index.php`, turns it into the 404 page and any other Throwable into the logged 500. Controllers and Actions never check for null.
404 and 500 use the same layout; 500 shows no stack trace unless `APP_DEBUG=1`.

## The call chain

```
public/index.php -> Router -> Controller::__invoke -> Action::run -> [Task::run ->] Repository -> Database -> PDO
                                                                   \-> View (Smarty) renders what the Action returned
bin/console.php -> CommandRunner -> Command::run(Input): CommandResult -> Action::run -> [Task::run ->] Repository
```

- **Controller** - one class per route, one public method `__invoke()`. It builds a typed query DTO from
  `Request` (validation lives in `Request` typed getters), calls exactly **one** Action, passes the result to
  the view. No SQL, no HTML building, no superglobals, no second call next to the Action.
- **Command** (`src/Command`) - the console twin of a controller: implements `App\Ship\Console\Command`, one public
  method `run(Input): CommandResult`, calls exactly one Action (plus plain line-formatting helpers), never echoes or
  exits; `bin/console.php` prints the result and exits. The runner checks the argument count against the registered placeholders before it builds the command, and answers with a usage line.
- **Action** - one use case (`ShowHomeAction`, `ShowCategoryAction`, `ShowArticleAction`, which takes an `ArticleQuery` whose `countsView` is false for a HEAD request and builds the page through `ArticlePageTask`; a missing article throws before the view is counted), one public method
  `run()`. It calls repositories (directly, or through a Task) and assembles the page data object. It never
  touches PDO.
- **Task** - optional. Add one only when a step has logic of its own or two Actions need it (`FindSimilarArticlesTask`
  that ranks and trims). Otherwise the Action calls the repository itself. One public method `run()`. A Task
  is the leaf: it calls a Repository, never another Task or an Action. The chain is never deeper than
  Controller -> Action -> Task. Helpers a Task needs are plain classes with a domain verb, never `run()`.
- **Plain helpers** - `src/Pagination/` holds the paging window rule shared by pages (`Paginator`); `src/Seo/` holds `SeoMetaBuilder`, `SitemapPaging`, `SitemapUrlBuilder`, `SitemapFileName` and `SitemapFiles` (the only class that writes files); like Task helpers they are plain classes with a domain verb, never `run()`.
- **Repository** - holds all SQL for one table family and runs it through `Database` (blog repositories; the Ship migrate and scheduler repositories keep PDO: multi-statement scripts, locks). Returns Entities.
- **Factory** - a plain class in `src/Factory` that builds a Model from row values or plain scalars. Called only by repositories; no SQL, no state, one domain verb per method (`create...`); constructor-injected like any collaborator.
- **Ship** (`src/Ship/`) - shared framework-like infrastructure with no business meaning: `Container`, `ContainerException`, `Debug`,
  `Database/` (`ConnectionFactory`, the migration tooling, `Database`, `QueryLog`), `Http/` (`Router`, `Request`, `Response`, `Controller`), later `View`.
  It never depends on app code (business Actions, Tasks, Controllers, Repositories, Entities). The console's own tooling is Ship too and keeps the same Command -> Action -> Task -> Repository chain inside Ship: the migrate stack in `Ship/Database` (`migrate*` commands, their Actions and Tasks, `SchemaRepository`, `MigrationFile`) and the scheduler stack in `Ship/Console` (`ScheduleRunCommand`, `RunDueScheduledCommandsAction`, `ScheduledCommandRepository`). `src/Command`, `src/Action`, `src/Task` hold the blog's own commands only.
- **Entity / DTO** - `readonly` value objects. A known field set never travels as an array or `stdClass`.
- The container caches every class it builds (bound or autowired): one instance per container, no transient mode. Two resolver closures (`CommandRunner` and `Router` get `$container->get`) are the deliberate exceptions to "no locator": commands and controllers are built lazily, so `list` needs no database and a request builds only the matched route's controller, its Action and its DB connection.
- Collaborators come through the constructor (`private readonly`). A service is never built with `new` or a
  static call inside a method; a data object is built with `new`. No globals, no static state, no locator. Classes
  never receive or call the container; the entry resolves the Action through it.
- A Task never calls another Task. Logic two Tasks share goes into a plain class both call, or the Action calls both.

## SQL

- `Database` is the only SQL entry for blog repositories (the migrate and scheduler tooling in Ship stays on PDO). Every statement is prepared with bound parameters. `ORDER BY` comes from the `ArticleSort` enum whitelist,
  never from input. `LIMIT`/`OFFSET` bind as ints.
- **Query budget** per page (the single source; agents link here, never repeat it).
  No N+1, no query in a loop.

  | Page | Queries |
  |---|---|
  | Home | 2 |
  | Category | 3 |
  | Article | 4 |

  `sitemap:generate` is a console run, not a page: 2 count/max statements plus one LIMIT or id-range read per 5,000 rows, on `uq_categories_slug` and the articles primary key, no new index.

- Every `WHERE`, `JOIN` and `ORDER BY` is served by an index in `database/migrations/`; an article is found by `uq_articles_slug`.
- `articles.views` has no index and changes only through `UPDATE articles SET views = views + 1 WHERE id = ?`.
  `article_category.views` is a derived copy written by the `category-views:sync` command (every 10 minutes on the tick grid, up
  to 10 minutes stale; the first interval after an off-grid container start can run to about 20 minutes) in id-range batches and, for the initial value, by the seeder. The category page sorts by views through
  `idx_article_category_category_views (category_id, views DESC, article_id DESC)`; ascending orders read the same two indexes backward.
- Scheduler: `bin/console.php schedule:run` (the only scheduling command) -> `ScheduleRunCommand` -> `RunDueScheduledCommandsAction`.
  The Action claims each scheduled command (`Schedule` of `ScheduledCommand`) through `Ship/Console/ScheduledCommandRepository` and the
  `scheduled_commands` table (one atomic statement, so a due command is never skipped and never runs twice at once; a failed run is not retried before the next interval),
  and `ScheduleRunCommand` runs the claimed ones through `CommandRunner`. That second leg re-enters the runner, so the chain depth is counted from each Command, not from the entry. The claim compares whole seconds: a command is due when its last run is at least the interval minus 60 seconds (a grace) old, so a 10-minute command runs at every grid tick (the first tick after an off-grid start may skip it). An N-minute interval is checked on the 10-minute grid, so intervals stay multiples of 10 minutes in `config/schedule.php`.
  A manual run is its own command: `category-views:sync` -> `SyncCategoryViewsCommand` -> `SyncCategoryViewsAction`, with no claim.
- `bin/console.php` and `public/index.php` are entry points and composition roots: they get services from `App\Ship\Container`,
  print results and hold no SQL. `config/` holds plain arrays only, no code (`commands.php`, `schedule.php`, `paths.php`, `routes.php`); `App\Ship\ContainerFactory` reads them and builds the container, reached through `bin/bootstrap.php` (autoload, then the factory, given the project root as `dirname(__DIR__)`). Paths are absolute: a class that needs one takes `App\Ship\Paths` (built by the factory from the root and `config/paths.php`; `resolvePath('config/x.php')`, `getMigrationsDirectory()`), never `..` segments, `dirname(__DIR__, N)` or a global constant. `bin/console.php` and `public/index.php` require it.
- Home page: the first 20 categories by id (`CategoryRepository::findWithArticles`), so the `UNION ALL` stays bounded.
  Each branch reads exactly 4 rows of `idx_article_category_category_published`. Measured (with 3 rows per branch) on 5 categories, 5000
  articles and 6666 links: a `ROW_NUMBER` window ~10.7 ms, a `LATERAL` join ~2.1 ms (it read all ~1,333 link rows of
  the category and sorted them; `FORCE INDEX` did not help), the `UNION ALL` ~0.2 ms.
- Article similar, same finding. Measured with EXPLAIN ANALYZE on a throwaway database (one category of 2,000,000 links plus two of 1,000, the article in all three): the `LATERAL` query ~620 ms (it read ~667k rows per loop and sorted them despite `LIMIT 200`), the `UNION ALL` branches ~1 ms (200 rows per branch).
- `ArticleRepository::findSimilar` builds one `UNION ALL` branch per article category (the first 10 by name, from the categories `ArticlePageTask` already loaded), each with its own `ORDER BY published_at DESC, article_id DESC LIMIT 200` excluding the article; ceiling 10 x 200 rows. Trade-off: only the newest 200 other articles per category are candidates, so an older article sharing several categories can be missed, and only the first 10 categories count.
- An article's date lives only on `article_category.published_at`, per link: writers set the same value on every
  link of an article, and an article with no category has no date.
- Seeder (`db:seed`, `make seed` / `make seed-fresh`): one transaction, statements prepared once and reused, fixed `Mt19937` seed (`--seed`, default 42). Images are drawn before the transaction. `src/Seed/` holds its plain helpers (`LoremGenerator`, `ArticleImageDrawer`, `ArticleImageFiles`), never `run()`.
- Schema: InnoDB, utf8mb4, foreign keys `ON DELETE CASCADE`; numbered `NNNN_name.sql` and `NNNN_name.down.sql` pairs in
  `database/migrations/`, tracked with a batch number in `migrations`; one DDL statement per file after 0001;
  `make console migrate:rollback` undoes the last batch. `migrate:fresh` drops every table found in the configured database (listed from `information_schema`), then migrates again.

## Docker and delivery

`make up` (`docker compose up -d --build`), then `make composer`, `make css` and `make console migrate`, must give a working site with no manual SQL: nginx (host port from `.env`, root `public/`),
php-fpm (8.6, `pdo_mysql`, `gd`, Composer, a `node` tool container, run by `make css`, that builds the CSS), mysql 9.7 with a healthcheck, and a `scheduler` service (the php image) that runs `php bin/console.php schedule:run` at start and then every 10 minutes (on the :00, :10, :20 ... wall-clock grid).
Generated sitemap files and `robots.txt` live in `public/` (gitignored); `make up` does not create them, so run `make sitemap` once (or wait for the scheduler's first tick).
`make db-grant` lets the app user create the throwaway `blogy_test*` databases the tests use (once on an existing
data dir, automatic on an empty one). `make console schedule:run` runs one scheduler tick, `make console category-views:sync` runs the views sync now, `make seed` fills an empty database and `make seed-fresh` replaces the content. `make console <command> [arguments]` is the one Makefile entry for every console command.
Credentials, the published port (`APP_PORT`) and the base URL (`APP_URL`, for example `http://blogy.lc`) come
from `.env`, never committed; `.env.example` ships `APP_DEBUG=1`. No document, agent or test hardcodes a port: read `APP_URL`.
