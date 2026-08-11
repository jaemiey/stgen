-- Allow jobs to be created without a CSV upload.
ALTER TABLE generation_jobs MODIFY csv_upload_id BIGINT UNSIGNED DEFAULT NULL;
ALTER TABLE templates ADD COLUMN IF NOT EXISTS email_subject VARCHAR(255) NOT NULL DEFAULT '';
ALTER TABLE templates ADD COLUMN IF NOT EXISTS email_body_html LONGTEXT NULL;
ALTER TABLE templates ADD COLUMN IF NOT EXISTS whatsapp_body_text LONGTEXT NULL;
ALTER TABLE generation_jobs ADD COLUMN IF NOT EXISTS delivery_mode VARCHAR(20) NOT NULL DEFAULT 'email';
ALTER TABLE generation_jobs ADD COLUMN IF NOT EXISTS whatsapp_column VARCHAR(120) DEFAULT NULL;
ALTER TABLE email_deliveries ADD COLUMN IF NOT EXISTS channel VARCHAR(20) NOT NULL DEFAULT 'email';

CREATE TABLE IF NOT EXISTS templates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    background_path VARCHAR(255) NOT NULL,
    canvas_width INT NOT NULL,
    canvas_height INT NOT NULL,
    email_subject VARCHAR(255) NOT NULL DEFAULT '',
    email_body_html LONGTEXT NULL,
    whatsapp_body_text LONGTEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_templates_active (is_active),
    INDEX idx_templates_name (name)
);

CREATE TABLE IF NOT EXISTS template_layers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    template_id BIGINT UNSIGNED NOT NULL,
    layer_type ENUM('text', 'image') NOT NULL,
    source_mode ENUM('static', 'placeholder') NOT NULL DEFAULT 'static',
    label VARCHAR(120) NOT NULL,
    placeholder_key VARCHAR(120) DEFAULT NULL,
    pos_x DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    pos_y DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    box_width DECIMAL(10,2) DEFAULT NULL,
    box_height DECIMAL(10,2) DEFAULT NULL,
    rotation_deg DECIMAL(7,2) NOT NULL DEFAULT 0.00,
    z_index INT NOT NULL DEFAULT 1,
    opacity DECIMAL(4,2) NOT NULL DEFAULT 1.00,
    is_visible TINYINT(1) NOT NULL DEFAULT 1,
    text_content LONGTEXT DEFAULT NULL,
    image_path VARCHAR(255) DEFAULT NULL,
    style_json JSON NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_template_placeholder (template_id, placeholder_key),
    INDEX idx_layers_template (template_id),
    INDEX idx_layers_order (template_id, z_index)
);

CREATE TABLE IF NOT EXISTS csv_uploads (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    original_name VARCHAR(255) NOT NULL,
    stored_path VARCHAR(255) NOT NULL,
    row_count INT NOT NULL DEFAULT 0,
    header_json JSON NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS generation_jobs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    template_id BIGINT UNSIGNED NOT NULL,
    csv_upload_id BIGINT UNSIGNED DEFAULT NULL,
    name VARCHAR(150) NOT NULL,
    mapping_json JSON NOT NULL,
    email_column VARCHAR(120) DEFAULT NULL,
    whatsapp_column VARCHAR(120) DEFAULT NULL,
    delivery_mode VARCHAR(20) NOT NULL DEFAULT 'email',
    status ENUM('draft', 'ready', 'generating', 'generated', 'sending', 'completed', 'failed') NOT NULL DEFAULT 'draft',
    total_rows INT NOT NULL DEFAULT 0,
    generated_rows INT NOT NULL DEFAULT 0,
    emailed_rows INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_jobs_template (template_id),
    INDEX idx_jobs_status (status)
);

CREATE TABLE IF NOT EXISTS generation_outputs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_id BIGINT UNSIGNED NOT NULL,
    row_index INT NOT NULL,
    row_identifier VARCHAR(190) DEFAULT NULL,
    output_path VARCHAR(255) NOT NULL,
    output_filename VARCHAR(255) NOT NULL,
    status ENUM('pending', 'generated', 'failed') NOT NULL DEFAULT 'pending',
    error_message TEXT DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_output_row (job_id, row_index),
    INDEX idx_outputs_job (job_id),
    INDEX idx_outputs_status (status)
);

CREATE TABLE IF NOT EXISTS email_deliveries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    job_id BIGINT UNSIGNED NOT NULL,
    output_id BIGINT UNSIGNED DEFAULT NULL,
    row_index INT NOT NULL,
    recipient_email VARCHAR(190) NOT NULL,
    channel VARCHAR(20) NOT NULL DEFAULT 'email',
    subject_line VARCHAR(255) NOT NULL,
    status ENUM('queued', 'sent', 'failed') NOT NULL DEFAULT 'queued',
    error_message TEXT DEFAULT NULL,
    sent_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_deliveries_job (job_id),
    INDEX idx_deliveries_status (status),
    INDEX idx_deliveries_recipient (recipient_email)
);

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
