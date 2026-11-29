<?php
/**
 * config/website_downloads.php
 * -----------------------------------------------------------
 * ওয়েবসাইট Downloads / Syllabus, Contact Inquiries (website_inquiries),
 * এবং gallery_items.album_id কলাম self-heal করার শেয়ার্ড হেল্পার।
 */

function wd_download_categories(): array
{
    return [
        'Syllabus'          => 'সিলেবাস (Syllabus)',
        'Academic Calendar' => 'একাডেমিক ক্যালেন্ডার (Academic Calendar)',
        'Routine'           => 'রুটিন / সময়সূচি (Routine)',
        'Form'              => 'ফরম (Form)',
        'Circular'          => 'সার্কুলার / প্রজ্ঞাপন (Circular)',
        'Other'             => 'অন্যান্য (Other)',
    ];
}

function wd_ensure_schema(PDO $pdo): void
{
    static $done = [];
    $dbKey = spl_object_id($pdo) . ':' . (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    if (isset($done[$dbKey])) {
        return;
    }

    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS website_downloads (
                id INT AUTO_INCREMENT PRIMARY KEY,
                category ENUM('Syllabus','Academic Calendar','Routine','Form','Circular','Other') NOT NULL DEFAULT 'Syllabus',
                class_id INT NULL,
                title VARCHAR(255) NOT NULL,
                description VARCHAR(500) NULL,
                file_path VARCHAR(255) NULL,
                file_name VARCHAR(255) NULL,
                external_url VARCHAR(255) NULL,
                publish_date DATE NULL,
                sort_order INT NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_cat (category, is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS website_inquiries (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                phone VARCHAR(30) NULL,
                email VARCHAR(150) NULL,
                subject VARCHAR(200) NULL,
                message TEXT NOT NULL,
                branch_id INT NULL,
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                ip_address VARCHAR(64) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_read (is_read, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        if ($pdo->query("SHOW TABLES LIKE 'gallery_items'")->fetch()) {
            $gCols = $pdo->query("SHOW COLUMNS FROM gallery_items")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('album_id', $gCols, true)) {
                $pdo->exec("ALTER TABLE gallery_items ADD COLUMN album_id INT NULL AFTER id");
            }
        }
    } catch (Throwable $e) {
        error_log('wd_ensure_schema warning: ' . $e->getMessage());
    }

    $done[$dbKey] = true;
}
