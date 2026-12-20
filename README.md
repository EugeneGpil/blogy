# Blogy

A simple blog with categories and articles, written in plain PHP 8.6 with no framework.
It uses MySQL 9.7 LTS through PDO and the Smarty 5 template engine.

## Run

```
cp .env.example .env
make up
make composer
make css
make console migrate
make db-grant
```

Open the address from `APP_URL` in `.env`. `make composer` installs the packages into `vendor/`,
`make css` compiles the CSS into `public/css/` (run it again after changing SCSS), and `make console migrate`
creates the tables. `make db-grant` lets the app user create the throwaway databases `make test` uses (needed once on an
existing data directory, automatic on an empty one). The `scheduler` container runs `php bin/console.php schedule:run` every
minute; `make console schedule:run` runs one tick and `make console category-views:sync` runs the category views sync right away.
Until `make composer` and `make console migrate` have run, the scheduler logs one error a minute.
Seed with `make seed` (refuses a database that already has content) or `make seed-fresh` (clears categories, articles and images first).

## Console

Every command line task goes through one entry: `php bin/console.php <command> [arguments]`.
`php bin/console.php list` prints the commands: `migrate`, `migrate:fresh`, `migrate:rollback`,
`category-views:sync`, `db:seed` and `schedule:run`.

`make console <command> [arguments]` runs the same entry in the php container; `make console` alone lists the commands.
- Arguments that start with `-` can follow `--` (`make console -- --option`), but a word that contains `=` is read
  by make as a variable and dropped. A bare `make console --help` prints make's own help.
- A word that is also a Makefile target (`up`, `seed`, `test`, `check`, `css`, `down`, ...) runs that target as well;
  call `php bin/console.php ...` directly then.

`db:seed [--categories=N] [--articles=N] [--seed=N] [--fresh]` generates categories (2 to 50, default 5), articles
(1 to 5000, default 60) and four images per article (JPEG and WebP, desktop and mobile) under `public/uploads/articles/`.
The same `--seed` (default 42) gives the same content. `make console` drops words like `--seed=7`, so pass options with
`docker compose exec php php bin/console.php db:seed --articles=200 --fresh`.

The runner rejects a wrong number of arguments (optional `[...]` placeholders may be left out) with a usage line and exit code 1. A command is a class in
`src/Command` registered in `bin/console.php`; the container is built by `App\Ship\ContainerFactory` from the plain arrays in `config/` (`commands.php`, `schedule.php`, `paths.php`).

## Migrations

Schema changes live in `database/migrations/` as pairs: `NNNN_name.sql` (up) and `NNNN_name.down.sql` (down).
Add a new pair with the next number; after `0001` keep one DDL statement per file, because MySQL commits DDL
at once and a half-applied file cannot be rolled back. Files are split on `;`, so end a file with its last `;`
and put no comment after it, and use no `;` inside a string or a comment.

- `make console migrate` applies the pairs not applied yet, in name order; all files of one run share a batch number.
- `make console migrate:rollback` undoes the last batch with the down files. Rolling back drops the data of those tables.
- `make console migrate:fresh` drops every table in the configured database and applies all migrations again.

Other commands: `make down`, `make logs`, `make css-watch`, `make test`, `make stan`, `make cs`,
`make shell`, `make mysql`.

Work in progress: architecture notes will follow.
