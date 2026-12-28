SHELL := /bin/bash

default:
	@echo "Make utility. Supports the following actions: "
	@echo "  up: Start the service containers"
	@echo "  down: Stop the service containers"
	@echo "  console: Remote console to the wordpress service container"
	@echo "  test: Run the unit tests"
	@echo "  format: Run the code beautifier"
	@echo "  wordpress: Setup wordpress and plugins"
	@echo "  deps: Install all the composer dependencies"
	@echo "  phpunit: Setup Wordpress as a testing environment for phpunit"
	@echo "  setup: Runs wordpress, composer, phpunit and sdk"
	@echo "  bundle: Builds the vendor in production mode and generates the distributable zip file (dist/no-unsafe-inline.zip, folder no-unsafe-inline/)"
	@echo "  check-assets: Rebuilds the minified JavaScript and CSS and fails if they differ from the committed ones"
	@echo "  svnsync: Sync the current code with the SVN upstream repository"
	@echo "  svnpush: Creates a tag and push it to the SVN repository"
	@echo "  psl: Updates src/data/public-suffix-list.php from publicsuffix.org (run before every release)"
	@echo ""
	@echo "Benchmarks (run on the host, PHP >= 8.1, WP_TESTS_DIR set as for phpunit; Xdebug is turned off;"
	@echo "choose the PHP binary with PHP=..., e.g. make golden PHP=/usr/lib64/php8.4/bin/php):"
	@echo "  golden: Checks the output of the plugin against the golden master"
	@echo "  golden-update: Regenerates the golden master (only on the baseline or for intended changes)"
	@echo "  bench-counts: Records the counters of every scenario in tests/benchmark/results"
	@echo "  bench-compare-counts: Compares two counters files (OLD=... NEW=...)"
	@echo "  bench-baseline: Runs PHPBench and stores the results with tag $$(BENCH_TAG)"
	@echo "  bench: Runs PHPBench and compares the results with tag $$(BENCH_TAG)"
	@echo "  bench-phases: Splits the time of the pipeline in phases (FILTER=..., RUNS=...)"
	@echo "  browser-test: Checks the injected scripts in a headless browser (Node.js and Playwright; NUNIL_BROWSER=firefox|webkit)"
	@echo ""
	@echo "Code coverage (Xdebug or PCOV; WP_TESTS_DIR set as for phpunit):"
	@echo "  coverage: Runs the four parts of the suite and writes the report (COVERAGE_FORMAT=html,xml,clover,text)"
	@echo "  coverage-default, coverage-multisite, coverage-golden, coverage-ajax: Runs one part again"
	@echo "  coverage-report: Merges the parts into the report (only parts run on the current source files)"
	@echo "  coverage-clean: Removes build/coverage"
	@echo ""
	@echo "Security analysis (PHP >= 8.3.16 for Psalm; choose the binary with PHP=...):"
	@echo "  psalm-taint: Psalm taint analysis (untrusted data to HTML, SQL, headers...); new findings only, see psalm-baseline.xml"
	@echo "  psalm-taint-all: The same, also the findings of the baseline (reviewed, not exploitable)"
	@echo "  phpcs-security: WordPress security sniffs without the phpcs:ignore annotations and the exclusions of phpcs.xml.dist"

up:
	@./bin/run.sh up	
	@./bin/run.sh phpunit

down:
	@./bin/run.sh down

test:
	@./bin/run.sh test

format:
	@./bin/run.sh format

console:
	@./bin/run.sh console

wordpress:
	@./bin/run.sh wordpress

deps:
	@./bin/run.sh deps

phpunit:
	@./bin/run.sh phpunit

setup:
	@./bin/run.sh setup

bundle:
	@./bin/run.sh bundle

svnsync:
	@./bin/run.sh svnsync

check-assets:
	@./bin/run.sh check_assets

svnpush:
	@./bin/run.sh svnpush

# Benchmarks: they run on the host, not in the docker container (PHPBench needs PHP >= 8.1).
# Xdebug is turned off in every target: in any mode other than off it slows PHP down and
# makes the times meaningless (counters and golden master do not depend on it).
PHP ?= php
NO_XDEBUG = XDEBUG_MODE=off
PHPBENCH ?= tools/phpbench.phar
PHPBENCH_VERSION ?= 1.4.1
BENCH_TAG ?= baseline
BENCH_ARGS ?=
# Iterations farther than BENCH_RETRY % from the mean are run again: a single stall
# (e.g. the database waiting for the disk) does not end up in the results.
BENCH_RETRY ?= 10

$(PHPBENCH):
	@mkdir -p tools
	curl -fsSL -o $(PHPBENCH) https://github.com/phpbench/phpbench/releases/download/$(PHPBENCH_VERSION)/phpbench.phar

golden:
	$(NO_XDEBUG) $(PHP) vendor/bin/phpunit --group golden-master

golden-update:
	$(NO_XDEBUG) NUNIL_UPDATE_GOLDEN=1 $(PHP) vendor/bin/phpunit --group golden-master

bench-counts:
	$(NO_XDEBUG) $(PHP) tests/benchmark/run-counts.php

bench-compare-counts:
	$(PHP) tests/benchmark/compare-counts.php $(OLD) $(NEW)

bench-baseline: $(PHPBENCH)
	$(NO_XDEBUG) WP_TESTS_SKIP_INSTALL=1 $(PHP) $(PHPBENCH) run --tag=$(BENCH_TAG) $(if $(BENCH_RETRY),--retry-threshold=$(BENCH_RETRY)) --report=aggregate $(BENCH_ARGS)

bench: $(PHPBENCH)
	$(NO_XDEBUG) WP_TESTS_SKIP_INSTALL=1 $(PHP) $(PHPBENCH) run --ref=$(BENCH_TAG) $(if $(BENCH_RETRY),--retry-threshold=$(BENCH_RETRY)) --report=aggregate $(BENCH_ARGS)

bench-phases:
	$(NO_XDEBUG) $(PHP) tests/benchmark/profile-phases.php $(if $(FILTER),--filter=$(FILTER)) $(if $(RUNS),--runs=$(RUNS))

# Browser tests: the pages in tests/browser/pages are processed by the plugin and checked in
# a headless browser. Needs Node.js, npm install and npx playwright install chromium
# (or NUNIL_CHROME=/path/to/chrome to use an installed Chrome). NUNIL_BROWSER=firefox or
# webkit (the engine of Safari) for the other engines, after npx playwright install <engine>.
browser-test:
	$(NO_XDEBUG) WP_TESTS_SKIP_INSTALL=1 $(PHP) tests/browser/build-pages.php
	node tests/browser/run.cjs

.PHONY: golden golden-update bench-counts bench-compare-counts bench-baseline bench bench-phases browser-test

# Code coverage of the whole test suite, in four parts merged into one report:
# default (phpunit.xml.dist), multisite (phpunit-multisite.xml.dist), golden master and
# the AJAX actions (group ajax, left out of the default run by WordPress).
# Each part writes build/coverage/parts/<part>.cov and the fingerprint of the source
# files (<part>.cov.fp). A part can be run again alone (make coverage-multisite) and then
# merged with make coverage-report, as long as the source files did not change after the
# other parts were run: bin/merge-coverage.php refuses parts with another fingerprint.
#   make coverage                          HTML report in build/coverage/html
#   make coverage COVERAGE_FORMAT=html,clover
#   make coverage COVERAGE_KEEP_GOING=true  report also if some tests fail
# COVERAGE_ENV selects the coverage driver (Xdebug by default; with PCOV: COVERAGE_ENV=).
COVERAGE_DIR ?= build/coverage
COVERAGE_FORMAT ?= html
COVERAGE_ENV ?= XDEBUG_MODE=coverage
COVERAGE_KEEP_GOING ?= false
COVERAGE_PARTS_DIR = $(COVERAGE_DIR)/parts

coverage: coverage-default coverage-multisite coverage-golden coverage-ajax coverage-report

coverage-default:
	@mkdir -p $(COVERAGE_PARTS_DIR)
	@rm -f $(COVERAGE_PARTS_DIR)/default.cov.fp
	fp=$$($(PHP) bin/merge-coverage.php --fingerprint) && \
	{ $(COVERAGE_ENV) $(PHP) vendor/bin/phpunit --coverage-php $(COVERAGE_PARTS_DIR)/default.cov || $(COVERAGE_KEEP_GOING); } && \
	echo "$$fp" > $(COVERAGE_PARTS_DIR)/default.cov.fp

coverage-multisite:
	@mkdir -p $(COVERAGE_PARTS_DIR)
	@rm -f $(COVERAGE_PARTS_DIR)/multisite.cov.fp
	fp=$$($(PHP) bin/merge-coverage.php --fingerprint) && \
	{ $(COVERAGE_ENV) $(PHP) vendor/bin/phpunit -c phpunit-multisite.xml.dist --coverage-php $(COVERAGE_PARTS_DIR)/multisite.cov || $(COVERAGE_KEEP_GOING); } && \
	echo "$$fp" > $(COVERAGE_PARTS_DIR)/multisite.cov.fp

coverage-golden:
	@mkdir -p $(COVERAGE_PARTS_DIR)
	@rm -f $(COVERAGE_PARTS_DIR)/golden.cov.fp
	fp=$$($(PHP) bin/merge-coverage.php --fingerprint) && \
	{ $(COVERAGE_ENV) $(PHP) vendor/bin/phpunit --group golden-master --coverage-php $(COVERAGE_PARTS_DIR)/golden.cov || $(COVERAGE_KEEP_GOING); } && \
	echo "$$fp" > $(COVERAGE_PARTS_DIR)/golden.cov.fp

coverage-ajax:
	@mkdir -p $(COVERAGE_PARTS_DIR)
	@rm -f $(COVERAGE_PARTS_DIR)/ajax.cov.fp
	fp=$$($(PHP) bin/merge-coverage.php --fingerprint) && \
	{ $(COVERAGE_ENV) $(PHP) vendor/bin/phpunit --group ajax --coverage-php $(COVERAGE_PARTS_DIR)/ajax.cov || $(COVERAGE_KEEP_GOING); } && \
	echo "$$fp" > $(COVERAGE_PARTS_DIR)/ajax.cov.fp

coverage-report:
	$(PHP) bin/merge-coverage.php --format=$(COVERAGE_FORMAT) --output=$(COVERAGE_DIR) $(COVERAGE_ARGS) $(wildcard $(COVERAGE_PARTS_DIR)/*.cov)

coverage-clean:
	rm -rf $(COVERAGE_DIR)

.PHONY: coverage coverage-default coverage-multisite coverage-golden coverage-ajax coverage-report coverage-clean

# Public Suffix List: regenerates src/data/public-suffix-list.php (needs the intl extension).
psl:
	$(PHP) bin/update-psl.php

.PHONY: psl

# Psalm is used only for the taint analysis (psalm.xml.dist); like PHPBench it is a phar outside composer.
# The phar must be in a path without spaces: Psalm validates psalm.xml.dist against the schema inside
# the phar, and libxml cannot load it from a phar:// path with spaces ("DOMDocument::schemaValidate():
# Invalid Schema"). Hence the phar is kept in the cache of the user, not in tools/ (the folder of the
# repository can have spaces). Choose another place with PSALM=... (without spaces).
PSALM_VERSION ?= 7.57.0
PSALM ?= $(HOME)/.cache/no-unsafe-inline/psalm-$(PSALM_VERSION).phar
PSALM_ARGS ?=

$(PSALM):
	@case "$(PSALM)" in *" "*) echo "PSALM must be a path without spaces: $(PSALM)"; exit 1;; esac
	@mkdir -p "$(dir $(PSALM))"
	curl -fsSL -o "$(PSALM)" https://github.com/vimeo/psalm/releases/download/$(PSALM_VERSION)/psalm.phar

psalm-taint: $(PSALM)
	$(NO_XDEBUG) $(PHP) -d memory_limit=4G "$(PSALM)" -c psalm.xml.dist --taint-analysis --use-baseline=psalm-baseline.xml --no-cache $(PSALM_ARGS)

psalm-taint-all: $(PSALM)
	-$(NO_XDEBUG) $(PHP) -d memory_limit=4G "$(PSALM)" -c psalm.xml.dist --taint-analysis --ignore-baseline --no-cache $(PSALM_ARGS)

phpcs-security:
	-vendor/bin/phpcs -n --ignore-annotations --standard=WordPress --extensions=php \
		--sniffs=WordPress.Security.EscapeOutput,WordPress.Security.ValidatedSanitizedInput,WordPress.Security.NonceVerification,WordPress.Security.SafeRedirect,WordPress.DB.PreparedSQL,WordPress.DB.PreparedSQLPlaceholders \
		no-unsafe-inline.php uninstall.php src admin public includes mu-plugin --ignore=src/data/

.PHONY: psalm-taint psalm-taint-all phpcs-security
