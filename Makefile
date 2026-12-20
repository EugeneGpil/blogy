COMPOSE := docker compose
SASS := node_modules/.bin/sass --style=compressed assets/scss/app.scss public/css/app.css

.PHONY: up down ps logs css css-watch composer db-grant console seed seed-fresh sitemap validate lint test stan cs cs-fix shell mysql check

up:
	$(COMPOSE) up -d --build

down:
	$(COMPOSE) down

ps:
	$(COMPOSE) ps

logs:
	$(COMPOSE) logs -f

node_modules: package.json
	$(COMPOSE) run --rm node npm install
	@touch node_modules

css: node_modules
	$(COMPOSE) run --rm node $(SASS)

css-watch: node_modules
	$(COMPOSE) run --rm node $(SASS) --watch

composer:
	$(COMPOSE) exec php composer install

CONSOLE_WORDS := $(filter-out console,$(MAKECMDGOALS))

console:
	$(COMPOSE) exec php php bin/console.php $(if $(CONSOLE_WORDS),$(foreach word,$(CONSOLE_WORDS),'$(word)'),list)

# `make console migrate` also names `migrate` as a goal; the no-op catch-all lets make accept it.
# It exists only when `console` is a goal, so a typo in any other target still fails.
ifneq ($(filter console,$(MAKECMDGOALS)),)
%:
	@:
endif

db-grant:
	$(COMPOSE) exec db sh /docker-entrypoint-initdb.d/10-grant-test-databases.sh

seed:
	$(COMPOSE) exec php php bin/console.php db:seed

sitemap:
	$(COMPOSE) exec php php bin/console.php sitemap:generate

seed-fresh:
	$(COMPOSE) exec php php bin/console.php db:seed --fresh

validate:
	$(COMPOSE) exec php composer validate

lint:
	$(COMPOSE) exec php sh -c "find src bin config public -name '*.php' -print0 | xargs -0 -r -n1 php -l"

test:
	$(COMPOSE) exec php composer test

stan:
	$(COMPOSE) exec php composer stan

cs:
	$(COMPOSE) exec php composer cs

cs-fix:
	$(COMPOSE) exec php composer cs:fix

shell:
	$(COMPOSE) exec php bash

mysql:
	$(COMPOSE) exec db sh -c 'mysql -u"$$MYSQL_USER" -p"$$MYSQL_PASSWORD" "$$MYSQL_DATABASE"'

check:
	bash .claude/ship/check.sh
