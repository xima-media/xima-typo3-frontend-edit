# AGENTS.md

Guidance for coding agents working in this repository.

## Project overview

`xima/xima-typo3-frontend-edit` is a TYPO3 extension (`xima_typo3_frontend_edit`) that adds edit buttons to content elements in the frontend, so editors can jump into backend editing without leaving the frontend context.

- PHP: `~8.2 || ~8.3 || ~8.4 || ~8.5 || ~8.6`
- TYPO3: `^13.4 || ^14.0`
- Namespace: `Xima\XimaTypo3FrontendEdit\` maps to `Classes/`

## Structure

- `Classes/Middleware/`: `ToolRendererMiddleware` injects JavaScript and CSS into HTML responses for logged-in backend users
- `Classes/Controller/`: `AjaxController` with the toggle, edit information and move (drag and drop) endpoints
- `Classes/Service/`: menu generators and button builders, `SettingsService`, `BackendUserService`, `UrlBuilderService`, `IconService`, `FlashMessageService`, `ResourceRendererService`, `Content/ContentMoveService`
- `Classes/Event/`: PSR-14 events `FrontendEditDropdownModifyEvent` and `FrontendEditPageDropdownModifyEvent`
- `Classes/EventListener/ContentElementMarkerEventListener.php`: wraps rendered `tt_content` records in HTML comment markers for the site setting `frontendEdit.markerBasedDetection`. The TypoScript condition in `Configuration/Sets/XimaTypo3FrontendEdit/setup.typoscript` gates it, so backend users get their own page cache entries. The listener itself must never check the backend user
- `Classes/ViewHelpers/`: `xfe:editable`, `xfe:data`, `xfe:columnTarget`. Their output lands in the page cache, so each one checks `SettingsService::isEnabledInRenderingContext()`: frontend edit is only on when the site includes the site set, which also ships the TypoScript condition that splits the page cache for backend users
- `Classes/EventListener/`, `Classes/Repository/`, `Classes/Enumerations/`, `Classes/Template/`, `Classes/Utility/`
- `Configuration/`: `RequestMiddlewares.php`, `JavaScriptModules.php`, `Sets/XimaTypo3FrontendEdit/`
- `Resources/`: templates, language files, public assets
- `Tests/Unit/`, `Tests/Functional/`: PHPUnit suites
- `Tests/Playwright/`: end-to-end tests of the JavaScript integration chain
- `Tests/CGL/`: isolated Composer project with code style, static analysis and migration tooling. Its `composer.lock` is committed and updated by Renovate, so tool releases only reach CI through a Renovate PR
- `Documentation/`: official TYPO3 documentation (RST, rendered into `.Build/docs` with `composer docs` through `docker-compose.yml`). `Documentation-GENERATED-temp/` is a git-ignored leftover of other render tools
- `.ddev/`: DDEV setup with TYPO3 13 and 14 instances

## Development commands

```bash
ddev start
ddev composer install
ddev install all               # or 13, 14
ddev 13 typo3 cache:flush      # TYPO3 commands per version
```

## Testing

```bash
composer test                  # unit + functional, no coverage driver needed
composer test:unit             # phpunit.xml, no TYPO3 bootstrap
composer test:functional       # phpunit.functional.xml, real TYPO3 on SQLite
composer test:coverage         # both suites, merged with phpcov into .Build/coverage
vendor/bin/phpunit --filter <name>
```

- Functional tests need `ext-intl`, so run them inside DDEV
- `test:coverage` needs a coverage driver (pcov or Xdebug). `ddev composer` always runs with `XDEBUG_MODE=off`
- Unit tests use `konradmichalik/ttt`, registered as PHPUnit extension in `phpunit.xml`. Set global state (`$GLOBALS`, TCA, environment variables, time) through ttt attributes, not by hand. Both PHPUnit configs fail on warnings and risky tests. Functional tests use SQLite unless `typo3DatabaseDriver` is set in the environment
- E2E tests need an installed TYPO3 instance (`ddev install 13` or `14`):

```bash
ddev exec -d /var/www/html/Tests/Playwright npm install
ddev exec -d /var/www/html/Tests/Playwright npx playwright install --with-deps chromium
ddev exec -d /var/www/html/Tests/Playwright npx playwright test
```

- CI (`.github/workflows/tests.yml`, reusable workflow) runs PHP 8.2 to 8.6 against TYPO3 13.4 and 14.3 with highest and lowest dependencies

## Code style and static analysis

Tools live in `Tests/CGL/` and run through `ddev cgl` (or `composer cgl`):

```bash
ddev cgl lint                  # composer, editorconfig, language, php, typoscript
ddev cgl fix
ddev cgl sca                   # PHPStan level 8 on Classes, Configuration and tests
ddev cgl sca:php:typo3-13      # the same against the lowest TYPO3 major (phpstan.typo3-13.neon)
ddev cgl migration             # Rector
ddev cgl analyze               # composer-dependency-analyser
```

- Individual targets: `lint:php`, `lint:composer`, `lint:editorconfig`, `lint:language`, `lint:typoscript`
- Config files: `Tests/CGL/phpstan.neon`, `Tests/CGL/phpstan.typo3-13.neon`, `Tests/CGL/phpstan-baseline.neon`, `Tests/CGL/.php-cs-fixer.php`, `Tests/CGL/rector.php`, `Tests/CGL/composer-dependency-analyser.php`
- `declare(strict_types=1)` in every PHP file
- PHP CS Fixer with `konradmichalik/php-cs-fixer-preset` generates the license header, run `ddev composer cgl fix:php`
- PHPStan with `konradmichalik/phpstan-typo3-preset`, level 8. Exceptions go below the marked line in `phpstan.neon` with a comment, the baseline is for existing code only and must not grow with new code
- The lock resolves TYPO3 14. CI runs PHPStan a second time against TYPO3 13.4 (`sca-typo3-script` in `cgl.yml`). Code that only exists on one major (`Classes/Utility/Compatibility/`) needs scoped ignores in `phpstan.typo3-13.neon`
- Dead code detection (`shipmonk/dead-code-detector` with `konradmichalik/phpstan-typo3-dead-code`) runs inside `sca`. Usages in tests do not count. Public API that nothing in the repository calls needs `@api`
- The ttt rule `ttt.directGlobalState` flags direct changes of `$GLOBALS`, `putenv()` and singletons in tests. Use the ttt attribute instead
- Read the current time from the injected `Context`. `time()`, `date()` without a timestamp and `new DateTimeImmutable()` without an argument are disallowed in `Classes/`
- Exception codes are checked by `konradmichalik/phpstan-exception-codes`: every `throw` needs a code between `1000000000` and `2147483647`, and a code is thrown in one place only
- Rector migrates to the lowest supported PHP and TYPO3 versions and skips `GeneralUtilityMakeInstanceToConstructorPropertyRector`, `Classes/` keeps its `makeInstance()` calls
- `composer-dependency-analyser` is the only dependency check. Exceptions in `composer-dependency-analyser.php` carry a comment
- CI runs the CGL workflow (`.github/workflows/cgl.yml`) on pushes to `main` and on pull requests

## Git workflow

- Commit format: `<type>: <description>` with type one of `feat`, `fix`, `refactor`, `docs`, `test`, `chore`, `perf`, `ci`
- The type is mandatory on commits and on PR titles. `.github/workflows/pr-labels.yml` turns it into a label and `.github/release.yml` sorts the generated release notes by it: `feat` and `perf` are Improved, `fix` is Fixed, `docs` is Documentation, `chore(deps)` is Dependencies, the rest is Changed. The scope `security` (`fix(security):`) marks a security fix, a `!` (`feat!:`) a breaking change
- Do not add co-author trailers
- Run lint, static analysis and tests before opening a pull request
