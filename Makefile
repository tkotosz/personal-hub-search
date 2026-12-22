# The tasks of search. They need only Docker.
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)
TEST := docker compose -f compose.test.yaml

.PHONY: test lint check

test: ## Behat and PHPUnit on their own (compose.test.yaml: a PostgreSQL and a Meilisearch; no platform needed)
	$(TEST) build -q search-test
	$(TEST) run --rm --no-TTY search-test sh -c 'composer install -q --no-progress && vendor/bin/behat --strict && vendor/bin/phpunit'; \
	status=$$?; $(TEST) down -v >/dev/null 2>&1; exit $$status

lint: ## PHPStan and PHPCS
	$(TEST) build -q search-test
	$(TEST) run --rm --no-TTY --no-deps search-test sh -c 'composer install -q --no-progress && vendor/bin/phpstan analyse --no-progress --memory-limit=512M && vendor/bin/phpcs'

check: test lint
