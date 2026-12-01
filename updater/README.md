# Updater boundary

The independent updater will stage and validate signed release packages, acquire an operation lock, create a backup, apply code and database changes atomically where possible, and record a recoverable result.
