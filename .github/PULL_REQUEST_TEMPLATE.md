## Summary

<!-- What changed, and which plugin (Lite, Pro, or both). -->

## Pre-release security checklist

Confirm each item that this change touches. Write "n/a" when the change has no request handler.

- [ ] Every post, track, song, or attachment ID taken from request input (save_post, AJAX, REST, or meta) is checked before it is updated, deleted, or stored.
- [ ] The post type is verified, and the parent or owner is the record this user is allowed to change.
- [ ] State-changing handlers check a capability (`edit_post`, `delete_post`, `manage_options`, or the choir capability that matches the action) and a nonce.
- [ ] Lite and the Pro add-on were both reviewed when the change accepts an ID or ships in a release.
- [ ] The WordPress.org Lite package stays free of add-on mentions. `scripts/wporg-readme.php` and `scripts/build-wporg-zip.sh` still pass.
- [ ] New `wp_update_post`, `wp_delete_post`, `wp_delete_attachment`, or choir audio/PDF `update_post_meta` calls have an `idor-guard:` note. `choir-rehearsal/tests/idor-mutation-guard-test.php` covers this.

## Tests

- [ ] `php -l` on touched PHP files
- [ ] Lite tests in `choir-rehearsal/tests/`
- [ ] Pro tests in `choir-rehearsal-pro/tests/` when Pro code changed
