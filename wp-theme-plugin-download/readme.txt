=== WP Theme Plugin Download ===
Contributors: abhay-raj
Donate link: https://paypal.me/abhayyadav
Tags: download plugin, download theme, export, clone, zip
Requires at least: 5.0
Tested up to: 7.1.4
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Download WordPress plugins and themes individually or in bulk as ZIP files.

== Description ==

Download individual plugins and themes or export selected components together as a ZIP archive from the WordPress admin.

The bulk export screen is available under Tools > Theme Plugin Bulk Download. A Settings link is also available directly on this plugin row in the Plugins screen. It supports selected exports, one-click export of installed plugins and themes, optional archive exclusions, and recent export metadata history.

Adds a **Download** link to the Plugins and Themes screens so you can export an installed plugin or theme as a .zip file and install it on another site.

* Download plugins from the Plugins screen (including must-use plugins).
* Download themes from Appearance > Themes (and the Network Themes screen on multisite).
* No settings. Activate and use.

= Theme Plugin Bulk Download =

* Select installed plugins, must-use plugins and themes for a combined ZIP export.
* Export all installed plugins and themes with one action.
* Optionally exclude common development files (.git, node_modules, .svn, .DS_Store and .env) when the PHP ZipArchive extension is available.
* View the 20 most recent export records, including date, archive name, component count and archive size.
* Export archives are created in the system temporary directory and removed after download. History stores metadata only; it does not retain downloadable backup files.
* The progress indicator is indeterminate because archive generation runs as one server-side request.

= Security =

* Only users who can activate plugins (for plugins) or switch themes (for themes) see the link and can download.
* Every download link carries a nonce tied to that specific plugin or theme.
* Only items WordPress reports as installed can be downloaded.
* The archive is built in the system temporary directory, not in the public uploads folder, and deleted right after download.

Use the `ab_wtpd_capability` filter to change the required capability.

= Requirements =

WordPress 5.0+, PHP 7.4+. The PHP zip extension is used when available, with a fallback to the PclZip library bundled with WordPress.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from Plugins > Add New.
2. Activate the plugin.
3. Use the **Download** link on the Plugins or Themes screen. For bulk exports and options, open Tools > Theme Plugin Bulk Download or click **Settings** on this plugin row.

== Frequently Asked Questions ==

= Who can download plugins and themes? =

Users with the `activate_plugins` capability (plugins) or `switch_themes` capability (themes). Change this with the `ab_wtpd_capability` filter.

= The Download button does not show on the Themes screen. =

The button is added by patching WordPress's theme templates in the browser. If your theme-browser markup is customised or a plugin replaces it, the button may not appear. The link on the Network Themes screen (multisite) is unaffected.

= Does it include symlinks? =

Symlinked files and folders inside a plugin or theme are skipped.

== Screenshots ==

1. Download link on the Plugins screen.
2. Download button on the Themes screen.

== Changelog ==

= 2.0.0 =
* Add a modern Tools > Theme Plugin Bulk Download screen.
* Add a Settings action link to the plugin row in the Plugins screen.
* Export selected plugins, must-use plugins and themes in one ZIP archive.
* Add one-click export of all installed plugins and themes.
* Add optional exclusions for .git, node_modules, .svn, .DS_Store and .env files when using ZipArchive.
* Add an indeterminate export progress indicator and recent export metadata history.
* Keep archives in the system temporary directory and delete them after streaming.
* Preserve the existing individual plugin/theme download links and item-specific nonce checks.
* Add per-component capability checks and export-history management.
* Update the admin menu name, plugin action links and readme documentation.

= 1.5.0 =
* Security: require a capability check and an item-specific nonce before any download.
* Security: only installed plugins and themes can be downloaded (allowlist instead of filename sanitising).
* Security: build the zip in the system temp directory instead of the public uploads folder.
* Use admin-post.php instead of handling requests on plugins_loaded.
* Use ZipArchive when available, with PclZip as a fallback; handle failures and single-file plugins.
* Send Content-Length, clean output buffers before streaming, and remove the temp file on shutdown.
* Rewrite the Themes screen button without jQuery's removed `.load()` and without per-theme URL parsing.
* Add text domain, translation-ready strings, modern plugin headers and a class-based structure.
* Requires WordPress 5.0+ and PHP 7.4+.

= 1.4 =
* Compatibility update.

= 1.3 =
* Initial release.
