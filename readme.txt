=== AutoLoadoper ===
Contributors: webiloper
Author: Webiloper.ir
Author URI: https://webiloper.ir
Plugin URI: https://webiloper.ir
Tags: autoload, options, performance, database, wp_options
Requires at least: 5.8
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Audit and safely manage WordPress autoloaded options with plugin ownership detection, smart tips, bulk actions, and change history.

== Description ==

**English:** AutoLoadoper helps you see what loads on every WordPress request, find oversized autoload rows in `wp_options`, detect likely plugin owners, and safely disable autoload without deleting data. Includes a resumable code scanner, CSV export, bulk actions, and full change history with restore.

**فارسی:** AutoLoadoper به شما کمک می‌کند گزینه‌های autoload شده وردپرس را ببینید، حجم آن‌ها را در `wp_options` بررسی کنید، مالک احتمالی افزونه را تشخیص دهید و autoload را بدون حذف داده به‌صورت امن خاموش کنید. شامل اسکنر کد قابل ادامه، خروجی CSV، عملیات گروهی و تاریخچه کامل با بازیابی.

= Why autoload matters =

Every option with `autoload = yes` is loaded into memory on each request. Leftover plugin options can slow admin and front-end performance. AutoLoadoper makes it easy to audit and clean up autoload hotspots.

= Ownership detection =

* WordPress core option list
* Known plugin prefix map
* Chunked PHP code scan (resumable)
* Slug/prefix matching against installed plugins

> Ownership detection is best-effort — not 100% guaranteed. Critical core options require typing CONFIRM before disabling autoload.

= Features =

* Dashboard: autoload size, count, mapped options
* Smart tips with actionable presets
* Filters: autoload on/off, large (50KB+), orphans, inactive plugins, core
* Bulk disable with safety warnings
* Change history with restore and soft-delete
* CSV export
* Multisite compatible (per-site options table)
* Persian (fa_IR) translation included

= Support =

* Website: https://webiloper.ir
* Telegram: https://t.me/webiloper

== Installation ==

1. Upload the `autoloadoper` folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** menu.
3. Go to **Tools → AutoLoadoper**.
4. (Recommended) Run **Start scan** for accurate ownership mapping.

== Frequently Asked Questions ==

= Does disabling autoload delete my data? =

No. It only stops loading the option on every request. The row remains in the database.

= Is ownership detection always correct? =

No. It uses heuristics and code scanning. Verify important options before changing them on production sites.

= What is the CONFIRM flow? =

Critical WordPress core options (siteurl, home, active_plugins, etc.) require you to confirm a warning and type exactly CONFIRM before autoload can be disabled.

= Does it work on Multisite? =

Yes. It operates on the current site's options table. Switch to the target site before managing its autoload options.

== Screenshots ==

1. Autoload dashboard with stats and smart tips
2. Options table with ownership and filters
3. Change history with restore actions

== Changelog ==

= 1.2.0 =
* Chunked PHP code scanner with resumable progress and disk-backed ownership map
* Smart tips / insights panel with actionable presets
* Bulk disable autoload, CSV export, and change history with restore
* Critical core option CONFIRM consent flow
* Persian (fa_IR) translation (WordPress 6.5+ PHP l10n format)
* Multisite per-site compatibility and improved admin UI

= 1.0.0 =
* Initial release: autoload listing, ownership heuristics, toggle support

== Upgrade Notice ==

= 1.2.0 =
Major update: code scanner, smart tips, bulk actions, history, CSV export, and Persian translation. Run a fresh ownership scan after upgrading.
