# Installer boundary

The independent web installer validates the environment, creates the first database schema from `database/versions/`, provisions the first owner and writes protected configuration without booting Laravel.

The current lifecycle is:

1. authenticate with Setup Token;
2. run Diagnostics;
3. test the MySQL connection and execute the versioned SQL runner;
4. submit site and owner settings through `/installer/complete`;
5. create `.env`, the Owner, base roles/permissions/settings/modules and security evidence;
6. atomically activate `storage/installer/installed.marker`, invalidate the Setup Token and end the installer session.

The completion flow is resumable through a private journal that never stores passwords, raw Setup Tokens or APP_KEY values. Existing `.env` files and databases with existing users/owners are never overwritten or claimed.
