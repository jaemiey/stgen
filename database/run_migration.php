<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$db = $GLOBALS['app_db'];
if (!$db instanceof PDO) {
    fwrite(STDERR, "DB not connected\n");
    exit(1);
}

function columnExists(PDO $db, string $table, string $column): bool
{
    $stmt = $db->prepare(
        "SELECT COUNT(*) FROM information_schema.COLUMNS 
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c"
    );
    $stmt->execute(['t' => $table, 'c' => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function indexExists(PDO $db, string $table, string $index): bool
{
    $stmt = $db->prepare(
        "SELECT COUNT(*) FROM information_schema.STATISTICS 
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i"
    );
    $stmt->execute(['t' => $table, 'i' => $index]);
    return (int) $stmt->fetchColumn() > 0;
}

function tableExists(PDO $db, string $table): bool
{
    $stmt = $db->prepare(
        "SELECT COUNT(*) FROM information_schema.TABLES 
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t"
    );
    $stmt->execute(['t' => $table]);
    return (int) $stmt->fetchColumn() > 0;
}

$steps = [];

// 1. Upgrade source_mode ENUM to include sent_date and serial_number
$steps[] = function (PDO $db): void {
    $db->exec("ALTER TABLE template_layers MODIFY source_mode ENUM('static', 'placeholder', 'sent_date', 'serial_number') NOT NULL DEFAULT 'static'");
    echo "OK: Updated source_mode ENUM (added serial_number)\n";
};

// 2. Create template_pages table if not exists
$steps[] = function (PDO $db): void {
    if (tableExists($db, 'template_pages')) {
        echo "SKIP: template_pages already exists\n";
        return;
    }
    $db->exec("CREATE TABLE template_pages (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "OK: Created template_pages table\n";
};

// 3. Add page_id column to template_layers if not exists
$steps[] = function (PDO $db): void {
    if (columnExists($db, 'template_layers', 'page_id')) {
        echo "SKIP: page_id column already exists\n";
        return;
    }
    $db->exec("ALTER TABLE template_layers ADD COLUMN page_id BIGINT UNSIGNED DEFAULT NULL");
    echo "OK: Added page_id column\n";
};

// 4. Add idx_layers_page index if not exists
$steps[] = function (PDO $db): void {
    if (indexExists($db, 'template_layers', 'idx_layers_page')) {
        echo "SKIP: idx_layers_page index already exists\n";
        return;
    }
    $db->exec("ALTER TABLE template_layers ADD INDEX idx_layers_page (page_id)");
    echo "OK: Added idx_layers_page index\n";
};

// 5. Drop old uniq_template_placeholder index if exists
$steps[] = function (PDO $db): void {
    if (!indexExists($db, 'template_layers', 'uniq_template_placeholder')) {
        echo "SKIP: uniq_template_placeholder index already dropped\n";
        return;
    }
    $db->exec("ALTER TABLE template_layers DROP INDEX uniq_template_placeholder");
    echo "OK: Dropped uniq_template_placeholder index\n";
};

// 6. Add new uniq_page_placeholder unique index if not exists
$steps[] = function (PDO $db): void {
    if (indexExists($db, 'template_layers', 'uniq_page_placeholder')) {
        echo "SKIP: uniq_page_placeholder index already exists\n";
        return;
    }
    $db->exec("ALTER TABLE template_layers ADD UNIQUE KEY uniq_page_placeholder (template_id, page_id, placeholder_key)");
    echo "OK: Added uniq_page_placeholder unique index\n";
};

// 7. Create template_attachments table if not exists
$steps[] = function (PDO $db): void {
    if (tableExists($db, 'template_attachments')) {
        echo "SKIP: template_attachments already exists\n";
        return;
    }
    $db->exec("CREATE TABLE template_attachments (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        template_id BIGINT UNSIGNED NOT NULL,
        original_name VARCHAR(255) NOT NULL,
        relative_path VARCHAR(500) NOT NULL,
        mime_type VARCHAR(120) NOT NULL DEFAULT 'application/pdf',
        file_size INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_attachments_template (template_id),
        CONSTRAINT fk_attachments_template FOREIGN KEY (template_id) REFERENCES templates(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "OK: Created template_attachments table\n";
};

// 8. Create letter_categories table for serial numbers
$steps[] = function (PDO $db): void {
    if (tableExists($db, 'letter_categories')) {
        echo "SKIP: letter_categories already exists\n";
        return;
    }
    $db->exec("CREATE TABLE letter_categories (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(191) NOT NULL,
        starting_number BIGINT NOT NULL DEFAULT 1,
        current_number BIGINT UNSIGNED DEFAULT NULL,
        status ENUM('active','inactive') NOT NULL DEFAULT 'active',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_category_name (name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    echo "OK: Created letter_categories table\n";
};

// 9. Add category_id column to templates
$steps[] = function (PDO $db): void {
    if (columnExists($db, 'templates', 'category_id')) {
        echo "SKIP: templates.category_id already exists\n";
        return;
    }
    $db->exec("ALTER TABLE templates ADD COLUMN category_id BIGINT UNSIGNED DEFAULT NULL");
    echo "OK: Added templates.category_id column\n";
};

// 10. Add idx_templates_category index
$steps[] = function (PDO $db): void {
    if (indexExists($db, 'templates', 'idx_templates_category')) {
        echo "SKIP: idx_templates_category already exists\n";
        return;
    }
    $db->exec("ALTER TABLE templates ADD INDEX idx_templates_category (category_id)");
    echo "OK: Added idx_templates_category index\n";
};

// 11. Add category_id and serial_number columns to generation_outputs
$steps[] = function (PDO $db): void {
    $added = false;
    if (!columnExists($db, 'generation_outputs', 'category_id')) {
        $db->exec("ALTER TABLE generation_outputs ADD COLUMN category_id BIGINT UNSIGNED DEFAULT NULL");
        echo "OK: Added generation_outputs.category_id column\n";
        $added = true;
    } else {
        echo "SKIP: generation_outputs.category_id already exists\n";
    }
    if (!columnExists($db, 'generation_outputs', 'serial_number')) {
        $db->exec("ALTER TABLE generation_outputs ADD COLUMN serial_number BIGINT UNSIGNED DEFAULT NULL");
        echo "OK: Added generation_outputs.serial_number column\n";
        $added = true;
    } else {
        echo "SKIP: generation_outputs.serial_number already exists\n";
    }
    if (!$added) {
        echo "SKIP: generation_outputs serial columns already exist\n";
    }
};

// 12. Add unique index uniq_output_category_serial (category_id, serial_number)
$steps[] = function (PDO $db): void {
    if (indexExists($db, 'generation_outputs', 'uniq_output_category_serial')) {
        echo "SKIP: uniq_output_category_serial already exists\n";
        return;
    }
    $db->exec("ALTER TABLE generation_outputs ADD UNIQUE KEY uniq_output_category_serial (category_id, serial_number)");
    echo "OK: Added uniq_output_category_serial unique index\n";
};

$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

foreach ($steps as $i => $step) {
    try {
        $step($db);
    } catch (Throwable $e) {
        fwrite(STDERR, "ERROR at step " . ($i + 1) . ": " . $e->getMessage() . "\n");
        exit(1);
    }
}

echo "\nMigration completed successfully.\n";
