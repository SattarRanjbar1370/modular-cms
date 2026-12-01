# Project working agreement

- Keep the CMS core independent from themes, site content, media, and deployment secrets.
- Never copy `.env`, database dumps, uploaded media, release archives, tokens, or private keys from another project.
- Treat `public/` as the only web-accessible directory in the preferred deployment layout.
- Keep installer, updater, recovery, backup, and diagnostics code independently executable where documented.
- Use incremental, reversible database changes and add tests for security-sensitive behavior.
- Do not publish a release without validating its manifest, signature, checksum, compatibility, and rollback path.
