<?php
declare(strict_types=1);

function api_ensure_tables(PDO $pdo): void
{
    if (function_exists('erp_once_per_pdo') && !erp_once_per_pdo($pdo, 'api_v1_tables')) {
        return;
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS api_refresh_tokens (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            portal VARCHAR(20) NOT NULL,
            user_id INT NOT NULL,
            meta_username VARCHAR(100) NULL,
            guardian_phone VARCHAR(30) NULL,
            branch_id INT NOT NULL DEFAULT 0,
            token_hash CHAR(64) NOT NULL,
            device_id VARCHAR(120) NULL,
            device_name VARCHAR(150) NULL,
            expires_at DATETIME NOT NULL,
            revoked_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_token_hash (token_hash),
            KEY idx_portal_user (portal, user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    try {
        $chkRt = $pdo->prepare(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'api_refresh_tokens' AND COLUMN_NAME = 'meta_username'"
        );
        $chkRt->execute();
        if (!$chkRt->fetch()) {
            $pdo->exec("ALTER TABLE api_refresh_tokens ADD COLUMN meta_username VARCHAR(100) NULL AFTER user_id");
        }
    } catch (Throwable $e) {
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS api_device_tokens (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            portal VARCHAR(20) NOT NULL,
            user_id INT NOT NULL,
            fcm_token VARCHAR(512) NOT NULL,
            platform VARCHAR(20) NOT NULL DEFAULT 'android',
            app_version VARCHAR(30) NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_device (portal, user_id, fcm_token(191))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // Ensure system_users has full_name and role_title (App-Only Communication + User Management)
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS system_users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            branch_id INT NULL,
            user_type VARCHAR(30) NOT NULL,
            username VARCHAR(100) NOT NULL UNIQUE,
            full_name VARCHAR(120) NULL,
            role_title VARCHAR(80) NULL,
            email VARCHAR(150) NULL,
            password VARCHAR(255) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'Active',
            expires_at DATETIME NULL,
            last_login DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    foreach ([
        'full_name' => 'VARCHAR(120) NULL AFTER username',
        'role_title' => 'VARCHAR(80) NULL AFTER full_name',
        'expires_at' => 'DATETIME NULL AFTER status',
    ] as $suCol => $suDef) {
        try {
            $chkSu = $pdo->prepare(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'system_users' AND COLUMN_NAME = ?"
            );
            $chkSu->execute([$suCol]);
            if (!$chkSu->fetch()) {
                $pdo->exec("ALTER TABLE system_users ADD COLUMN `$suCol` $suDef");
            }
        } catch (Throwable $e) {
        }
    }

    // App-only Communication module tables
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS comm_settings (
            id TINYINT PRIMARY KEY DEFAULT 1,
            routing_template VARCHAR(30) NOT NULL DEFAULT 'dedicated_only',
            updated_by VARCHAR(120) NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $pdo->exec("INSERT IGNORE INTO comm_settings (id, routing_template) VALUES (1, 'dedicated_only')");

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS comm_class_teachers (
            class_id INT PRIMARY KEY,
            employee_id INT NOT NULL,
            updated_by VARCHAR(120) NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS comm_dedicated_teachers (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            thread_id BIGINT NULL,
            employee_id INT NOT NULL,
            assigned_by VARCHAR(120) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_thread_emp (thread_id, employee_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS comm_threads (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            channel_type VARCHAR(30) NOT NULL,
            student_id INT NULL,
            class_id INT NULL,
            teacher_id INT NULL,
            admin_user_id INT NULL,
            subject VARCHAR(200) NOT NULL DEFAULT '',
            last_message_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_channel_student (channel_type, student_id),
            KEY idx_channel_teacher (channel_type, teacher_id),
            KEY idx_last_msg (last_message_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    foreach ([
        'broadcast_audience' => 'VARCHAR(30) NULL AFTER admin_user_id',
        'auto_expire_hours' => 'INT NOT NULL DEFAULT 0 AFTER broadcast_audience',
    ] as $ctCol => $ctDef) {
        try {
            $chkCt = $pdo->prepare(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comm_threads' AND COLUMN_NAME = ?"
            );
            $chkCt->execute([$ctCol]);
            if (!$chkCt->fetch()) {
                $pdo->exec("ALTER TABLE comm_threads ADD COLUMN `$ctCol` $ctDef");
            }
        } catch (Throwable $e) {
        }
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS comm_messages (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            thread_id BIGINT NOT NULL,
            sender_portal VARCHAR(20) NOT NULL,
            sender_id INT NOT NULL DEFAULT 0,
            sender_name VARCHAR(150) NOT NULL,
            sender_role_title VARCHAR(100) NOT NULL DEFAULT '',
            message_type VARCHAR(20) NOT NULL DEFAULT 'text',
            body TEXT NOT NULL,
            meeting_url VARCHAR(500) NULL,
            attachment_url VARCHAR(500) NULL,
            attachment_name VARCHAR(255) NULL,
            attachment_mime VARCHAR(120) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_thread_created (thread_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    foreach ([
        'attachment_url' => 'VARCHAR(500) NULL AFTER meeting_url',
        'attachment_name' => 'VARCHAR(255) NULL AFTER attachment_url',
        'attachment_mime' => 'VARCHAR(120) NULL AFTER attachment_name',
        'attachment_size' => 'INT NULL AFTER attachment_mime',
        'reply_to_message_id' => 'BIGINT NULL AFTER attachment_size',
        'is_deleted' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER reply_to_message_id',
        'is_pinned' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER is_deleted',
        'is_edited' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER is_pinned',
        'edited_at' => 'DATETIME NULL AFTER is_edited',
        'forwarded_from_id' => 'BIGINT NULL AFTER edited_at',
        'card_json' => 'TEXT NULL AFTER forwarded_from_id',
        'expires_at' => 'DATETIME NULL AFTER card_json',
    ] as $cmCol => $cmDef) {
        try {
            $chkCm = $pdo->prepare(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comm_messages' AND COLUMN_NAME = ?"
            );
            $chkCm->execute([$cmCol]);
            if (!$chkCm->fetch()) {
                $pdo->exec("ALTER TABLE comm_messages ADD COLUMN `$cmCol` $cmDef");
            }
        } catch (Throwable $e) {
        }
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS comm_group_members (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            thread_id BIGINT NOT NULL,
            member_portal VARCHAR(20) NOT NULL,
            member_id INT NOT NULL,
            member_name VARCHAR(150) NOT NULL DEFAULT '',
            added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_thread_member (thread_id, member_portal, member_id),
            KEY idx_member_lookup (member_portal, member_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS comm_message_reactions (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            message_id BIGINT NOT NULL,
            actor_portal VARCHAR(20) NOT NULL,
            actor_id INT NOT NULL,
            emoji VARCHAR(16) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_msg_actor_emoji (message_id, actor_portal, actor_id, emoji),
            KEY idx_msg_id (message_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS comm_thread_reads (
            thread_id BIGINT NOT NULL,
            actor_portal VARCHAR(20) NOT NULL,
            actor_id INT NOT NULL,
            last_read_message_id BIGINT NOT NULL DEFAULT 0,
            read_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (thread_id, actor_portal, actor_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS comm_message_stars (
            message_id BIGINT NOT NULL,
            actor_portal VARCHAR(20) NOT NULL,
            actor_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (message_id, actor_portal, actor_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS comm_polls (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            message_id BIGINT NOT NULL,
            thread_id BIGINT NOT NULL,
            question VARCHAR(300) NOT NULL,
            options_json TEXT NOT NULL,
            allow_multiple TINYINT(1) NOT NULL DEFAULT 0,
            is_closed TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_poll_msg (message_id),
            KEY idx_poll_thread (thread_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS comm_poll_votes (
            poll_id BIGINT NOT NULL,
            option_index TINYINT NOT NULL,
            actor_portal VARCHAR(20) NOT NULL,
            actor_id INT NOT NULL,
            actor_name VARCHAR(150) NOT NULL DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (poll_id, actor_portal, actor_id, option_index),
            KEY idx_vote_poll (poll_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS comm_typing_status (
            thread_id BIGINT NOT NULL,
            actor_portal VARCHAR(20) NOT NULL,
            actor_id INT NOT NULL,
            actor_name VARCHAR(150) NOT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (thread_id, actor_portal, actor_id),
            KEY idx_typing_thread_time (thread_id, updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // Ensure multi-branch column exists on core tables used by API v1
    try {
        require_once __DIR__ . '/../../config/branch_scope.php';
        foreach (['students', 'employees', 'notices', 'academic_sections', 'academic_shifts', 'routines'] as $bTbl) {
            try {
                branch_ensure_column($pdo, $bTbl);
            } catch (Throwable $eB) {
            }
        }
    } catch (Throwable $eBs) {
    }

    // Ensure notices has extended columns (added lazily by web admin/website.php)
    foreach ([
        'body' => 'LONGTEXT NULL AFTER notice_date',
        'attachment_path' => 'VARCHAR(255) NULL',
        'attachment_name' => 'VARCHAR(255) NULL',
    ] as $nCol => $nDef) {
        try {
            $chkN = $pdo->prepare(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notices' AND COLUMN_NAME = ?"
            );
            $chkN->execute([$nCol]);
            if (!$chkN->fetch()) {
                $pdo->exec("ALTER TABLE notices ADD COLUMN `$nCol` $nDef");
            }
        } catch (Throwable $eN) {
        }
    }
}

function api_check_rate_limit(PDO $pdo, string $scope, ?string $account = null): void
{
    if (erp_is_demo() || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    require_once __DIR__ . '/../../config/auth_rate_limit.php';
    if (erp_once_per_pdo($pdo, 'auth_limits')) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS auth_limits(bucket CHAR(64) PRIMARY KEY,window_start BIGINT NOT NULL,attempts INT NOT NULL DEFAULT 0) ENGINE=InnoDB");
    }
    $secret = erp_env_nonempty(
        'AUTH_RATE_SECRET',
        erp_env_nonempty('LEAD_REQUEST_SALT', erp_env_nonempty('TENANT_DB_PASS', erp_env_nonempty('MASTER_DB_PASS', '')))
    );
    if (strlen($secret) < 32) {
        $secret = hash('sha256', __DIR__ . '|' . erp_host() . '|' . $secret);
    }
    $ip = erp_rate_limit_client_ip();
    $window = intdiv(time(), 900) * 900;
    $buckets = [
        [hash_hmac('sha256', $scope . '|ip|' . $ip, $secret), 60],
    ];
    $acct = strtolower(trim((string) ($account ?? '')));
    if ($acct !== '') {
        $buckets[] = [hash_hmac('sha256', $scope . '|acct|' . $ip . '|' . $acct, $secret), 15];
    }
    $pdo->beginTransaction();
    try {
        foreach ($buckets as [$bucket, $limit]) {
            $pdo->prepare('INSERT IGNORE INTO auth_limits(bucket,window_start,attempts) VALUES(?,?,0)')->execute([$bucket, $window]);
            $q = $pdo->prepare('SELECT window_start,attempts FROM auth_limits WHERE bucket=? FOR UPDATE');
            $q->execute([$bucket]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            $attempts = (int) ($row['window_start'] ?? 0) === $window ? (int) ($row['attempts'] ?? 0) : 0;
            if ($attempts >= $limit) {
                $pdo->commit();
                header('Retry-After: ' . ($window + 900 - time()));
                api_err('অনেকবার চেষ্টা করা হয়েছে। কিছুক্ষণ পর আবার চেষ্টা করুন।', 429, 'RATE_LIMITED');
            }
            $pdo->prepare('UPDATE auth_limits SET window_start=?,attempts=? WHERE bucket=?')->execute([$window, $attempts + 1, $bucket]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
