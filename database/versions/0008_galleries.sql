-- Modular CMS schema contract 0008: galleries and ordered media references.
CREATE TABLE IF NOT EXISTS galleries (
 id CHAR(36) NOT NULL, title VARCHAR(255) NOT NULL, description TEXT NULL,
 featured_media_id CHAR(36) NULL, display_mode VARCHAR(12) NOT NULL DEFAULT 'grid',
 columns TINYINT UNSIGNED NOT NULL DEFAULT 3, lightbox TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, PRIMARY KEY (id), KEY galleries_updated_at_index (updated_at),
 CONSTRAINT galleries_featured_media_id_foreign FOREIGN KEY (featured_media_id) REFERENCES media_assets(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS gallery_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, gallery_id CHAR(36) NOT NULL, media_id CHAR(36) NOT NULL,
 position INT UNSIGNED NOT NULL DEFAULT 0, title VARCHAR(255) NULL, description TEXT NULL, alt_text VARCHAR(500) NULL,
 created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, PRIMARY KEY(id), UNIQUE KEY gallery_items_gallery_id_media_id_unique(gallery_id,media_id),
 UNIQUE KEY gallery_items_gallery_id_position_unique(gallery_id,position),
 CONSTRAINT gallery_items_gallery_id_foreign FOREIGN KEY(gallery_id) REFERENCES galleries(id) ON DELETE CASCADE,
 CONSTRAINT gallery_items_media_id_foreign FOREIGN KEY(media_id) REFERENCES media_assets(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS gallery_usages (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, gallery_id CHAR(36) NOT NULL, resource_type VARCHAR(40) NOT NULL,
 resource_id VARCHAR(100) NOT NULL, field VARCHAR(80) NOT NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
 PRIMARY KEY(id), UNIQUE KEY gallery_usages_gallery_id_resource_type_resource_id_field_unique(gallery_id,resource_type,resource_id,field),
 CONSTRAINT gallery_usages_gallery_id_foreign FOREIGN KEY(gallery_id) REFERENCES galleries(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
