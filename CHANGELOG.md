# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [2.1.0] - 2026-12-30

### Added
* Read-only Apache `.htaccess` snippet in Security headers. Each header uses `Header unset`, `Header always unset` and `Header always set`, so duplicates do not pile up and static caches such as WP Fastest Cache can still receive the headers.
* Status notice that explains PHP header delivery versus webserver-level delivery.
* Optional `Content-Security-Policy-Report-Only` helper with presets for Google Fonts, Stripe, PayPal and analytics. Report-Only does not block requests. Off by default.
* AbuseIPDB key can be set with `DARJA_RIHLA_SHIELD_ABUSEIPDB_KEY` in `wp-config.php`. When the constant is defined, the admin field is locked and the secret is never shown.
* Optional REST index restriction for visitors who are not logged in. Off by default. Allowlisted namespaces include WooCommerce, Fluent Forms and Complianz, and the list is editable.
* Configurable log retention of 7, 14 or 30 days (default 30) and optional IP masking (last IPv4 octet, IPv6 `/64`).
* Suite event hook `darja_rihla_shield_event` for blocks, honeypot hits, decoy hits and login lockouts. Shield still works fully on its own.
* Shared parent menu `Darja Rihla Security` when Darja Rihla Watch is active. Standalone installs keep the existing top-level Shield menu.
* Health and Status summary, with settings grouped into Basic and Advanced.
* Standalone tests in `tests/test-drs.php` and GitHub Actions CI for `php -l` and the test suite.

### Changed
* Login lockouts are written to the log.
* Manual AbuseIPDB reports from the log are unavailable while IP masking is on. Automatic reports still use the live request IP.

## [2.0.1] - 2026-11-25

First public release. Version 2.0.0 was a private build for a single site and was never released publicly; 2.0.1 contains the same modules plus the fixes listed below.

### Fixed
* Fluent Forms 6 passes only its own fields to the validation filter. The plugin now also reads the raw submission, so the honeypot and token are seen and genuine submissions are no longer rejected.
* The REST users block now matches routes case-insensitively, like the WordPress REST server does (`/wp/v2/Users` was not blocked before).
* Login protection now runs after the core password check, so a lockout can no longer be bypassed with the correct password.
* The timing token no longer expires, so form HTML served from a page cache keeps working.
* Deprecated Fluent Forms hook names are no longer used, which also removes duplicate hidden fields.
* The hidden decoy link is no longer focusable with the keyboard.
* Log times use the site time zone instead of a fixed zone.

### Added
* Bot defense module: honeypot, signed timing token and minimum fill time for Fluent Forms and WPForms, `.top` link rule, editable disposable email domain list.
* Decoys: decoy user names, fake login path, hidden link with a random path per site, `robots.txt` rules and exclusion from speculative loading.
* Enumeration logging for `?author=` and the REST users endpoint.
* Optional temporary IP blocking on strong signals only, with an allowlist.
* Log with a 30-day automatic purge and data minimisation of query strings.
* Optional AbuseIPDB reporting and score lookup.
* Detection of overlapping login limiters: Solid / iThemes / Kadence Security, Wordfence, Limit Login Attempts Reloaded, AIOS, Loginizer, Shield Security, Defender.
* Warning when reverse proxy headers are present, and the `darja_rihla_shield_client_ip` filter.
* English source strings with a Dutch (nl_NL) translation.
* `uninstall.php` that removes settings, log table, cron job and transients.

## [2.0.0] - 2026-11-25

Private single-site build. Not released publicly.
