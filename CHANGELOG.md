# Changelog

All notable changes to `laravel-email-composer` will be documented in this file.

## v1.0.0 - 2026-12-23

First stable release. Compose translatable emails from templates, send them
through review and approval, and deliver them with one queued job per recipient.

### Added

- Draft workflow: draft, under review, approved, sending, sent, cancelled.
- Database and file templates with `[[ placeholder ]]` tokens, sanitized and CSS-inlined.
- Global theme with light and dark modes and a logo.
- Translatable subjects and placeholders, with per-recipient locale.
- Signed review links for reviewers without an account, with feedback.
- Audiences: all recipients, a list, or a selection.
- CSV import from the command line or the panel.
- Rate limits per minute, hour, day, month or custom window.
- Delivery report with failures, retry, cancel and resume.
- View in browser, unsubscribe, and one-click `List-Unsubscribe` headers.
- Filament 5 plugin in English and Spanish.
- `email-composer:install`, `email-composer:import-recipients` and `email-composer:queue-sends` commands.

### Requirements

- PHP 8.4 or later, Laravel 12.4+ or 13.
- SQLite, MySQL or Postgres.
- Filament 5.10+ for the optional panel plugin.
- A queue worker and Laravel's scheduler.

### Setup

- Register an ability resolver. Every policy denies until you do.
