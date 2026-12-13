# Benchmarks and golden master

Tools to measure the cost of the plugin on a page and to verify that changes made
for performance do not change its output.

Everything runs on the host (not in the docker container), with PHP >= 8.1 for
PHPBench, against the same WordPress test library and database used by PHPUnit
(`WP_TESTS_DIR`). Choose the PHP binary with `PHP=...` (e.g.
`make golden PHP=/usr/lib64/php8.4/bin/php`).

The make targets run with `XDEBUG_MODE=off`: Xdebug in any other mode (coverage,
develop, debug) slows PHP down several times. Counters and golden master do not
depend on it, times do. `run-counts.php` records the Xdebug mode in the results
and warns when it is active; PHPBench turns it off in its workers anyway. The plugin tables and options created by the benchmarks are
dropped when each process ends, so they do not interfere with the tests.

### Database of the benchmarks

With the default `innodb_flush_log_at_trx_commit = 1` every commit waits for the disk.
The pipeline writes to the database many times a page, and on some machines (laptops,
SSDs with power saving, copy-on-write filesystems) these waits sometimes stall a whole
iteration for seconds: a single iteration ten times slower than the others is enough to
make the rstdev meaningless. On the database instance used by the tests set:

    [mysqld]
    innodb_flush_log_at_trx_commit = 2

(or `SET GLOBAL innodb_flush_log_at_trx_commit = 2;`, until the server restarts) and
check it with `SELECT @@innodb_flush_log_at_trx_commit;`. The setting trades the
durability of the last second of transactions for speed: use it only on the test
instance, never on a production database. It does not change counters or golden
master.

If PHPBench reports `xdebug ✔`, the extension is loaded even if its mode is off; it
still slows PHP down a little. For the best figures use a PHP binary that does not
load Xdebug, and in any case the same binary for baseline and candidate.

## Scenarios

`Nunil_Bench_Runner::scenarios()` combines:

- **pages**: `index_1` (tests/test-Nunil_Capture/index_1.html) and three generated
  pages, `small`, `medium`, `large` (see `Nunil_Bench_Fixtures::PAGES`), with style
  attributes (many repeated), event handlers, inline scripts and styles, external
  resources;
- **configurations**: `protect-nonce`, `protect-sha256`, `protect-capture`,
  `test-policy` (see `Nunil_Bench_Fixtures::CONFIGS`); the options that matter are
  set explicitly, so the results do not depend on the defaults of the plugin;
- **database**: 300 or 2000 rows in inline_scripts (half of them in event_handlers),
  with families of scripts grouped in clusters, part whitelisted, part not;
- **persistent models**: on disk (`warm`) or missing (`cold`, protect-nonce only).

Pages and rows are generated from a fixed seed. The pages contain contents equal to
rows of the database, new variants of the same families and unknown contents.

Each run simulates a request on a site without a persistent object cache: the object
cache and the wpdb table metadata are emptied, the deferred jobs (Fibers) are run as
the mu-plugin does. Random values (nonce, ids, classes) are made reproducible through
the `no_unsafe_inline_generate_nonce` filter.

The modification times of the tables are frozen: the plugin compares them, with a
resolution of one second, with the time of the persistent models, so the number of
models saved would otherwise depend on the clock.

## Level 1: counters (deterministic)

    make bench-counts                      # writes tests/benchmark/results/<commit>-<parser>-counts.json
    make bench-compare-counts OLD=... NEW=...

Counters: SQL queries on the plugin tables and on the other tables (select, write,
metadata), calls to `update_option()`, writes of the persistent models. They do not
depend on the machine and are reproducible: two runs of the same code give the same
numbers. `compare-counts.php` also checks that the hashes of the HTML and of the CSP
header are unchanged, and exits with 1 if they are not. The time in these files is a
single run and only indicative.

## Phases of the pipeline

    make bench-phases                      # scenarios without capture, 5 runs each
    make bench-phases FILTER=large RUNS=10

`profile-phases.php` measures, for every scenario, the whole request (as PipelineBench)
and the phases of the manipulation repeated on the same data: construction (rows of the
database and models), parsing, manipulation and, inside it, the time spent in `predict()`
of the classifiers, measured wrapping them (the code of the plugin does not change).
It prints the median of the runs. It tells where the time goes, not whether a version is
faster than another: use PHPBench for that.

## Level 2: times (PHPBench)

    make bench-baseline     # on the baseline: runs and stores the results with tag "baseline"
    make bench              # on the candidate: runs and compares with "baseline"
    make bench BENCH_ARGS="--variant='large'"     # a subset of scenarios

Iterations farther than 10% from the mean are run again (`--retry-threshold`, change it
with `BENCH_RETRY=...`; `BENCH_RETRY=` (empty) turns it off).

PHPBench is used as a phar (`tools/phpbench.phar`, downloaded by make, ignored by
git), not as a composer dependency: composer.json pins the platform to PHP 7.4,
PHPBench needs PHP >= 8.1.

- `PipelineBench`: the whole pipeline on a page; 1 rev, 15 iterations, every iteration
  in a new process with a freshly seeded database (the pipeline can write to it).
- `LookupBench`: the lookups done for every element (classification by cluster,
  lookup by hash, lookup of external resources) with 300, 2000 and 5000 rows. They call
  private methods: when a method changes, adapt the call and keep the subject name.

Protocol: same machine, same PHP binary, Xdebug off, database set up as above, AC
power and CPU governor `performance`; run baseline and candidate alternately (A/B/A/B)
when the difference is small. Compare the modes (`Mo`), which a stray iteration does
not move. A difference counts if it is above 5% and above twice the higher rstdev of
the two runs; when in doubt, compare the raw samples (`--dump-file`). Repeat with every HTML parser that matters (PHP 8.3 and PHP 8.4).
Timings are not committed: they belong to the machine they were measured on.

## Golden master

    make golden             # checks the output against tests/benchmark/golden/<parser>.json
    make golden-update      # regenerates it

The output depends on the HTML parser (`PHP_DOM_HTMLDOC` on PHP >= 8.4, otherwise
`IVOPETKOV` or `MASTERMINDS` depending on libxml), so there is a file for each parser;
a scenario without a recorded hash is skipped. Generate the missing files on the
baseline. Changes made for performance must keep the golden master green; changes that
modify the output on purpose regenerate it in a dedicated commit.
