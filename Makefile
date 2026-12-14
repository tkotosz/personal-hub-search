# search's tasks. `make test` and `make lint` run on their own; `make dev` puts this checkout's
# build into personal-hub's running platform (../personal-hub, or PLATFORM_DIR).
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)
PLATFORM_DIR ?= ../personal-hub
IMAGE := tkotosz/personal-hub-search
# This repository's release: personal-hub's compose.yaml pins tkotosz/personal-hub-search:<VERSION>
# (a release: bump it, tag vVERSION, push; the image workflow publishes it).
VERSION := 0.1.1
PLATFORM := docker compose --project-directory $(PLATFORM_DIR) -f $(PLATFORM_DIR)/compose.yaml
CONTAINERS := search-migrate search search-worker
TEST := docker compose -f compose.test.yaml

.PHONY: image dev dev-stop test lint check

image: ## Build the release image locally, as the image workflow publishes it ($(IMAGE):$(VERSION))
	docker build -q --target prod -t $(IMAGE):$(VERSION) .

dev: ## Run this checkout's build in personal-hub's running platform instead of the pinned image
	docker build -q --target prod -t $(IMAGE):dev .
	$(PLATFORM) -f $(CURDIR)/compose.platform-dev.yaml up -d --wait $(CONTAINERS)
	$(MAKE) -C $(PLATFORM_DIR) compose-schema

dev-stop: ## Back to the pinned image in personal-hub's platform
	$(PLATFORM) up -d --wait $(CONTAINERS)
	$(MAKE) -C $(PLATFORM_DIR) compose-schema

test: ## Behat and PHPUnit on their own (compose.test.yaml: a PostgreSQL and a Meilisearch; no platform needed)
	$(TEST) build -q search-test
	$(TEST) run --rm --no-TTY search-test sh -c 'composer install -q --no-progress && vendor/bin/behat --strict && vendor/bin/phpunit'; \
	status=$$?; $(TEST) down -v >/dev/null 2>&1; exit $$status

lint: ## PHPStan and PHPCS
	$(TEST) build -q search-test
	$(TEST) run --rm --no-TTY --no-deps search-test sh -c 'composer install -q --no-progress && vendor/bin/phpstan analyse --no-progress --memory-limit=512M && vendor/bin/phpcs'

check: test lint
