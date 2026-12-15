# Admin design system — Phase 5.8

The admin retains Blade, JavaScript, the existing SPA router, Tiptap and local assets. The editorial reference informs quiet navigation, neutral surfaces, subtle dividers, readable type and a predictable primary action. No Ghost branding or assets are included.

## Shared tokens

`public/admin-assets/design-system.css` loads after module styles on the shell and login screen. Root tokens define surfaces, text, borders, semantic feedback, spacing, control height and focus. Components inherit these values in content, identity, media, community, settings, updater and security views. Vazirmatn remains local with its existing license.

The primary action uses a solid contrasting surface. Tables use dividers; mobile identity/community rows become stacked lists. Existing module grids remain responsive. Rich content scrolls within its own container. Logical inline spacing supports RTL and LTR. Focus rings and reduced-motion preferences are supported.

## Appearance

`theme.js` resolves light/dark/system before paint and follows OS changes when system is selected. A labeled selector exposes all options; the quick toggle chooses an explicit light/dark preference. Storage restrictions do not block appearance changes. No network request is required.

## Acceptance boundaries

Visual changes do not alter database schema, permissions, autosave, API contracts or installation state. Focused feature suites cover shell, login, live feed, identity, content and media. Automated server tests are not proof of two independent browser sessions or external deployment.
