# ChatQuip – AI Website Assistant development tasks.
#
# Run `make` (or `make help`) to list the available targets.

SHELL := /bin/bash

DOCKER_DIR := docker
COMPOSE    := docker compose --project-directory $(DOCKER_DIR) -f $(DOCKER_DIR)/docker-compose.yml
WP_SERVICE := wordpress
DB_SERVICE := mysql

SVN_URL     := https://plugins.svn.wordpress.org/chatquip
SVN_DIR     ?= build/svn
SVN_STAGE   := build/svn-stage
PLUGIN_SLUG := chatquip
ENV_FILE    := .env

SVN_CHECK = command -v svn >/dev/null 2>&1 || { echo "Error: svn is not installed. Run: sudo apt install subversion" >&2; exit 1; };
SVN_ENV = set -euo pipefail; $(SVN_CHECK) [ -f "$(ENV_FILE)" ] || { echo "Error: $(ENV_FILE) not found. Copy .env.example to .env and add your WordPress.org credentials." >&2; exit 1; }; set -a; . "$(ENV_FILE)"; set +a; : "$${WP_SVN_USERNAME:?WP_SVN_USERNAME is not set in $(ENV_FILE)}"; : "$${WP_SVN_PASSWORD:?WP_SVN_PASSWORD is not set in $(ENV_FILE)}"; svn_auth() { printf '%s\n' "$$WP_SVN_PASSWORD" | svn --non-interactive --no-auth-cache --username "$$WP_SVN_USERNAME" --password-from-stdin "$$@"; };

.DEFAULT_GOAL := help

.PHONY: help \
	setup up down stop restart ps logs logs-wp logs-db shell mysql install reset \
	deps build start package plugin build-plugin release lint format \
	svn-checkout svn-status svn-check svn-release svn-assets svn-deploy

help: ## Show this help
	@echo "ChatQuip development commands:"
	@echo
	@awk 'BEGIN {FS = ":.*## "} /^[a-zA-Z0-9_-]+:.*## / {printf "  \033[36m%-14s\033[0m %s\n", $$1, $$2}' $(MAKEFILE_LIST)
	@echo
	@echo "Run \`make <target>\` from the plugin root."

## Docker ---------------------------------------------------------------

$(DOCKER_DIR)/.env:
	@cp $(DOCKER_DIR)/.env.example $@
	@echo "Created $@ from $@.example"

setup: ## Start Docker and install/activate WordPress (idempotent)
	@./$(DOCKER_DIR)/setup.sh

up: $(DOCKER_DIR)/.env ## Start the WordPress and MySQL containers
	$(COMPOSE) up -d
	@set -a; . $(DOCKER_DIR)/.env; set +a; \
		echo "WordPress: http://localhost:$${WP_PORT:-8080}/ (admin: admin / password)"

down: ## Stop the containers, keeping the WordPress data
	$(COMPOSE) down

stop: ## Stop the containers without removing them
	$(COMPOSE) stop

restart: ## Restart the containers
	$(COMPOSE) restart

ps: ## Show container status
	$(COMPOSE) ps

logs: ## Follow the logs from all containers
	$(COMPOSE) logs -f --tail=100

logs-wp: ## Follow the WordPress/Apache logs
	$(COMPOSE) logs -f --tail=100 $(WP_SERVICE)

logs-db: ## Follow the MySQL logs
	$(COMPOSE) logs -f --tail=100 $(DB_SERVICE)

shell: ## Open a shell in the WordPress container
	$(COMPOSE) exec $(WP_SERVICE) bash

mysql: ## Open a MySQL shell in the database container
	$(COMPOSE) exec $(DB_SERVICE) sh -c 'mysql -u"$$MYSQL_USER" -p"$$MYSQL_PASSWORD" "$$MYSQL_DATABASE"'

install: up ## Install WordPress and activate the plugin
	$(COMPOSE) exec -T --user www-data $(WP_SERVICE) php /opt/chatquip/scripts/install.php

reset: ## Stop the containers and delete all local WordPress/MySQL data
	@read -r -p "Delete all local WordPress and MySQL data? [y/N] " answer; \
	if [ "$$answer" = "y" ] || [ "$$answer" = "Y" ]; then \
		$(COMPOSE) down -v; \
	else \
		echo "Aborted."; \
	fi

## Build ----------------------------------------------------------------

deps: ## Install npm and Composer dependencies
	npm ci
	composer install

build: ## Build the production JS/CSS assets
	npm run build

start: ## Watch JS/CSS and rebuild on change
	npm run start

package: ## Build the installable plugin ZIP (build/chatquip.zip)
	./build-plugin.sh

plugin: package ## Alias for package
build-plugin: package ## Alias for package

release: build ## Build the assets, then package the plugin ZIP
	./build-plugin.sh

## WordPress.org SVN ----------------------------------------------------

svn-checkout: ## Check out or update the WordPress.org SVN working copy
	@set -euo pipefail; \
	$(SVN_CHECK) \
	if [ -d "$(SVN_DIR)/.svn" ]; then \
		echo "Updating $(SVN_DIR)..."; \
		svn update "$(SVN_DIR)"; \
	else \
		mkdir -p "$(dir $(SVN_DIR))"; \
		echo "Checking out $(SVN_URL) into $(SVN_DIR)..."; \
		svn checkout "$(SVN_URL)" "$(SVN_DIR)"; \
	fi

svn-status: svn-checkout ## Show pending changes in the SVN working copy
	@svn status "$(SVN_DIR)"

svn-check: svn-checkout ## Validate .env and WordPress.org SVN access
	@$(SVN_ENV) \
	svn_auth info "$(SVN_DIR)" >/dev/null; \
	echo "SVN ready for $$WP_SVN_USERNAME."

svn-release: release ## Build, commit trunk, and tag the current version in SVN
	@$(MAKE) --no-print-directory svn-checkout
	@$(SVN_ENV) \
	VERSION="$$(awk '/^Stable tag:/{sub(/^Stable tag:[ \t]*/, ""); print; exit}' readme.txt | tr -d '\r')"; \
	HEADER_VERSION="$$(awk '/^[ \t]*\*[ \t]*Version:/{sub(/^[ \t]*\*[ \t]*Version:[ \t]*/, ""); print; exit}' chatquip.php | tr -d '\r')"; \
	[ -n "$$VERSION" ] || { echo "Error: Stable tag not found in readme.txt." >&2; exit 1; }; \
	if [ "$$VERSION" != "$$HEADER_VERSION" ]; then \
		echo "Error: readme.txt Stable tag ($$VERSION) does not match chatquip.php Version ($$HEADER_VERSION)." >&2; \
		exit 1; \
	fi; \
	TAGS="$$(svn list "$(SVN_URL)/tags/")"; \
	if grep -Fxq "$$VERSION/" <<< "$$TAGS"; then \
		echo "Error: tag $$VERSION already exists. Bump the version before releasing." >&2; \
		exit 1; \
	fi; \
	STAGE="$(SVN_STAGE)"; \
	rm -rf "$$STAGE"; \
	mkdir -p "$$STAGE"; \
	unzip -q "build/$(PLUGIN_SLUG).zip" -d "$$STAGE"; \
	[ -f "$$STAGE/$(PLUGIN_SLUG)/chatquip.php" ] || { echo "Error: built ZIP did not contain $(PLUGIN_SLUG)/chatquip.php." >&2; exit 1; }; \
	rsync -a --delete "$$STAGE/$(PLUGIN_SLUG)/" "$(SVN_DIR)/trunk/"; \
	svn add --force "$(SVN_DIR)/trunk" >/dev/null; \
	while IFS= read -r path; do \
		[ -z "$$path" ] || svn rm "$$path"; \
	done < <(svn status "$(SVN_DIR)/trunk" | awk '/^!/ {print substr($$0, 9)}'); \
	svn status "$(SVN_DIR)/trunk"; \
	svn_auth commit -m "Release $$VERSION" "$(SVN_DIR)/trunk"; \
	svn_auth copy "$(SVN_URL)/trunk" "$(SVN_URL)/tags/$$VERSION" -m "Tag version $$VERSION"; \
	rm -rf "$$STAGE"; \
	echo "Released $$VERSION to WordPress.org SVN."

svn-assets: svn-checkout ## Copy wporg-assets/ icons to SVN assets/ and commit
	@$(SVN_ENV) \
	shopt -s nullglob; \
	icons=(wporg-assets/icon-*.png); \
	[ $${#icons[@]} -gt 0 ] || { echo "Error: no wporg-assets/icon-*.png files found." >&2; exit 1; }; \
	mkdir -p "$(SVN_DIR)/assets"; \
	cp "$${icons[@]}" "$(SVN_DIR)/assets/"; \
	svn add --force "$(SVN_DIR)/assets" >/dev/null; \
	if [ -z "$$(svn status "$(SVN_DIR)/assets")" ]; then \
		echo "No WordPress.org asset changes to commit."; \
	else \
		svn status "$(SVN_DIR)/assets"; \
		svn_auth commit -m "Update WordPress.org plugin assets" "$(SVN_DIR)/assets"; \
	fi

svn-deploy: ## Build, release to WordPress.org SVN, and upload directory assets
	@$(MAKE) --no-print-directory svn-release
	@$(MAKE) --no-print-directory svn-assets

## Quality --------------------------------------------------------------

lint: ## Lint JS and CSS
	npm run lint:js
	npm run lint:css

format: ## Format JS and CSS
	npm run format
