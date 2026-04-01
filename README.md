# Eva Event Signup Plugin

Production-ready WordPress plugin that adds a clean event landing + signup form via shortcode.

## Features

- Shortcode: `[eva_event_signup]`
- Server-side validation and sanitization
- Capacity enforcement by total participants
- When capacity is full, form switches to newsletter-only mode
- Admin stop switch to pause submissions instantly
- Newsletter opt-in checkbox (unchecked by default)
- Brevo API integration (server-side only; API key never exposed)
- Admin dashboard with totals, list table, CSV export, and delete-all action
- Manual reminder send from admin to selected newsletter subscribers via Brevo template
- Lightweight frontend assets loaded only when shortcode is rendered

## Installation

1. Copy `eva-event-signup` into `wp-content/plugins/`.
2. Activate **Eva Event Signup** from WordPress admin.
3. Go to **Tools > Eva Event** to configure settings.
4. Add shortcode `[eva_event_signup]` to any page/post.

## Local WordPress via Docker

For local manual QA, you can run WordPress + MySQL with Docker Compose on a non-default port.

From repository root:

```bash
cp .env.example .env
docker compose up -d
```

Open:

- WordPress: `http://localhost:8088` (or your `WP_PORT` value)
- MySQL for tests: `127.0.0.1:3308` (or your `WP_DB_PORT` value)

The plugin source in `eva-event-signup/` is mounted directly into the container at:

- `/var/www/html/wp-content/plugins/eva-event-signup`

Useful commands:

```bash
docker compose logs -f wordpress
docker compose down
docker compose down -v
```

If the DB volume already existed before adding test DB init scripts, run `docker compose down -v` once to recreate it with the test database.

## Configuration

In **Tools > Eva Event**, configure:

- Enable/disable submissions
- Capacity (max total participants)
- Max participants per submission
- Event title + short description
- Admin notification email (receives a summary for each new signup)
- Brevo API key
- Brevo List ID
- Brevo Reminder Template ID (for manual reminder sends from admin)
- Double opt-in toggle

You can also use the **Etichette frontend** tab to customize all main landing/form labels without editing code.

Default event copy is configured for **Eva Caffè Roastery Open Day**.

## Brevo Setup

1. Create or identify the target list in Brevo.
2. Generate an API key in Brevo account settings.
3. Paste API key + list ID in plugin settings.
4. Keep newsletter checkbox optional; event signup works without opt-in.

When event capacity is reached, the participant field is hidden, a dedicated "event complete" message is shown, and the submit button switches to a newsletter CTA so users can leave their email to be notified about the next event.

### Double opt-in note

Brevo double opt-in usually requires the dedicated confirmation endpoint and email template configuration. This plugin stores the toggle and currently uses the standard contact creation endpoint by default. The code logs a debug note when toggle is enabled and falls back gracefully.

## GDPR note

- Newsletter consent checkbox is **not pre-checked** during normal signup.
- In full-capacity mode the newsletter checkbox is pre-checked and required, because the flow becomes "newsletter updates only".
- Event signup is separate and does not require marketing consent.
- Store and use submitted data according to your privacy policy and local requirements.

## Build assets

Run from plugin root:

```bash
./build.sh
```

This command:

1. Installs dependencies if missing
2. Builds/minifies frontend JS/CSS into `assets/dist`
3. Creates `eva-event-signup-{version}.zip` for deployment

## Automated tests

Tests are run from the repository root (one level above `eva-event-signup/`).

### 1) Install test dependencies

```bash
composer install
```

### 2) Install WordPress test library/core (first run)

```bash
./tests/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]
```

Docker-based example (recommended for this repository):

```bash
./tests/install-wp-tests.sh eva_event_wp_test eva_event_user eva_event_pass 127.0.0.1:3308
```

With `.env` in place, you can also run without arguments (defaults to Docker values):

```bash
./tests/install-wp-tests.sh
```

Set `WP_TESTS_DIR` if your test library is in a custom location.

### 3) Run full suite

```bash
vendor/bin/phpunit
```

### 4) Run a single test file

```bash
vendor/bin/phpunit tests/integration/SignupEndpointTest.php
```

### 5) Run a single test method

```bash
vendor/bin/phpunit --filter test_enforces_capacity_based_on_sum_of_participants
```

Test dependencies and test files are excluded from the production zip bundle.

## Shortcode

```text
[eva_event_signup]
```
