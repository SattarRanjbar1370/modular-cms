# Media Library Contract

Phase 5.4.1 implements the first local media library on the existing `MediaManager` contract. Media files are stored under Laravel's private `local` disk (`storage/app/private/media/{uuid}`); no uploaded file is placed in the document root. Public assets are streamed through a constrained route, while private assets require authenticated `media.view` authorization. Responses set `X-Content-Type-Options: nosniff`; originals are delivered as attachments.

The API is available at `/api/v1/media` and the SPA uses same-origin `/admin/media`. Permissions are `media.view`, `media.create`, `media.update`, and `media.delete`; token resource scopes use resource type `media_asset`. Search is restricted to that scope. Upload accepts JPEG, PNG, GIF, WebP, and PDF based on detected MIME, enforces per-file limits and a site quota, rejects malformed/oversized pixel images, deduplicates per owner using SHA-256, preserves originals, and generates a normalized optimized copy plus JPEG thumbnail for images. GD and Fileinfo are required for image processing and MIME checks. Metadata includes title, description, alt text, category, visibility, MIME, dimensions, and byte sizes.

`media_usages` is the polymorphic reference table intended for content, gallery, and other modules. Deletion also checks existing featured-media references and published snapshots before removing files. A referenced item returns HTTP 409. Settings `media.max_upload_mb` and `media.storage_quota_mb` are managed through the existing Settings API and its `settings.update` permission. Hosting PHP `upload_max_filesize` and `post_max_size` must be configured at least as high as the selected limit; the app does not override host PHP limits.

Schema is added by Laravel migration `2026_12_06_000800_create_media_library_tables.php` and independent installer SQL `0007_media_library.sql`; schema version is 0.7.0 / SQL level 7. Previous versioned SQL is unchanged. Deployment prerequisites for cPanel are a writable private storage directory outside the web root where possible, GD, Fileinfo, and matching PHP upload limits.
## Galleries (Phase 5.4.2)

Galleries store ordered references to existing media rows; file bytes are never copied. `/api/v1/galleries` and same-origin `/admin/galleries` provide permissioned CRUD and pagination. `gallery_items` stores per-album title, description and alt text. `gallery_usages` records future post/page references so referenced albums cannot be deleted. Display mode, columns, lightbox and featured image are album properties. SQL `0008_galleries.sql`, Laravel migration `2026_12_07_000900_create_galleries.php`, and schema contract version 8 are aligned.

## Tiptap integration (Phase 5.4.3)

The local Tiptap bundle uses `data-media-id` on images and an atomic `cmsGallery` node with `data-gallery-id` and `data-gallery-display`. The editor opens the permissioned media picker, supports direct image upload through `/admin/media/upload`, inserts existing galleries, and can create a gallery from selected image assets without copying file bytes. Featured media and Open Graph image fields use the same picker and remain URL-compatible with the existing content API.

Content saves synchronize `media_usages` and `gallery_usages` for the current body, `published_body`, and each `revision:{version}` snapshot. This protects referenced assets and galleries from deletion while keeping revision restore safe. Public rendering resolves gallery nodes server-side, includes only published public image assets, and omits private or invalid items. Grid/slider layout, columns, captions and optional local lightbox behavior are preserved in the generated HTML.

The editor and public renderer use only bundled/local JavaScript, CSS and SVG markup. No CDN or remote runtime dependency is introduced. Gallery insertion and public rendering are in scope for 5.4.3; broader hosting/performance acceptance remains in 5.4.4.
