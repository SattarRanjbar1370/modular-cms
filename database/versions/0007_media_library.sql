-- Modular CMS schema contract 0007: private media library and future usage references.
CREATE TABLE IF NOT EXISTS media_assets (
    id CHAR(36) NOT NULL,
    owner_type VARCHAR(30) NOT NULL,
    owner_id BIGINT UNSIGNED NOT NULL,
    checksum VARCHAR(64) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    size BIGINT UNSIGNED NOT NULL,
    optimized_size BIGINT UNSIGNED NULL,
    width INT UNSIGNED NULL,
    height INT UNSIGNED NULL,
    storage_path VARCHAR(500) NOT NULL,
    original_path VARCHAR(500) NOT NULL,
    thumbnail_path VARCHAR(500) NULL,
    title VARCHAR(255) NULL,
    description TEXT NULL,
    alt_text VARCHAR(500) NULL,
    category VARCHAR(100) NULL,
    visibility VARCHAR(10) NOT NULL DEFAULT 'public',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY media_owner_checksum_unique (owner_type, owner_id, checksum),
    KEY media_category_created_index (category, created_at),
    KEY media_mime_created_index (mime_type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS media_usages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    media_id CHAR(36) NOT NULL,
    resource_type VARCHAR(50) NOT NULL,
    resource_id VARCHAR(100) NOT NULL,
    field VARCHAR(100) NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY media_usage_resource_unique (media_id, resource_type, resource_id, field),
    KEY media_usage_resource_index (resource_type, resource_id),
    CONSTRAINT media_usages_media_id_foreign FOREIGN KEY (media_id) REFERENCES media_assets (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
