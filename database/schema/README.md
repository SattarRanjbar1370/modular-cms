# Database schema boundary

The canonical installer schema will live under `database/versions/` as numbered SQL files. Laravel migrations may be added later for local development, but the web installer must never depend on Artisan or Composer being available on the host.
