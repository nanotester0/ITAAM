-- Extensions required by the schema. Created at database initialisation so that
-- migrations never need superuser rights.

-- Trigram index support for asset search: users search for fragments of
-- hostnames ("core-sw", "10.0.4"), which full-text search would not match.
CREATE EXTENSION IF NOT EXISTS pg_trgm;

-- Case-insensitive usernames and email addresses without per-query LOWER().
CREATE EXTENSION IF NOT EXISTS citext;

-- Defense in depth only. The vault's encryption is performed in the application
-- with keys the database never sees; pgcrypto is available for column-level
-- protection of non-vault data, never as the primary credential control.
CREATE EXTENSION IF NOT EXISTS pgcrypto;
