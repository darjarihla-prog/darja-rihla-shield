=== Darja Rihla Shield ===
Contributors: darjarihla
Tags: security, spam, honeypot, user enumeration, fluent forms
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Defensive security modules: hide user names, login limiting, security headers, admin hardening and bot defense for Fluent Forms and WPForms.

== Description ==

Darja Rihla Shield bundles a few focused, defensive modules behind one settings page and one log. Every module can be switched off on its own.

* **Hide user names:** 401 on the REST users endpoint for logged-out visitors, `?author=` and author archives redirect to the home page, user sitemaps and oEmbed author data removed.
* **Login protection:** limits failed logins per IP, generic error messages, lockouts always expire. Starts off when another security plugin with login limiting is active (Solid / iThemes / Kadence Security, Wordfence, Limit Login Attempts Reloaded, AIOS, Loginizer, Shield Security, Defender).
* **Security headers:** nosniff, SAMEORIGIN, a strict referrer policy and a minimal Permissions-Policy. Optional HSTS. Optional CSP Report-Only helper. Read-only Apache `.htaccess` snippet.
* **Harden admin:** no file editor, WordPress version hidden on core assets, XML-RPC disabled.
* **Bot defense:** honeypot, signed timing token, minimum fill time, `.top` link rule and a disposable email domain list for Fluent Forms and WPForms; decoy user names, a fake login path and a hidden link with a random path; enumeration logging; optional temporary IP blocking on strong signals; a log that is purged after 7, 14 or 30 days; optional AbuseIPDB reporting.

The plugin is defensive only. It observes, rejects and temporarily blocks requests to your own site and never contacts or attacks anyone else. AbuseIPDB is optional and off by default.

Fully translated into Dutch (nl_NL).

= Privacy =

The log stores IP address, time, event type, path, user agent and a short detail (such as a matched domain). Form contents are not stored. Entries are deleted after 7, 14 or 30 days (default 30). Optional IP masking is available. No data is sent anywhere unless you enable AbuseIPDB. Mention this processing in your privacy policy.

= Limitations =

* Page caches can serve old form HTML, which weakens the minimum fill time check. The honeypot, token signature and content rules still work.
* Only Fluent Forms and WPForms are covered.
* Headers sent from PHP do not reach pages served as static files by a cache plugin or host cache. Add them in `.htaccess` or your server configuration.
* Behind a reverse proxy or CDN, `REMOTE_ADDR` may be the proxy. Use the `darja_rihla_shield_client_ip` filter before enabling IP blocking.

== Installation ==

1. Upload the zip through Plugins > Add New Plugin > Upload Plugin, or unzip it into `wp-content/plugins/darja-rihla-shield/`.
2. Activate the plugin.
3. Open Darja Rihla Shield in the admin menu and review the modules.
4. Clear your page cache.

Emergency stop: rename `wp-content/plugins/darja-rihla-shield` to `darja-rihla-shield.off` over SFTP. WordPress deactivates the plugin and you can log in again.

== Frequently Asked Questions ==

= Does it replace a full security plugin? =

No. It is a small set of cheap, targeted defences. Keep WordPress, themes and plugins updated, use two-factor authentication and make backups.

= Will it lock me out? =

Lockouts and IP blocks always expire, logged-in administrators are never IP blocked, and the emergency stop above always works.

= Where do I report a security issue? =

Privately, through GitHub private vulnerability reporting on the project repository. See SECURITY.md.

== Screenshots ==

1. Settings page with module overview.
2. Log of intercepted attempts.

== Changelog ==

= 2.1.0 =
* Security-by-design and suite updates: `.htaccess` header snippet, AbuseIPDB key constant, optional REST index restriction, CSP Report-Only helper, configurable log retention, optional IP masking, suite event hook, shared menu with Watch, Health and Status card, tests and CI. See CHANGELOG.md.

= 2.0.1 =
* First public release. Includes fixes for Fluent Forms 6 validation, case-insensitive REST users blocking and login lockout order. See CHANGELOG.md for details.

== Upgrade Notice ==

= 2.1.0 =
Adds optional privacy, REST and header helpers. Existing defaults stay the same: REST restriction, IP masking and CSP Report-Only remain off.

= 2.0.1 =
First public release.
