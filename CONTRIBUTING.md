# Contributing

Thank you for considering contributing to this project! Every contribution is welcome and helps improve the quality of the project. To ensure a smooth process and maintain high code quality, please follow the steps below.

## Requirements

- [DDEV](https://ddev.readthedocs.io/en/stable/)

## Preparation

```bash
# Clone repository
git clone https://github.com/xima-media/xima-typo3-frontend-edit.git
cd xima-typo3-frontend-edit

# Start the project with DDEV
ddev start

# Install dependencies
ddev composer install
```

## Run linters

```bash
# All linters
ddev composer cgl lint

# Specific linters
ddev composer cgl lint:composer
ddev composer cgl lint:editorconfig
ddev composer cgl lint:language
ddev composer cgl lint:php
ddev composer cgl lint:typoscript

# Fix all CGL issues
ddev composer cgl fix

# Fix specific CGL issues
ddev composer cgl fix:composer
ddev composer cgl fix:editorconfig
ddev composer cgl fix:php
```

## Run static code analysis

```bash
# All static code analyzers
ddev composer cgl sca

# Specific static code analyzers
ddev composer cgl sca:php

# Composer dependency analysis
ddev composer cgl analyze
```

## Run migrations

```bash
# Rector, dry run first
ddev exec composer -d Tests/CGL migration:rector -- --dry-run
ddev composer cgl migration
```

## Run tests

```bash
# Unit and functional tests
ddev composer test

# Unit tests
ddev composer test:unit

# Functional tests
ddev composer test:functional

# Full suite with code coverage
ddev composer test:coverage
```

Functional tests run on SQLite unless `typo3DatabaseDriver` is set in the environment. Code coverage needs a coverage driver (pcov or Xdebug), and `ddev composer` always runs with `XDEBUG_MODE=off`.

## TYPO3 Setup

For testing the extension, you need to set up the TYPO3 instances.

```bash
# Install all TYPO3 versions, which are supported by the extension
ddev install all

# Or install specific TYPO3 versions
ddev install 13
ddev install 14

# Open the overview page
ddev launch

# Run TYPO3 specific commands
ddev 14 typo3 cache:flush
ddev all typo3 database:updateschema
```

## Run E2E tests (Playwright)

E2E tests live in `Tests/Playwright/` and run against an installed TYPO3 instance (see "TYPO3 Setup" above).

```bash
# Install once
ddev exec -d /var/www/html/Tests/Playwright npm install
ddev exec -d /var/www/html/Tests/Playwright npx playwright install --with-deps chromium

# Run the suite (targets TYPO3 13 by default)
ddev exec -d /var/www/html/Tests/Playwright npx playwright test

# Target TYPO3 14 instead
ddev exec -d /var/www/html/Tests/Playwright env TYPO3_VERSION=14 npx playwright test
```

## Submit a pull request

After completing your work, **open a pull request** and provide a description of your changes. Ideally, your PR should reference an issue that explains the problem you are addressing.

All mentioned code quality tools will run automatically on every pull request. For more details, see the relevant [workflows][1].

[1]: .github/workflows
