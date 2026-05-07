# WP HTTP Blocker

A lightweight WordPress plugin that blocks outbound HTTP requests from WordPress core and plugins - update checks, telemetry, license pings, and other "phone home" traffic - with a minimal settings page for update controls, blocked domains, allow-list rules, and logging.

![WP HTTP Blocker settings page](screenshot.png)

## Features

- Disables WordPress update channels (automatic updater, core, plugins, themes). Each one is **independently toggleable** from the dashboard, so it stops contacting `api.wordpress.org` in the background.
- Blocks outbound requests to an editable list seeded with common offenders (Yoast, RankMath, WP Rocket, Elementor, ACF, Delicious Brains, TranslationsPress, Wistia, and more).
- **Edit the full active blocklist** from **Settings > HTTP Blocker**. You can add your own domains or remove defaults you do not want blocked.
- **Allow-list** field for URL substrings that should always be let through, even if the host is on the blocklist.
- Optional debug logging of every blocked URL.
- **Translation-ready** with a `wp-http-blocker.pot` template in `/languages`.

## Installation

1. Download this repository as a ZIP, or clone it into your `wp-content/plugins/` directory.
2. In WordPress admin, go to **Plugins** and activate **WP HTTP Blocker**.
3. Go to **Settings > HTTP Blocker** or use the **Settings** link on the Plugins page.

## Usage

Open **Settings > HTTP Blocker** in the WordPress admin.

### Blocked domains

This is the active blocklist. On first use, it is seeded with the plugin defaults. You can remove any default domain by deleting its line. One domain per line. Partial matching is used, so `yoast.com` will block `my.yoast.com` and `api.yoast.com` too. Schemes (`http://`, `https://`) and paths are stripped automatically.

```
example.com
telemetry.someplugin.com
```

### Allow-list (URL substrings)

One URL substring per line. Any outbound request whose full URL contains one of these substrings is allowed through, even if its host is on the blocklist. Useful for letting a specific endpoint through while still blocking the rest of the host.

```
api.example.com/health
connect.advancedcustomfields.com/v2/license
```

### Debug logging

When enabled, every blocked URL is written to the PHP error log via `error_log()`. Requires `WP_DEBUG_LOG` to be enabled in `wp-config.php` to actually persist to a file.

## Default blocklist

The plugin ships with a default list of hosts, but they are not forced permanently. The settings page loads them into the editable **Blocked domains** field. Delete any line to stop blocking that domain. The source list lives in `wphb_default_blocked_hosts()` in [wp-http-blocker.php](wp-http-blocker.php).

The built-in list also includes one allow-list exception: ACF license-activation requests originating from the ACF admin pages are let through automatically.

## FAQ

**A plugin I use is still phoning home - what do I do?**
Watch your network/error logs to identify the host, then add it via **Settings > HTTP Blocker > Blocked domains**.

**Something I need is being blocked. How do I unblock it?**
Add a substring of its URL to the **Allow-list** field. The match is permissive on purpose - a fragment like `api.example.com/health` will let exactly that endpoint through while keeping the rest of `example.com` blocked.

**Will this break plugin updates?**
It can, depending on your switches. The four update-related filters are independently toggleable under **Update checks**.

**Does it remove its options on uninstall?**
Yes. `uninstall.php` removes the blocked domains, legacy custom domains, allow-list patterns, update switches, and debug-logging option from `wp_options`.

## Translations

The plugin uses the `wp-http-blocker` text domain and ships a translation template at [languages/wp-http-blocker.pot](languages/wp-http-blocker.pot).

To add a translation:

1. Copy `languages/wp-http-blocker.pot` to `languages/wp-http-blocker-<locale>.po` (e.g. `wp-http-blocker-fa_IR.po`, `wp-http-blocker-de_DE.po`).
2. Translate the `msgstr` entries with [Poedit](https://poedit.net/) or any gettext editor.
3. Save - Poedit will produce the matching `.mo` file next to the `.po`.
4. WordPress automatically loads the right file based on the site's locale (`Settings > General > Site Language`).

To regenerate the `.pot` after string changes (requires [WP-CLI](https://wp-cli.org/)):

```bash
wp i18n make-pot . languages/wp-http-blocker.pot
```

## License

GPL-2.0+ - see [LICENSE](LICENSE).
