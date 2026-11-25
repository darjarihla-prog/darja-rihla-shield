# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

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
