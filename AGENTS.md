# AGENTS.md

Operational guide for coding agents working in this repository.

## Scope and Project Layout

- Main code lives in `eva-event-signup/`.
- WordPress plugin bootstrap: `eva-event-signup/eva-event-signup.php`.
- PHP domain logic: `eva-event-signup/includes/*.php`.
- Frontend source assets: `eva-event-signup/assets/src/*`.
- Built frontend assets: `eva-event-signup/assets/dist/*`.
- Build scripts: `eva-event-signup/package.json`, `eva-event-signup/build.sh`.

## Rule Files

- `.cursor/rules/`: not present.
- `.cursorrules`: not present.
- `.github/copilot-instructions.md`: not present.
- If any of the above are added later, treat them as highest-priority repository instructions.

## Environment and Runtime

- This is a WordPress plugin codebase (PHP + minimal JS/CSS).
- Minimum declared versions in plugin header:
  - WordPress: `6.0+`
  - PHP: `7.4+`
- JS is plain browser JS (no framework runtime).

## Build, Lint, and Test Commands

Run commands from `eva-event-signup/` unless specified.

### Local WordPress (Docker Compose)

Run from repository root (`eva-event-signup-plugin/`):

```bash
cp .env.example .env
docker compose up -d
docker compose logs -f wordpress
docker compose down
```

- WordPress runs on non-default port `8088` by default (`WP_PORT` in `.env`).
- MySQL is exposed on `3308` by default for PHPUnit (`WP_DB_PORT` in `.env`).

### Install/build assets

```bash
npm install
npm run build
```

### Build JS only

```bash
npm run build:js
```

### Build CSS only

```bash
npm run build:css
```

### Full production package (build + zip)

```bash
./build.sh
```

### PHP syntax lint (single file)

```bash
php -l includes/class-ajax.php
```

### PHP syntax lint (all plugin PHP files)

```bash
php -l eva-event-signup.php && \
php -l includes/helpers.php && \
php -l includes/class-db.php && \
php -l includes/class-brevo.php && \
php -l includes/class-shortcode.php && \
php -l includes/class-ajax.php && \
php -l includes/class-plugin.php && \
php -l includes/class-admin.php
```

## Tests (PHPUnit + WP integration)

Run test commands from repository root (`eva-event-signup-plugin/`).

### Install test dependencies

```bash
composer install
```

### Install WordPress test framework (first run)

```bash
./tests/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]
```

Docker-based default example:

```bash
./tests/install-wp-tests.sh eva_event_wp_test eva_event_user eva_event_pass 127.0.0.1:3308
```

If `.env` is present, `./tests/install-wp-tests.sh` can run with no arguments and uses Docker defaults.

Set `WP_TESTS_DIR` if needed when running tests.

### Run all tests

```bash
vendor/bin/phpunit
```

### Run a single test file

```bash
vendor/bin/phpunit tests/integration/SignupEndpointTest.php
```

### Run a single test method

```bash
vendor/bin/phpunit --filter test_enforces_capacity_based_on_sum_of_participants
```

## Tests: Scope and Strategy

- Prefer integration tests for WordPress-coupled behavior (REST, `$wpdb`, options, transients, `wp_mail`).
- Keep helper function tests in same PHPUnit suite.
- Mock external APIs (Brevo) via WordPress HTTP filters (`pre_http_request`).
- Never call real third-party APIs during test runs.
- Ensure each test cleans up plugin DB rows and temporary options/transients.

## Production packaging and tests

- Test dependencies/files must not ship in production zip bundles.
- Current `build.sh` excludes `vendor/`, `tests/`, `composer.*`, and `phpunit.xml*` when packaging.

## Manual QA Checklist (Required Before Finalizing)

- Activate plugin without PHP warnings/fatal errors.
- Verify DB table creation on activation.
- Render shortcode `[eva_event_signup]` on a page.
- Submit valid form: success JSON and UI confirmation shown.
- Submit invalid form: friendly errors and no DB corruption.
- Verify capacity enforcement uses `SUM(participants)`.
- Verify stop switch blocks new submissions instantly.
- Verify newsletter unchecked by default and optional.
- Verify Brevo key never appears in frontend payload/source.
- Verify admin list, CSV export, and delete-all actions with nonce checks.

## Code Style Guidelines

### PHP style and structure

- Follow WordPress coding standards style (spacing, arrays, hooks, escaping).
- Guard every PHP file with:
  - `if ( ! defined( 'ABSPATH' ) ) { exit; }`
- Use `require_once` for plugin includes.
- Keep classes focused by responsibility (DB, admin, shortcode, API, integration).
- Prefer early returns to reduce nesting.
- Avoid clever abstractions; keep plugin code explicit and maintainable.

### Naming conventions

- Global functions: snake_case with `eva_event_` prefix.
- Classes: `EVA_Event_*` prefix and one concern per class file.
- Option keys/transients/actions: use `eva_event_*` prefix.
- CSS classes: `eva-event__*` style naming.

### Imports/dependencies

- No Composer autoloading currently; do not introduce it unless requested.
- No PHP namespaces currently; keep consistent unless a full refactor is requested.
- Use WordPress APIs over third-party dependencies.
- Keep frontend dependency-free (vanilla JS/CSS).

### Data validation and sanitization

- Sanitize all input as close as possible to entry points.
- Validate business rules after sanitization.
- Use appropriate WP sanitizers (`sanitize_email`, `sanitize_text_field`, `absint`, etc.).
- Escape all output (`esc_html`, `esc_attr`, `esc_url`, `esc_textarea`, etc.).

### Security and permissions

- Use nonce checks for admin actions and REST form submissions.
- Use capability checks for all admin/config/export/destructive actions.
- Never expose secrets (Brevo API key) to client-side code.
- Keep autoload disabled for options that are not needed on every request.
- Use rate limiting and honeypot checks on public submission endpoints.

### Database and SQL

- Use `$wpdb` with prepared statements whenever user input is involved.
- Use `dbDelta` for schema creation/changes.
- Keep table indexes aligned with query patterns (email/date lookups).
- Avoid destructive operations unless explicitly intended and nonce-protected.

### Error handling and observability

- Return user-friendly messages for expected failures.
- Use `WP_Error`/`WP_REST_Response` for structured failures.
- Log sensitive integration errors only when `WP_DEBUG` is true.
- Do not leak internal errors or credentials in API responses.

### JavaScript

- Keep JS minimal, framework-free, and progressively enhanced.
- Handle network and JSON parsing failures explicitly.
- Keep form UX accessible (status region, disabled submit during request).
- Do not use modern syntax that breaks stated support targets without transpilation strategy.

### CSS/UI

- Keep CSS small and scoped to plugin class names.
- Mobile-first layout with clear focus styles and readable contrast.
- Avoid CSS frameworks for this plugin.

## Change Management Expectations for Agents

- Make narrowly scoped edits that match existing architecture.
- Do not silently rename public hooks/options/shortcode identifiers.
- Update `README.md` when setup, behavior, or commands change.
- Rebuild `assets/dist/*` when `assets/src/*` changes.
- Prefer additive migrations over breaking changes for stored options/data.
