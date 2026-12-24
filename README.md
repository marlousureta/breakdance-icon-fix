# Breakdance Icon Fix

A WordPress plugin that makes Breakdance's icon color and hover color work on stroke-based SVG icons, such as Lucide, Tabler and Feather.

Made to go with the [BDIcons icon library](https://marlousureta.github.io/breakdance-icons-collection/).

## Install

1. Download `breakdance-icon-fix.zip` from the [latest release](https://github.com/marlousureta/breakdance-icon-fix/releases/latest).
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, choose the zip and activate it.
3. Optional: copy [`bd-icon-fix-watchdog.php`](bd-icon-fix-watchdog.php) into `wp-content/mu-plugins/`. It blocks the plugin if its files are changed by anything other than a WordPress update.

Already using a version without updates, or an older watchdog? Replace the watchdog file first, then upload the new zip.

Use the zip from the release page. The "Source code" downloads are not installable plugins.

## Updates

New releases appear on the WordPress **Plugins** page. Leave the plugin folder writable, or updates can't install.

To publish a new version, build the zip in BDIcons (**Plugin ZIP**, with the GitHub updater on and this repository entered), then attach it as the only file of a release tagged with the version number, for example `v1.2.4`.

## Credit and license

Based on [wpsix/breakdance-icon-fix](https://github.com/wpsix/breakdance-icon-fix) by Bence Boruzs. Licensed under the [GPL, version 2](LICENSE) or later.
