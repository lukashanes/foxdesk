# Self-hosted critical-path tests

Use a disposable MariaDB instance bound to 127.0.0.1 on a non-default port, with
a local root account and an empty password. The tests use randomly named
databases and drop them in cleanup. Stop the database server after the run.

Set FOXDESK_TEST_DB_PORT to the instance port and run the integration suites.

    php tests/critical-paths-integration-test.php
    node --test tests/critical-installer.test.js

Set PHP_BIN for the installer suite if PHP is outside PATH. The suite starts
its own loopback-only PHP server and removes its temporary files in cleanup.
The sample accounts use reserved example.test addresses. The runtime test
disables email notifications and the installer verifies their default state.

## PHP line coverage

With Xdebug loaded, enable coverage mode and set auto_prepend_file to the
absolute path of tests/support/critical-coverage.php in the PHP configuration.
Use the same PHP and Xdebug options for the CLI and HTTP server. Set
FOXDESK_COVERAGE_DIR to an empty directory before the baseline run. Set
FOXDESK_COVERAGE_ROOT to the application root when serving a disposable copy.
Collect the existing PHP tests and any PHP requests made by the existing
browser and HTTP tests, including installer setup. Record unavailable or
failing suites with the results.

Set FOXDESK_COVERAGE_DIR to a second empty directory and run the two commands
above against the same application revision and an equivalent disposable
database instance. Use this command to compare the two snapshot sets.

    node tests/critical-coverage.cjs BASELINE_DIR ADDED_TESTS_DIR

The report combines hits on unique executable lines in seven PHP files.
It compares the baseline with the union of baseline and added hits, using
the same denominator for both. The total is weighted by executable-line
count. The command exits with code 1 for a gain below 10 percentage points.
