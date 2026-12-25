# Blogy

A simple blog with categories and articles, written in plain PHP 8.6 with no framework.
It has a home page with the latest articles per category, a category page with sorting and pagination,
and an article page with a view counter and similar articles.

Live: https://blogy.evgenii-efimov.ru/

## Run

Prerequisites: Docker with the Compose plugin (and `make` for path A). Then, once:

1. `cp .env.example .env` and edit it: `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `APP_PORT`, `APP_URL`, and `APP_UID` / `APP_GID`
   (the output of `id -u` and `id -g`, so files created in containers belong to you).
2. If `APP_URL` is a host name such as `http://blogy.lc`, point it at the machine: `127.0.0.1 blogy.lc` in `/etc/hosts`.

The first `up` builds the images and takes a few minutes. Both paths below work alone from a fresh clone; open `APP_URL` at the end.

### A. With make

```
make up
make composer
make css
make console migrate
make db-grant
make seed
make sitemap
```

### B. With docker compose only

```
docker compose up -d --build
docker compose exec php composer install
docker compose run --rm node npm install
docker compose run --rm node node_modules/.bin/sass --style=compressed assets/scss/app.scss public/css/app.css
docker compose exec php php bin/console.php migrate
docker compose exec db sh /docker-entrypoint-initdb.d/10-grant-test-databases.sh
docker compose exec php php bin/console.php db:seed
docker compose exec php php bin/console.php sitemap:generate
```

Composer installs the packages into `vendor/`, the CSS step compiles `public/css/app.css` (run it again after changing SCSS),
and `migrate` creates the tables. The grant step lets the app user create the throwaway `blogy_test*` databases the tests use
(needed once on an existing data directory, automatic on an empty one). Seeding is optional and refuses a database that
already has content. The `scheduler` container runs `schedule:run` at start and then every 10 minutes, so until `composer install` and `migrate`
have run it logs one error per tick.

| make | docker compose |
|---|---|
| `make down` | `docker compose down` |
| `make logs` | `docker compose logs -f` |
| `make css-watch` | `docker compose run --rm node node_modules/.bin/sass --style=compressed assets/scss/app.scss public/css/app.css --watch` |
| `make test` | `docker compose exec php composer test` |
| `make stan` | `docker compose exec php composer stan` |
| `make cs` / `make cs-fix` | `docker compose exec php composer cs` / `composer cs:fix` |
| `make shell` | `docker compose exec php bash` |
| `make console schedule:run` | `docker compose exec php php bin/console.php schedule:run` |
| `make console category-views:sync` | `docker compose exec php php bin/console.php category-views:sync` |
| `make sitemap` | `docker compose exec php php bin/console.php sitemap:generate` |
| `make seed-fresh` | `docker compose exec php php bin/console.php db:seed --fresh` |

## Console

Every command line task goes through one entry: `php bin/console.php <command> [arguments]`.
`php bin/console.php list` prints the commands: `migrate`, `migrate:fresh`, `migrate:rollback`,
`category-views:sync`, `db:seed`, `schedule:run` and `sitemap:generate`.

`make console <command> [arguments]` runs the same entry in the php container; `make console` alone lists the commands.
- Arguments that start with `-` can follow `--` (`make console -- --option`), but a word that contains `=` is read
  by make as a variable and dropped. A bare `make console --help` prints make's own help.
- A word that is also a Makefile target (`up`, `seed`, `test`, `check`, `css`, `down`, ...) runs that target as well;
  call `php bin/console.php ...` directly then.

`db:seed [--categories=N] [--articles=N] [--seed=N] [--fresh]` generates categories (2 to 50, default 5), articles
(1 to 5000, default 60) and four images per article (JPEG and WebP, desktop and mobile) under `public/uploads/articles/`.
The same `--seed` (default 42) gives the same content. `make console` drops words like `--seed=7`, so pass options with
`docker compose exec php php bin/console.php db:seed --articles=200 --fresh` (or `--seed=7` the same way).

The runner rejects a wrong number of arguments (optional `[...]` placeholders may be left out) with a usage line and exit code 1. A command is a class in
`src/Command` registered in `config/commands.php`; the container is built by `App\Ship\ContainerFactory` from the plain arrays in `config/` (`commands.php`, `schedule.php`, `paths.php`).

## Migrations

Schema changes live in `database/migrations/` as pairs: `NNNN_name.sql` (up) and `NNNN_name.down.sql` (down).
Add a new pair with the next number; after `0001` keep one DDL statement per file, because MySQL commits DDL
at once and a half-applied file cannot be rolled back. Files are split on `;`, so end a file with its last `;`
and put no comment after it, and use no `;` inside a string or a comment.

- `make console migrate` applies the pairs not applied yet, in name order; all files of one run share a batch number.
- `make console migrate:rollback` undoes the last batch with the down files. Rolling back drops the data of those tables.
- `make console migrate:fresh` drops every table in the configured database and applies all migrations again.

## Tests and checks

`make test` (PHPUnit), `make stan` (PHPStan), `make cs` and `make cs-fix` (code style), `make lint` (`php -l` over the sources),
`make validate` (`composer validate`) and `make check`, which runs `.claude/ship/check.sh` on the host. Day-to-day helpers:
`make ps`, `make shell`, `make mysql`, `make logs`, `make down`, `make css-watch`.

## Stack

PHP 8.6 and MySQL 9.7 LTS through PDO. Smarty 5 is the only runtime package; there is no framework, ORM or router package,
only a tiny own container (`App\Ship\Container`). nginx and php-fpm serve the site, MySQL stores it, and one `scheduler`
container runs the console schedule. Styles are SCSS in BEM compiled by a `node` tool container; seed images are drawn with PHP GD.

## Routes

All pages are GET (HEAD is served like GET, other methods give 405).

| URL | Parameters |
|---|---|
| `/` | none |
| `/category/{slug}` | query `sort` (`date` or `views`, default `date`), `order` (`asc` or `desc`, default `desc`), `page` (from 1, default 1; past the end shows the last page); 12 articles per page |
| `/article/{slug}` | none; every view adds one to the counter, except a HEAD request |

A slug is lower case `a-z0-9` with single hyphens, up to 100 characters. A bad slug, an unknown path or a missing record gives 404.
Links are built only by `UrlGenerator`, used in templates as `home_url`, `article_url` and `category_url`.

## Architecture

```
public/index.php -> Router -> Controller::__invoke -> Action::run -> [Task::run ->] Repository -> Database -> PDO
bin/console.php -> CommandRunner -> Command::run -> Action::run -> [Task::run ->] Repository
```

A controller (or command) calls exactly one Action. An Action calls repositories and assembles a page object; a Task exists only
for a step with logic of its own, such as ranking similar articles. All SQL lives in repositories, which return readonly
Entities and DTOs from `src/Models`, built by factories in `src/Factory`. `src/Ship` is shared infrastructure (container, router,
database, view, migrations, scheduler) and never depends on app code. A `NotFoundException` becomes the 404 page; any other
error is logged and shown as a 500 page, with a stack trace only when `APP_DEBUG=1`. `.env.example` ships
`APP_DEBUG=1` for development; a production deploy must set `APP_DEBUG=0`.
The rules behind this are in `.claude/rules/` (`project.md`, `php-style.md`, `comments.md`, `frontend.md`).

## Database and queries

Pages stay within a fixed number of queries, with no N+1 and no query in a loop:

| Page | Queries |
|---|---|
| Home | 2 |
| Category | 3 |
| Article | 4 |

- Every statement is prepared; `ORDER BY` comes from the `ArticleSort` enum whitelist, never from input.
- Indexes: `uq_articles_slug`, `uq_categories_slug`, `uq_images_model_variant`, `idx_article_category_category_published`
  and `idx_article_category_category_views`. There is no cache layer; indexes do the work.
- The home page reads the first 20 categories in one `UNION ALL`, one branch per category, four rows each.
- Similar articles use a `UNION ALL` branch per category of the article (up to 10), each with up to 200 newest candidates.
- An article's date lives only on `article_category.published_at`, per link. Tables are InnoDB, utf8mb4, with foreign keys `ON DELETE CASCADE`.

## Views counter

Opening an article runs `UPDATE articles SET views = views + 1`. The category page sorts by `article_category.views`, a derived
copy written by `category-views:sync` in id-range batches. The scheduler runs it every 10 minutes. The first run is at container start, off the grid; the next run is the first tick at least 9 minutes after it, and from then on runs fall on the :00, :10 ... grid. So the counts are up to 10 minutes
stale on the grid and up to about 20 minutes in the first interval after start. `schedule:run` claims each due command with one atomic statement, so a command is never skipped and never runs twice at once.

## Seeder

`db:seed` runs in one transaction with statements prepared once and a fixed `Mt19937` seed, so the same `--seed` gives the same
content. Images are drawn before the transaction starts. Usage is in the Console section.

## Project layout

```
assets/scss/    SCSS, one block per file
bin/            console entry
config/         plain arrays: commands, schedule, paths, routes
database/       migrations
docker/         php, nginx, node, mysql files
public/         web root: index.php, css, uploads
src/            Action, Command, Controller, Enum, Factory, Models, Pagination, Repository, Seed, Ship, Task
templates/      Smarty templates
tests/          PHPUnit tests
```

## Decisions and trade-offs

- Category views are a derived copy refreshed by the scheduler: sorting by views reads one index, at the cost of up to 10 minutes of staleness once the grid is in place.
- `UNION ALL` branches were chosen over `LATERAL` and window functions, because each branch reads only the rows it needs from an index.
- Similar articles only consider the newest 200 other articles per category and the first 10 categories, so an older article that shares several categories can be missed.
- The home page shows at most 20 categories, which keeps its query bounded.
- Category and article slugs sit in the path; everything else is in the query string.
