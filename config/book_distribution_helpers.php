<?php
declare(strict_types=1);

/**
 * config/book_distribution_helpers.php
 * -----------------------------------------------------------
 * Schema management, class-wise book set configuration, status calculation,
 * phone resolution, and batch persistence helpers for Student Book Distribution
 * Sheet (শিক্ষার্থীদের বই বিতরণ শিট).
 */

require_once __DIR__ . '/sms.php';
require_once __DIR__ . '/student_schema_helpers.php';

if (!function_exists('bds_e')) {
    function bds_e(mixed $val): string
    {
        return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('bds_ensure_schema')) {
    function bds_ensure_schema(PDO $pdo, bool $force = false): void
    {
        if (!$force && function_exists('erp_once_per_pdo')) {
            $dbScope = '';
            try {
                if (erp_student_schema_driver($pdo) !== 'sqlite') {
                    $dbScope = (string) ($pdo->query('SELECT DATABASE()')->fetchColumn() ?: '');
                }
            } catch (Throwable $e) {
                $dbScope = '';
            }
            if (!erp_once_per_pdo($pdo, 'bds_schema_v1:' . $dbScope)) {
                return;
            }
        }

        $driver = erp_student_schema_driver($pdo);

        try {
            if ($driver === 'sqlite') {
                $pdo->exec(
                    "CREATE TABLE IF NOT EXISTS student_book_distributions (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        branch_id INTEGER NULL DEFAULT NULL,
                        session_id INTEGER NOT NULL DEFAULT 0,
                        class_id INTEGER NOT NULL DEFAULT 0,
                        student_id INTEGER NOT NULL,
                        total_books INTEGER NOT NULL DEFAULT 0,
                        books_received INTEGER NOT NULL DEFAULT 0,
                        received_books_list TEXT NULL,
                        pending_books TEXT NULL,
                        distribution_status VARCHAR(20) NOT NULL DEFAULT 'Not Given',
                        distribution_date DATE NULL DEFAULT NULL,
                        receiver_name_sign VARCHAR(150) NULL DEFAULT NULL,
                        remarks VARCHAR(255) NULL DEFAULT NULL,
                        updated_by VARCHAR(100) NULL DEFAULT NULL,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        UNIQUE (student_id, session_id)
                    )"
                );
            } else {
                $pdo->exec(
                    "CREATE TABLE IF NOT EXISTS student_book_distributions (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        branch_id INT NULL DEFAULT NULL,
                        session_id INT NOT NULL DEFAULT 0,
                        class_id INT NOT NULL DEFAULT 0,
                        student_id INT NOT NULL,
                        total_books INT NOT NULL DEFAULT 0,
                        books_received INT NOT NULL DEFAULT 0,
                        received_books_list TEXT NULL,
                        pending_books TEXT NULL,
                        distribution_status VARCHAR(20) NOT NULL DEFAULT 'Not Given',
                        distribution_date DATE NULL DEFAULT NULL,
                        receiver_name_sign VARCHAR(150) NULL DEFAULT NULL,
                        remarks VARCHAR(255) NULL DEFAULT NULL,
                        updated_by VARCHAR(100) NULL DEFAULT NULL,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        UNIQUE KEY uniq_bds_student_session (student_id, session_id),
                        INDEX idx_bds_session_class (session_id, class_id),
                        INDEX idx_bds_status (distribution_status),
                        INDEX idx_bds_branch (branch_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            }
        } catch (Throwable $e) {
            error_log('[bds_ensure_schema] student_book_distributions CREATE skipped: ' . $e->getMessage());
        }

        try {
            if ($driver === 'sqlite') {
                $pdo->exec(
                    "CREATE TABLE IF NOT EXISTS class_book_set_configs (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        branch_id INTEGER NULL DEFAULT NULL,
                        session_id INTEGER NOT NULL DEFAULT 0,
                        class_id INTEGER NOT NULL,
                        total_books INTEGER NOT NULL DEFAULT 0,
                        book_names_csv TEXT NULL,
                        updated_by VARCHAR(100) NULL DEFAULT NULL,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        UNIQUE (session_id, class_id)
                    )"
                );
            } else {
                $pdo->exec(
                    "CREATE TABLE IF NOT EXISTS class_book_set_configs (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        branch_id INT NULL DEFAULT NULL,
                        session_id INT NOT NULL DEFAULT 0,
                        class_id INT NOT NULL,
                        total_books INT NOT NULL DEFAULT 0,
                        book_names_csv TEXT NULL,
                        updated_by VARCHAR(100) NULL DEFAULT NULL,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        UNIQUE KEY uniq_cbs_session_class (session_id, class_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            }
        } catch (Throwable $e) {
            error_log('[bds_ensure_schema] class_book_set_configs CREATE skipped: ' . $e->getMessage());
        }
    }
}

if (!function_exists('bds_parse_book_names')) {
    /**
     * কমা বা নতুন লাইনে লেখা বইয়ের তালিকা থেকে পরিষ্কার ইউনিক অ্যারে তৈরি করে।
     *
     * @return array<int, string>
     */
    function bds_parse_book_names(?string $raw): array
    {
        $s = trim((string) ($raw ?? ''));
        if ($s === '') {
            return [];
        }
        $parts = preg_split('/[\r\n,;|]+/u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [];
        $seen = [];
        foreach ($parts as $p) {
            $clean = trim(preg_replace('/\s+/u', ' ', $p) ?? '');
            if ($clean === '' || in_array(mb_strtolower($clean), ['নাই', 'নেই', 'none', 'nil', 'n/a', '-'], true)) {
                continue;
            }
            $key = mb_strtolower($clean);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $clean;
            }
        }
        return $out;
    }
}

if (!function_exists('bds_compute_status')) {
    /**
     * কয়টি বই নিল (books_received), মোট বই (total_books) এবং কি কি বই বাকি আছে (pending_books) দেখে
     * স্বয়ংক্রিয়ভাবে স্ট্যাটাস নির্ধারণ করে: 'Complete' | 'Partial' | 'Not Given'
     */
    function bds_compute_status(int $totalBooks, int $booksReceived, ?string $pendingBooks, string $explicitStatus = ''): string
    {
        $explicit = trim($explicitStatus);
        if (in_array($explicit, ['Complete', 'Partial', 'Not Given'], true)) {
            return $explicit;
        }

        $pendingList = bds_parse_book_names($pendingBooks);
        $hasPendingText = count($pendingList) > 0;

        if ($booksReceived <= 0 && !$hasPendingText) {
            return 'Not Given';
        }
        if ($hasPendingText) {
            return 'Partial';
        }
        if ($totalBooks > 0 && $booksReceived < $totalBooks) {
            return 'Partial';
        }
        if ($booksReceived > 0) {
            return 'Complete';
        }
        return 'Not Given';
    }
}

if (!function_exists('bds_resolve_student_phones')) {
    /**
     * শিক্ষার্থীর অভিভাবক/বাবা/মা/নিজের নম্বর থেকে প্রধান মোবাইল ও অতিরিক্ত মোবাইল নম্বর বের করে।
     *
     * @return array{primary:string,secondary:string,display:string}
     */
    function bds_resolve_student_phones(array $stu): array
    {
        $found = [];
        foreach (['guardian_phone', 'father_phone', 'mother_phone', 'mobile'] as $col) {
            $raw = trim((string) ($stu[$col] ?? ''));
            if ($raw === '') {
                continue;
            }
            $loc = sms_phone_to_local11($raw);
            $val = $loc !== '' ? $loc : $raw;
            if (!in_array($val, $found, true)) {
                $found[] = $val;
            }
        }
        $primary   = $found[0] ?? '';
        $secondary = $found[1] ?? '';
        $display   = $primary !== ''
            ? ($secondary !== '' ? ($primary . ', ' . $secondary) : $primary)
            : '';
        return [
            'primary'   => $primary,
            'secondary' => $secondary,
            'display'   => $display,
        ];
    }
}

if (!function_exists('bds_get_class_book_configs')) {
    /**
     * প্রতিটি ক্লাসের জন্য কনফিগার করা বইয়ের সেট (না থাকলে academic_subjects থেকে অটো-ডিফল্ট) রিটার্ন করে।
     *
     * @return array<int, array{total_books:int,book_names:array<int,string>,book_names_csv:string,from_config:bool}>
     */
    function bds_get_class_book_configs(PDO $pdo, int $sessionId): array
    {
        bds_ensure_schema($pdo);
        $configs = [];

        // 1. Load active subjects per class as smart default fallback
        $subjectsByClass = [];
        try {
            $subRows = $pdo->query(
                "SELECT class_id, subject_name FROM academic_subjects WHERE status = 'Active' ORDER BY id ASC"
            )->fetchAll(PDO::FETCH_ASSOC);
            foreach ($subRows as $sr) {
                $cid = (int) ($sr['class_id'] ?? 0);
                $sname = trim((string) ($sr['subject_name'] ?? ''));
                if ($cid > 0 && $sname !== '') {
                    $subjectsByClass[$cid][] = $sname;
                }
            }
        } catch (Throwable $e) {
        }

        foreach ($subjectsByClass as $cid => $names) {
            $uniq = array_values(array_unique($names));
            $configs[$cid] = [
                'total_books'    => count($uniq),
                'book_names'     => $uniq,
                'book_names_csv' => implode(', ', $uniq),
                'from_config'    => false,
            ];
        }

        // 2. Overlay saved class_book_set_configs for this session (or session 0 fallback)
        try {
            $st = $pdo->prepare(
                "SELECT class_id, session_id, total_books, book_names_csv
                 FROM class_book_set_configs
                 WHERE session_id IN (0, ?)
                 ORDER BY CASE WHEN session_id = ? THEN 1 ELSE 0 END ASC"
            );
            $st->execute([$sessionId, $sessionId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $cr) {
                $cid = (int) ($cr['class_id'] ?? 0);
                if ($cid <= 0) {
                    continue;
                }
                $parsedNames = bds_parse_book_names((string) ($cr['book_names_csv'] ?? ''));
                $tot = max(0, (int) ($cr['total_books'] ?? 0));
                if ($tot === 0 && count($parsedNames) > 0) {
                    $tot = count($parsedNames);
                }
                if (empty($parsedNames) && isset($configs[$cid]['book_names'])) {
                    $parsedNames = $configs[$cid]['book_names'];
                }
                $configs[$cid] = [
                    'total_books'    => $tot,
                    'book_names'     => $parsedNames,
                    'book_names_csv' => implode(', ', $parsedNames),
                    'from_config'    => true,
                ];
            }
        } catch (Throwable $e) {
        }

        return $configs;
    }
}

if (!function_exists('bds_save_class_book_config')) {
    function bds_save_class_book_config(PDO $pdo, int $sessionId, int $classId, int $totalBooks, string $bookNamesCsv, string $updatedBy = ''): bool
    {
        if ($classId <= 0) {
            return false;
        }
        bds_ensure_schema($pdo);
        $names = bds_parse_book_names($bookNamesCsv);
        $cleanCsv = implode(', ', $names);
        $tot = max(0, $totalBooks);
        if ($tot === 0 && count($names) > 0) {
            $tot = count($names);
        }
        $bid = function_exists('branch_current_id') ? branch_current_id() : null;
        $ses = max(0, $sessionId);
        $by  = mb_substr($updatedBy, 0, 100);
        $chk = $pdo->prepare("SELECT id FROM class_book_set_configs WHERE session_id = ? AND class_id = ? LIMIT 1");
        $chk->execute([$ses, $classId]);
        $existingId = $chk->fetchColumn();
        if ($existingId) {
            $upd = $pdo->prepare(
                "UPDATE class_book_set_configs
                 SET branch_id = ?, total_books = ?, book_names_csv = ?, updated_by = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?"
            );
            return $upd->execute([$bid, $tot, $cleanCsv, $by, (int) $existingId]);
        }
        $ins = $pdo->prepare(
            "INSERT INTO class_book_set_configs (branch_id, session_id, class_id, total_books, book_names_csv, updated_by)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        return $ins->execute([$bid, $ses, $classId, $tot, $cleanCsv, $by]);
    }
}

if (!function_exists('bds_save_distribution_rows')) {
    /**
     * এক বা একাধিক শিক্ষার্থীর বই বিতরণের তথ্য সেভ/আপডেট করে।
     *
     * @param array<int|string, array<string, mixed>> $rows Keyed by student_id or list with student_id
     * @return int Number of student rows saved
     */
    function bds_save_distribution_rows(PDO $pdo, int $defaultSessionId, array $rows, string $updatedBy = ''): int
    {
        if (!$rows) {
            return 0;
        }
        bds_ensure_schema($pdo);
        $bid = function_exists('branch_current_id') ? branch_current_id() : null;

        $saved = 0;
        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }

        try {
            $stuMetaSt = $pdo->prepare("SELECT id, session_id, class_id, branch_id FROM students WHERE id = ? LIMIT 1");
            $findSt    = $pdo->prepare("SELECT id FROM student_book_distributions WHERE student_id = ? AND session_id = ? LIMIT 1");
            $insertSt  = $pdo->prepare(
                "INSERT INTO student_book_distributions
                    (branch_id, session_id, class_id, student_id, total_books, books_received,
                     received_books_list, pending_books, distribution_status, distribution_date,
                     receiver_name_sign, remarks, updated_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $updateSt  = $pdo->prepare(
                "UPDATE student_book_distributions
                 SET branch_id = ?, class_id = ?, total_books = ?, books_received = ?,
                     received_books_list = ?, pending_books = ?, distribution_status = ?,
                     distribution_date = ?, receiver_name_sign = ?, remarks = ?,
                     updated_by = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?"
            );

            foreach ($rows as $keySid => $r) {
                if (!is_array($r)) {
                    continue;
                }
                $sid = isset($r['student_id']) ? (int) $r['student_id'] : (int) $keySid;
                if ($sid <= 0) {
                    continue;
                }
                if (function_exists('branch_student_ok') && !branch_student_ok($pdo, $sid)) {
                    continue;
                }

                $stuMetaSt->execute([$sid]);
                $stuMeta = $stuMetaSt->fetch(PDO::FETCH_ASSOC);
                if (!$stuMeta) {
                    continue;
                }

                $rowSessionId = $defaultSessionId > 0
                    ? $defaultSessionId
                    : (int) ($stuMeta['session_id'] ?? 0);
                $rowClassId = (int) ($stuMeta['class_id'] ?? 0);
                $rowBranchId = $stuMeta['branch_id'] !== null ? (int) $stuMeta['branch_id'] : $bid;

                $totalBooks    = max(0, min(999, (int) ($r['total_books'] ?? 0)));
                $booksReceived = max(0, min(999, (int) ($r['books_received'] ?? 0)));
                $pendingRaw    = trim((string) ($r['pending_books'] ?? ''));
                $receivedList  = trim((string) ($r['received_books_list'] ?? ''));
                $remarks       = mb_substr(trim((string) ($r['remarks'] ?? '')), 0, 255);
                $receiverSign  = mb_substr(trim((string) ($r['receiver_name_sign'] ?? '')), 0, 150);

                $dateRaw = trim((string) ($r['distribution_date'] ?? ''));
                $distDate = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateRaw) && $dateRaw !== '0000-00-00')
                    ? $dateRaw
                    : null;

                $explicitSt = trim((string) ($r['distribution_status'] ?? ''));
                $status = bds_compute_status($totalBooks, $booksReceived, $pendingRaw, $explicitSt);

                if ($status === 'Complete' && $distDate === null) {
                    $distDate = date('Y-m-d');
                } elseif ($status === 'Partial' && $booksReceived > 0 && $distDate === null) {
                    $distDate = date('Y-m-d');
                }

                // স্ট্যাটাস Complete হলে বাকি বই ঘরে 'নাই' না রেখে ফাঁকা/পরিষ্কার রাখা যেন রিপোর্টে স্পষ্টভাবে 'বাকি নেই' দেখায়
                if ($status === 'Complete' && in_array(mb_strtolower($pendingRaw), ['নাই', 'নেই', 'none', '-'], true)) {
                    $pendingRaw = '';
                }

                $byUser = mb_substr($updatedBy !== '' ? $updatedBy : 'admin', 0, 100);
                $findSt->execute([$sid, $rowSessionId]);
                $existingRowId = $findSt->fetchColumn();
                if ($existingRowId) {
                    $updateSt->execute([
                        $rowBranchId,
                        $rowClassId,
                        $totalBooks,
                        $booksReceived,
                        $receivedList !== '' ? $receivedList : null,
                        $pendingRaw !== '' ? $pendingRaw : null,
                        $status,
                        $distDate,
                        $receiverSign !== '' ? $receiverSign : null,
                        $remarks !== '' ? $remarks : null,
                        $byUser,
                        (int) $existingRowId,
                    ]);
                } else {
                    $insertSt->execute([
                        $rowBranchId,
                        $rowSessionId,
                        $rowClassId,
                        $sid,
                        $totalBooks,
                        $booksReceived,
                        $receivedList !== '' ? $receivedList : null,
                        $pendingRaw !== '' ? $pendingRaw : null,
                        $status,
                        $distDate,
                        $receiverSign !== '' ? $receiverSign : null,
                        $remarks !== '' ? $remarks : null,
                        $byUser,
                    ]);
                }
                $saved++;
            }

            if ($ownTx) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return $saved;
    }
}
