# Contributing to FoxDesk

This repository contains the self-hosted edition of FoxDesk. Contributions to
tickets, client work, reporting, mail, API integrations, localization, and
self-hosted installation and maintenance are welcome.

- Search [Discussions](https://github.com/lukashanes/foxdesk/discussions) and
  [Issues](https://github.com/lukashanes/foxdesk/issues) before starting work.
- Use Discussions for questions and proposals. For reproducible bugs, include
  the FoxDesk version, deployment method, steps, and expected behavior.
- Use [private reporting](SECURITY.md) for suspected vulnerabilities.

## Set up a local checkout

Fork the repository and start a topic branch from `main`. Follow the
[Compose source-build instructions](docs/DOCKER.md#build-from-source) or the
[PHP installation guide](INSTALL.md). Use a disposable database and fictional
records. Keep production credentials and customer data out of code, logs,
fixtures, and screenshots.

Install JavaScript tooling with `npm ci`. The
[test workflow](.github/workflows/tests.yml) uses Node.js 20 and PHP 8.2.
Shell-based PHP checks use `bin/run-php.sh`, which accepts `PHP_BIN` for a PHP
CLI outside `PATH`. On Windows, use a shell with `sh` available for those
checks.

FoxDesk's router is `index.php`. Page controllers are in `pages/`, shared
PHP modules are in `includes/`, and browser code is in `assets/js/`.
The `tests/` directory contains PHP and JavaScript contracts and Playwright
browser flows.

## Change code and run the relevant checks

| Change | Checks and source files |
| --- | --- |
| Documentation | Run `npm run test:docs` and follow the modified steps with a fresh local setup where applicable. |
| PHP behavior | Run the relevant checks in `package.json`. Common checks include `npm run test:shared-behavior` and `npm run test:core-parity`. |
| CSS | Edit the root `theme.css`, run `npm run build:css` and `npm run test:css-build`. `assets/css/theme.min.css` is generated. |
| Application copy or layout | Follow the [localization guide](docs/LOCALIZATION.md) and run `npm run test:i18n`. Edit `locales/catalogs/` for copy changes. The PHP locale files in `includes/lang/` are generated. |

For new application copy, start in `locales/catalogs/en.json`, add reviewed
translations as described in [AGENTS.md](AGENTS.md), then run
`npm run i18n:sync-drafts` and `npm run i18n:build`.

For UI changes, check the actual flow on desktop and at 390 px with
populated fictional data. Check light and dark mode where relevant and include
before and after screenshots. See the [screenshot workflow](docs/screenshots/README.md).

## Submit a pull request

Keep the change focused. Explain the problem and the user-visible result,
link the relevant issue or discussion, and list the checks you ran and any
remaining gaps. Add or update regression coverage where the behavior changes.
See the [pull request template](.github/PULL_REQUEST_TEMPLATE.md) and
[code of conduct](CODE_OF_CONDUCT.md).

Contributions are licensed under the
[GNU Affero General Public License, version 3](LICENSE.md).
