ALTER TABLE template_layers MODIFY source_mode ENUM('static', 'placeholder', 'sent_date') NOT NULL DEFAULT 'static';

CREATE TABLE IF NOT EXISTS template_pages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    template_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL DEFAULT 'Page',
    page_index INT NOT NULL DEFAULT 0,
    background_path VARCHAR(255) NOT NULL DEFAULT '',
    canvas_width INT NOT NULL DEFAULT 1200,
    canvas_height INT NOT NULL DEFAULT 675,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_pages_template (template_id),
    INDEX idx_pages_order (template_id, page_index),
    CONSTRAINT fk_pages_template FOREIGN KEY (template_id) REFERENCES templates(id) ON DELETE CASCADE
);

ALTER TABLE template_layers ADD COLUMN IF NOT EXISTS page_id BIGINT UNSIGNED DEFAULT NULL;
ALTER TABLE template_layers ADD INDEX IF NOT EXISTS idx_layers_page (page_id);
ALTER TABLE template_layers DROP INDEX IF EXISTS uniq_template_placeholder;
ALTER TABLE template_layers ADD UNIQUE KEY IF NOT EXISTS uniq_page_placeholder (template_id, page_id, placeholder_key);

CREATE TABLE IF NOT EXISTS template_attachments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    template_id BIGINT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    relative_path VARCHAR(500) NOT NULL,
    mime_type VARCHAR(120) NOT NULL DEFAULT 'application/pdf',
    file_size INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_attachments_template (template_id),
    CONSTRAINT fk_attachments_template FOREIGN KEY (template_id) REFERENCES templates(id) ON DELETE CASCADE
);
