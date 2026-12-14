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
	@echo "  bundle: Builds the vendor in production mode and generates the distributable zip file (perfecty-push-notifications.zip)"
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
	@echo "  browser-test: Checks the injected scripts in headless Chromium (Node.js and Playwright)"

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
# headless Chromium. Needs Node.js, npm install and npx playwright install chromium
# (or NUNIL_CHROME=/path/to/chrome to use an installed Chrome).
browser-test:
	$(NO_XDEBUG) WP_TESTS_SKIP_INSTALL=1 $(PHP) tests/browser/build-pages.php
	node tests/browser/run.cjs

.PHONY: golden golden-update bench-counts bench-compare-counts bench-baseline bench bench-phases browser-test

# Public Suffix List: regenerates src/data/public-suffix-list.php (needs the intl extension).
psl:
	$(PHP) bin/update-psl.php

.PHONY: psl
