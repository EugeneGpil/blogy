# Blogy

A simple blog with categories and articles, written in plain PHP 8.6 with no framework.
It uses MySQL 9.7 LTS through PDO and the Smarty 5 template engine.

## Run

```
cp .env.example .env
make up
make composer
make css
make migrate
```

Open the address from `APP_URL` in `.env`. `make composer` installs the packages into `vendor/`,
`make css` compiles the CSS into `public/css/` (run it again after changing SCSS), and `make migrate`
creates the tables once `bin/migrate.php` exists. Seed with `make seed` once `bin/seed.php` exists.

Other commands: `make down`, `make logs`, `make css-watch`, `make test`, `make stan`, `make cs`,
`make shell`, `make mysql`.

Work in progress: architecture notes will follow.
