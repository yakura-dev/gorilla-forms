# GorillaForms — build, test & lint helpers

VERSION    := $(shell grep -m1 'Version:' yakura-gorilla-forms.php | sed 's/.*Version:[[:space:]]*//')
SLUG       := yakura-gorilla-forms
BUILD_DIR  := build
DIST_ZIP   := $(BUILD_DIR)/$(SLUG)-$(VERSION).zip
WP_ENV     := cd ../seo-wp-env && npx wp-env

.PHONY: dist test-php test-js test-e2e check-types lint lint-php lint-js fix analyse analyse-tests guidelines hooks clean \
       cpd unused circular analyse-all plugin-check semgrep zap zap-full zap-api

## dist: build a clean distribution zip (excludes dev files listed in .distignore)
dist: clean
	@npm run build
	@printf '%s\n' '<?php' '// Silence is golden.' > assets/index.php
	@printf '%s\n' '<?php' '// Silence is golden.' > assets/js/index.php
	@printf '%s\n' '<?php' '// Silence is golden.' > assets/css/index.php
	@mkdir -p $(BUILD_DIR)/$(SLUG)
	@rsync -a --exclude-from=.distignore ./ $(BUILD_DIR)/$(SLUG)/
	@cd $(BUILD_DIR) && zip -rq $(SLUG)-$(VERSION).zip $(SLUG)/
	@rm -rf $(BUILD_DIR)/$(SLUG)
	@echo "Built $(DIST_ZIP)"

## test-php: run PHPUnit unit tests via wp-env
test-php:
	$(WP_ENV) run tests-cli --env-cwd=wp-content/plugins/$(SLUG) vendor/bin/phpunit --testsuite unit

## test-php-integration: run PHPUnit integration tests via wp-env
test-php-integration:
	$(WP_ENV) run tests-cli --env-cwd=wp-content/plugins/$(SLUG) -- bash -c 'PLUGIN_TESTSUITE=integration vendor/bin/phpunit --testsuite integration'

## test-js: run Vitest unit & integration tests
test-js:
	npm test

## test-e2e: run Playwright end-to-end tests
test-e2e:
	npm run test:e2e

## check-types: run svelte-check + tsc
check-types:
	npm run check

## lint: run all linters (PHPCS + ESLint + Prettier)
lint:
	vendor/bin/phpcs --standard=.phpcs.xml.dist --warning-severity=0
	npx eslint src/
	npx prettier --check "src/**/*.{ts,svelte,css,json}"

## lint-php: run PHPCS only
lint-php:
	vendor/bin/phpcs --standard=.phpcs.xml.dist --warning-severity=0

## lint-js: run ESLint + Prettier check only
lint-js:
	npx eslint src/
	npx prettier --check "src/**/*.{ts,svelte,css,json}"

## fix: auto-fix code style (PHPCBF + ESLint + Prettier)
fix:
	vendor/bin/phpcbf --standard=.phpcs.xml.dist || true
	npx eslint src/ --fix || true
	npx prettier --write "src/**/*.{ts,svelte,css,json}"

## analyse: run PHPStan static analysis (source)
analyse:
	vendor/bin/phpstan analyse --configuration=phpstan.neon.dist --memory-limit=1G

## analyse-tests: run PHPStan static analysis (tests)
analyse-tests:
	vendor/bin/phpstan analyse --configuration=phpstan-tests.neon.dist --memory-limit=1G

## guidelines: check WordPress.org plugin guidelines compliance
guidelines:
	bash bin/check-guidelines.sh

## hooks: install git pre-commit hook
hooks:
	cp bin/pre-commit .git/hooks/pre-commit
	chmod +x .git/hooks/pre-commit
	@echo "Pre-commit hook installed."

## cpd: copy-paste detection for TS + PHP (jscpd)
cpd:
	npx jscpd --config .jscpd.json

## unused: unused exports, files, and dependencies (knip)
unused:
	npx knip

## circular: circular dependency check (madge)
circular:
	npx madge --circular --extensions ts src/lib/

## plugin-check: run WordPress Plugin Check via wp-env
plugin-check:
	$(WP_ENV) run cli wp plugin check $(SLUG) --format=csv --exclude-directories=tests,node_modules,vendor,.git,.claude

## semgrep: run Semgrep security static analysis (custom rules = blocking, community = advisory)
semgrep:
	semgrep scan --config .semgrep.yml --exclude tests --exclude vendor --exclude node_modules --error
	@echo ""
	@echo "── Community rules (advisory, non-blocking) ──"
	semgrep scan --config "p/phpcs-security-audit" --exclude tests --exclude vendor --exclude node_modules || true

## zap: run ZAP baseline (passive) scan against wp-env
zap:
	bash bin/zap-scan.sh

## zap-full: run ZAP full (active) scan against wp-env
zap-full:
	bash bin/zap-scan.sh --full

## zap-api: run ZAP API scan against REST endpoints
zap-api:
	bash bin/zap-scan.sh --api

## analyse-all: run all lint and analysis tools
analyse-all: lint analyse analyse-tests cpd unused circular semgrep

## clean: remove the build directory
clean:
	@rm -rf $(BUILD_DIR)
