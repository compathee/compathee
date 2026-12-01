# WordPress.org distribution

## Plugin name and slug

WordPress.org listing:

* **Plugin Name:** Compath Choir Rehearsal
* **Slug / folder in the zip:** `compath-choir-rehearsal`
* **Text domain:** `compath-choir-rehearsal` (matches the wordpress.org slug)

Migrating from an older GitHub install in `wp-content/plugins/choir-rehearsal/`:

1. Deactivate the plugin
2. Rename the folder on disk to `compath-choir-rehearsal` (do not use Delete in wp-admin — uninstall removes songs)
3. Activate again, then install/update the new zip into that folder

## Build the catalog zip


From the repository root:

```bash
./scripts/build-wporg-zip.sh
```

Output: `dist/compath-choir-rehearsal-wporg-X.Y.Z.zip`

That zip:

* Includes `includes/distribution-wporg.php` (sets `CHOIR_REHEARSAL_DISTRIBUTION=wporg`)
* **Omits** `includes/class-updater.php` entirely (Plugin Check: `plugin_updater_detected` / update modification)
* Disables GitHub updater Settings UI via distribution channel
* Bundles PDF.js locally under `assets/vendor/pdfjs/`
* Excludes `update.json`, tests, and internal shop/deploy docs
* Requires `readme.txt` → `Tested up to: 7.1` (current WordPress)

## GitHub zip (optional self-updater)

Continue shipping `compath-choir-rehearsal.zip` from GitHub Releases **without** `distribution-wporg.php` and **with** `class-updater.php` so Settings can still check GitHub for updates.

## Pre-release security checklist

Before uploading the directory zip:

1. Every post, track, song, or attachment ID from request input is checked for post type, parent or owner, and `edit_post` or `delete_post` before it is written or deleted. AJAX, REST, and meta saves included.
2. State-changing handlers also verify a nonce. Administrator-only tools use `manage_options`.
3. Review the add-on as well as this plugin. The directory zip still omits add-on copy: `scripts/build-wporg-zip.sh` must pass, and the sanitized readme must not name the add-on.
4. `php choir-rehearsal/tests/idor-mutation-guard-test.php` passes. New mutations carry an `idor-guard:` note.

## Reviewer notes

* WordPress.org package replaces `class-edition.php` with a full-feature stub (no Lite track cap, no license checks, no Buy Pro UI)
* The multi-track mixer is not in the WordPress.org zip (`class-mixer.php`, `mixer.js`, `mixer-logic.js`, and `mixer-launch.js` are removed). The shipped readme does not mention Pro or the shop
* GitHub / commercial Lite+Pro builds use the standard `class-edition.php` and a separate Pro add-on plugin — not submitted to WordPress.org
* No global `sanitize_title` filter — song slugs are handled only in `wp_insert_post_data` and `save_post` for the song post type
* No custom update hooks ship in the WordPress.org package — updates only via wordpress.org
* Re-run [Plugin Check](https://wordpress.org/plugins/plugin-check/) on the wporg zip before upload
