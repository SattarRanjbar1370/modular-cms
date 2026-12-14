-- Modular CMS schema contract 0009: indexed library-wide media deduplication.
ALTER TABLE media_assets ADD INDEX media_checksum_index (checksum);
