# Darja Rihla Shield

Defensive security modules for WordPress, with a focus on form spam and user enumeration. One plugin, one settings page, one log, and every module can be switched off on its own.

Built by Darja Rihla for a small WordPress site that was flooded with form spam, then generalised so other site owners can use it.

![Settings page](assets/screenshots/settings.png)

## Features

| Module | Default | What it does |
| --- | --- | --- |
| Hide user names | On | Logged-out visitors get a 401 on `/wp-json/wp/v2/users` (any letter case, also through `?rest_route=`). `?author=N`, `?author_name=` and author archives redirect (301) to the home page before WordPress can leak the slug. Disables the core user sitemap and the Rank Math author sitemap, and removes `author_name` and `author_url` from oEmbed. Includes a live self-check on the settings page. |
| Login protection | On, or Off when another security plugin with login limiting is active | Limits failed logins per IP (default 5 per 15 minutes, then 30 minutes), also for XML-RPC and REST application passwords. Generic error messages that do not reveal whether a user name exists. A lockout always expires. |
| Security headers | On | `X-Content-Type-Options`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (camera, microphone, geolocation off). Optional HSTS, off by default. Optional CSP Report-Only helper with presets. Existing headers are not duplicated. A read-only `.htaccess` snippet is shown for Apache. |
| Harden admin | On | Disables the theme and plugin file editor, hides the WordPress version (generator tag and `?ver=` on core assets only) and disables XML-RPC with a 403. |
| Bot defense | On | See below. |

### Bot defense

* **Form spam (Fluent Forms and WPForms):** a hidden honeypot field, a signed timing token (HMAC with the site salt), a minimum fill time (default 3 seconds), a rule that rejects links to `.top` domains, and an editable blocklist of disposable email domains. Rejected visitors see a friendly, generic error. Nothing is stored in the form plugin.
* **Decoys:** decoy user names (default `admin2` and `wpadmin`; real accounts are never treated as decoys), a fake login path (default `/wp-login-old.php`) and a hidden link to a random path such as `/hp-k3v9q2m7xa/`, generated once per site on activation. Both paths answer with a plain 404, are listed as `Disallow` in `robots.txt` and are excluded from speculative loading.
* **Enumeration logging:** `?author=` probes and requests to the REST users endpoint are logged as enumeration.
* **Optional IP blocking (off):** a temporary, site-wide 403 for 1 to 168 hours. Only strong signals lead to a block: the honeypot, a decoy user name and the decoy paths. A fast submission, a missing token or an author query is logged but never blocked. Logged-in administrators and allowlisted IPs (IPv4, IPv6, IPv4 CIDR) are never blocked.
* **Log:** time, IP, event type, path, user agent and a short detail (for example the matched domain, never the message text or the local part of an email address). Query strings are reduced to `author`, `author_name` and `rest_route`. Retention is 7, 14 or 30 days (default 30). Optional IP masking stores a masked address.
* **Optional AbuseIPDB (off):** report a log entry by hand, report clear hits automatically, or look up an abuse score. Requires your own API key, from the settings page or from `DARJA_RIHLA_SHIELD_ABUSEIPDB_KEY` in `wp-config.php`.

![Log page](assets/screenshots/log.png)

## Requirements

* WordPress 6.0 or newer. Tested on WordPress 7.1.5 and 6.4.5.
* PHP 7.4 or newer. Tested on PHP 8.4; a static PHPCompatibility scan for 7.4 and up reports no issues. PHP 7.4 itself was not run.
* Fluent Forms 4.3.22 or newer for the form checks (tested with 6.2.17). WPForms Lite tested with 2.0.5.2.
* Single site. Multisite is not tested.

## Installation

1. Download `darja-rihla-shield-2.1.0.zip` from the Releases page.
2. In WordPress, go to **Plugins > Add New Plugin > Upload Plugin**, choose the zip, then **Install Now** and **Activate**.
3. Open **Darja Rihla Shield** in the admin menu and review each module.
4. If you use a page cache, clear it after activation.

Manual: unzip into `wp-content/plugins/` so the folder is `wp-content/plugins/darja-rihla-shield/`, then activate.

## Configuration

* **Overlap with other security plugins.** On activation the plugin looks for Solid Security / iThemes Security / Kadence Security, Wordfence, Limit Login Attempts Reloaded, All-In-One Security, Loginizer, Shield Security and Defender. If one is active, Login protection starts off and the settings page explains why. Keep only one login limiter.
* **Decoy paths.** Change the fake login path or the hidden link path under Bot defense. Paths that point to an existing page or post, or to core paths such as `/wp-admin` and `/wp-login.php`, are refused.
* **Disposable email domains.** One entry per line. A name without a dot (`pokamail`) matches every TLD, a trailing asterisk (`avtovoz-av*`) is a prefix. The default list comes from real spam campaigns in 2026; extend it with what you see in your own log.
* **AbuseIPDB key in wp-config.php.** Prefer a constant over the settings field:

```php
define( 'DARJA_RIHLA_SHIELD_ABUSEIPDB_KEY', 'your-key-here' );
```

When the constant is defined, the settings field is locked and the value is never shown.
* **REST index.** Optional and off by default. When on, visitors who are not logged in only see allowlisted namespaces on `/wp-json/`. The default list keeps WooCommerce, Fluent Forms and Complianz reachable.
* **Privacy.** Log retention can be 7, 14 or 30 days. Optional IP masking stores `203.0.113.0` instead of `203.0.113.44`, and keeps the IPv6 `/64` prefix. Blocking still uses the full `REMOTE_ADDR` value.
* **Suite hook.** Shield fires `darja_rihla_shield_event` with `source`, `event_type`, `severity`, `ip`, `path`, `detail` and `occurred_at` when it logs a block, honeypot hit, decoy hit or login lockout. Nothing else is required for Shield to work.
* **Shared menu.** When Darja Rihla Watch is active (`DRW_VERSION` or the `darja_rihla_security_suite_active` filter), Shield appears under **Darja Rihla Security**. Alone, Shield keeps its own top-level menu.
* **Reverse proxy or CDN.** The plugin reads the client IP from `REMOTE_ADDR` only and never trusts `X-Forwarded-For`. Behind a proxy, every visitor may share the proxy IP. The settings page warns when proxy headers are present. Do not enable IP blocking or login protection until you return the real client IP with the `darja_rihla_shield_client_ip` filter, reading a header that your proxy overwrites:

```php
add_filter( 'darja_rihla_shield_client_ip', function ( $ip ) {
	// Example for Cloudflare. Only do this when the origin accepts traffic from Cloudflare only.
	if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
		return sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
	}
	return $ip;
} );
```

### Filters

| Filter | Purpose |
| --- | --- |
| `darja_rihla_shield_client_ip` | Return the real client IP behind a proxy you control. |
| `darja_rihla_shield_overlapping_plugins` | Add or remove detected security plugins (array of names). |
| `darja_rihla_shield_blockable_events` | Event types that may lead to an IP block. |
| `darja_rihla_security_suite_active` | Force the shared Darja Rihla Security menu on or off. |

## Limitations

* **Page caches weaken the fill-time check.** The timing token is printed into the form HTML. A page cache can serve that HTML for days, so the measured fill time becomes long and the "too fast" rule rarely fires on cached pages. The honeypot, the token signature and the content rules still work. For this reason the token has no maximum age.
* **Only Fluent Forms and WPForms are covered.** Contact Form 7, Gravity Forms, comment forms and WooCommerce checkout are not checked. Conversational or multi-step forms that do not print the hidden fields will fail the token check; turn off "Reject submissions without a valid form token" if that happens.
* **Headers set in PHP do not reach static cache files.** Cache plugins that serve HTML straight from disk (for example WP Fastest Cache, or a host level cache) bypass PHP, so these responses do not carry the security headers. Copy the snippet from the Security headers module. It unsets each header first, then sets it, so duplicates do not pile up:

```apache
<IfModule mod_headers.c>
	Header unset X-Content-Type-Options
	Header always unset X-Content-Type-Options
	Header always set X-Content-Type-Options "nosniff"
	Header unset X-Frame-Options
	Header always unset X-Frame-Options
	Header always set X-Frame-Options "SAMEORIGIN"
	Header unset Referrer-Policy
	Header always unset Referrer-Policy
	Header always set Referrer-Policy "strict-origin-when-cross-origin"
	Header unset Permissions-Policy
	Header always unset Permissions-Policy
	Header always set Permissions-Policy "camera=(), microphone=(), geolocation=()"
</IfModule>
```

* **XML-RPC is fully disabled** when Harden admin is on. Jetpack and the old mobile app need it; turn the module off if you depend on them.
* **Determined humans get through.** These are cheap filters against cheap bots. They do not replace updates, strong passwords, two-factor authentication and backups.
* The IPv4 CIDR allowlist does not support IPv6 ranges (single IPv6 addresses work).

## Emergency stop

If anything goes wrong, for example you lock yourself out:

1. Connect to the site with SFTP (or your host's file manager).
2. Rename `wp-content/plugins/darja-rihla-shield` to `darja-rihla-shield.off`.
3. WordPress deactivates the plugin. Log in, rename the folder back, and adjust the settings.

Lockouts and IP blocks always expire on their own. Deactivating keeps your settings and log; deleting the plugin from the Plugins screen removes everything (settings, log table, cron job and transients).

## Privacy and GDPR

* The log stores IP addresses, which are personal data. It contains: time, IP, event type, path (with only `author`, `author_name` or `rest_route` kept from the query string), user agent and a short detail such as a matched domain.
* Form contents, names and full email addresses are not stored by this plugin.
* Entries are deleted automatically after 7, 14 or 30 days (default 30) by a daily cron job. You can clear the log at any time. Optional IP masking stores a masked address.
* Mention this processing (security, legitimate interest, the chosen retention period) in your privacy policy.
* No data leaves your site unless you enable AbuseIPDB. AbuseIPDB is optional and off by default. When enabled, the IP, an abuse category and a short English comment are sent to AbuseIPDB.

## Defensive only

This plugin only observes, rejects and temporarily blocks requests to your own site. It does not scan, probe, flood or attack anyone, and it never will. There is no hack-back. Reporting to AbuseIPDB is an optional, manual or rule-based report to a public abuse database, nothing more.

## Development

* Every PHP file has a direct access guard; empty folders contain an `index.php`.
* Translations: English source strings with the text domain `darja-rihla-shield`, Dutch (`nl_NL`) included in `languages/`. Regenerate the template with `wp i18n make-pot . languages/darja-rihla-shield.pot`.
* Build a release zip with `bin/build-zip.sh`; it writes to `dist-release/`.
* Run `php tests/test-drs.php` for the standalone test suite. GitHub Actions runs `php -l` and the same tests on pushes and pull requests.

## Feedback and support

Feedback is welcome. Let me know what works on your site, what is missing, and which plugins it conflicts with:

* **Ideas, questions and general feedback:** [GitHub Discussions](https://github.com/darjarihla-prog/darja-rihla-shield/discussions)
* **Bugs:** [GitHub Issues](https://github.com/darjarihla-prog/darja-rihla-shield/issues)
* **Security problems:** never in a public issue or discussion. Report them privately, see [SECURITY.md](SECURITY.md).

This plugin is provided as is, without warranty. Replies are given when time allows.

## Nederlands (kort)

Darja Rihla Shield is een defensieve beveiligingsplugin voor WordPress. De plugin verbergt gebruikersnamen, stuurt beveiligingsheaders, verhardt het beheer en beschermt Fluent Forms en WPForms tegen spam met een honeypot, een ondertekend token, een minimale invultijd, een .top-regel en een lijst met wegwerp-maildomeinen. Lokvogels en enumeratie worden vastgelegd in een logboek dat na 7, 14 of 30 dagen automatisch wordt gewist. IP-blokkering en AbuseIPDB staan standaard uit.

De plugin is volledig vertaald in het Nederlands. Zet de taal van je site op Nederlands en de beheerpagina's volgen vanzelf.

Noodstop: hernoem via sftp de map `wp-content/plugins/darja-rihla-shield` naar `darja-rihla-shield.off`. Daarna kun je weer inloggen en de map terugzetten.

Let op: met een cache-plugin die statische HTML serveert (zoals WP Fastest Cache) komen de headers uit PHP niet mee. Zet ze dan in `.htaccess`. Vermeld het logboek in je privacyverklaring.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

Copyright (C) 2026 Darja Rihla
