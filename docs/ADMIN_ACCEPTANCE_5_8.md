# Phase 5.8 acceptance record

## Completed

- Neutral shared CSS tokens and module surfaces; local font and SVG navigation.
- Light/dark/system appearance and OS preference tracking.
- Desktop collapsible navigation, mobile navigation, stacked identity/community tables and editor layout.
- Browser navigation checked through pages, media, galleries, comments, messages, users, settings, updater and system.
- No document overflow observed after layout settled at 390px, 820px and desktop sizes. Editor and primary create action checked without saving content.
- Four real screenshots captured locally: desktop/mobile in light/dark appearance. Screenshots are delivery artifacts, not repository assets.
- Focused isolated server suites: 61 tests / 339 assertions passed. After wiring the primary action, shell/feed verification passed: 10 tests / 66 assertions.
- JavaScript syntax, Pint, Composer Validate/Audit and diff checks passed.

## Acceptance completed — 2026-12-16

The pending checksum-index and community-table migrations were applied incrementally after a private consistent PDO backup on 2026-12-15. SHA-256: `8ae33fba8300ea55bf8bd83855a5f230bc49e90ec121da7e625e37f5da4755c9`; 40 tables, 437 rows. Checksum, complete SQL stream and table definitions were checked. Existing table row digests were unchanged except migration history. No reset occurred. A separate restore rehearsal was attempted but not performed because the local database account cannot create databases; it is not claimed as passed.

Two distinct temporary users authenticated through the real login UI using separate host cookie jars (`127.0.0.1:8000` and `localhost:8000`). Both open post lists received an independently submitted published post through Adaptive Polling without reload. User identities were observed separately in the panel. Real guest contact and comment requests with a real CSRF cookie session returned 201, and both records appeared automatically in their respective open browser lists.

An external PHP cURL client used a temporary Agent token limited to posts.view/create/update/publish and media.view/create, restricted to loopback IPs and expiring in one hour. Draft creation (201), multipart image upload (201), publication (200), forbidden user creation/settings read/post deletion (403), and revoked-token rejection (401) all passed over real HTTP. Raw credentials remained in ignored private storage. The token was revoked in a finally block; temporary human sessions logged out, temporary accounts were suspended, test content/comments/messages were trashed, and the test image made private. Existing user accounts were not modified.

Independent updater operations now produce a permission-gated opaque revision in the existing central feed. The browser refreshes relevant updater sections when that revision changes; no Laravel audit write or external discovery request is required. Focused tests cover creation, state changes, removal, stable revisions, private payload omission and rejection of public paths. The current operation-history window remains the latest 20 records, matching the existing updater overview.

Final focused feed/community suites passed: 11 tests / 72 assertions. Pint, Composer Validate/Audit, PHP/JavaScript syntax and diff checks passed. Final CI is reported with the delivery commit. Phase 5.8 acceptance items above are complete. Actual hosting/cPanel deployment remains phase 8; phase 6 has not started.
