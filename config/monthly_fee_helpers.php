<?php
/**
 * config/monthly_fee_helpers.php
 * -----------------------------------------------------------
 * Tuition Fee, Session Fee — Finance Module-এ যত রকম মাসভিত্তিক Account Head আছে,
 * সবগুলোর জন্য Student পোর্টাল থেকে এক সাথে "একটা মাসের সব ফি" অনলাইনে গেটওয়ে দিয়ে
 * পরিশোধ করার সাপোর্ট। Exam Fee-এর মতোই Admission Fee-এর সাথে শেয়ার করা একই Global
 * Payment Gateway (af_gateway_settings() — config/admission_fee_helpers.php) ব্যবহার হয়,
 * এখানে আলাদা কোনো Gateway Credential রাখা হয় না।
 *
 * হিসাব সবসময় admin/finance_due_report_common.php এর dr_resolve_period() থেকেই আসে,
 * যাতে Finance Module-এর Dues রিপোর্ট আর এখানকার হিসাব সবসময় মিলে যায়। পেমেন্ট সফল হলে
 * admin/finance_fees_collection.php এর ম্যানুয়াল কালেকশনের মতোই — প্রতিটা Account Head-এর
 * জন্য আলাদা আলাদা finance_fee_collections রো বসে (একই Folio No শেয়ার করে), যাতে
 * হেড-ওয়াইজ Dues সঠিকভাবে শূন্য হয়ে যায়।
 */

if (!function_exists('mf_ensure_tables')) {
    function mf_ensure_tables(PDO $pdo): void
    {
        if (function_exists('erp_once_per_pdo') && !erp_once_per_pdo($pdo, 'mf_tables')) {
            return;
        }
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS monthly_fee_online_claims (
                id INT AUTO_INCREMENT PRIMARY KEY,
                student_id INT NOT NULL,
                session_id INT NOT NULL,
                class_id INT NOT NULL,
                month TINYINT NOT NULL,
                amount DECIMAL(10,2) NOT NULL DEFAULT 0,
                method VARCHAR(20) NOT NULL DEFAULT 'AutoGateway',
                provider VARCHAR(20) NULL,
                trx_id VARCHAR(100) NULL,
                gateway_val_id VARCHAR(100) NULL,
                status ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
                submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                verified_by VARCHAR(100) NULL,
                verified_at DATETIME NULL,
                folio_no VARCHAR(50) NULL,
                UNIQUE KEY uniq_claim (student_id, session_id, month)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        // Manual bKash/Nagad claim-এর জন্য বাড়তি কলাম (Auto Gateway claim-এ ফাঁকাই থাকবে) —
        // method কলামে 'AutoGateway' | 'bKash' | 'Nagad' বসে।
        $extra_cols = [
            'provider'      => "VARCHAR(20) NULL AFTER method",
            'sender_number' => "VARCHAR(30) NULL AFTER method",
            'note'          => "VARCHAR(255) NULL AFTER folio_no",
        ];
        $chk = function (string $col) use ($pdo): bool {
            return (bool) $pdo->query("SHOW COLUMNS FROM `monthly_fee_online_claims` LIKE " . $pdo->quote($col))->fetch();
        };
        foreach ($extra_cols as $col => $def) {
            if (!$chk($col)) {
                $pdo->exec("ALTER TABLE monthly_fee_online_claims ADD COLUMN `$col` $def");
            }
        }
    }
}

/**
 * একটা Student এর একটা নির্দিষ্ট মাসের জন্য সব Academic Account Head (Tuition/Session/ইত্যাদি)
 * মিলিয়ে মোট কত Due আছে — dr_resolve_period() দিয়ে হেড-ওয়াইজ হিসাব করে সরাসরি টোটাল করা হয়।
 */
if (!function_exists('mf_month_due')) {
    function mf_month_due(PDO $pdo, array $student, int $session_id, int $month): array
    {
        require_once __DIR__ . '/../admin/finance_due_report_common.php';
        require_once __DIR__ . '/admission_fee_helpers.php';
        require_once __DIR__ . '/fees_period_resolver.php';
        dr_ensure_tables($pdo);
        af_ensure_tables($pdo);
        fc_ensure_late_fee_schema($pdo);

        $fee_heads = $pdo->query(
            "SELECT id, ac_code, ac_head, is_late_fee FROM finance_account_heads WHERE ac_type = 'Academic' AND has_child = 'No' AND status = 'Active' ORDER BY ac_head ASC"
        )->fetchAll();

        // Global Settings > Payment Gateway Settings এ Admin যে হেডগুলো "অনলাইনে নেওয়া হবে"
        // বলে টিক দিয়েছেন শুধু সেগুলোই এখানে ধরা হয় (কিছু টিক না দিলে সব হেডই)।
        $allowed = af_online_head_ids(af_gateway_settings($pdo));
        if ($allowed) {
            $fee_heads = array_values(array_filter($fee_heads, fn($h) => in_array((int) $h['id'], $allowed, true)));
        }
        if (!$fee_heads) { return ['due' => 0.0, 'items' => []]; }

        $items = dr_resolve_period($pdo, (int) $student['id'], $session_id, (int) $student['class_id'], $month, $fee_heads);
        $items = fc_apply_late_fee_policy($pdo, $session_id, (int) $student['class_id'], $month, $items);
        $due = array_sum(array_column($items, 'dues'));

        return ['due' => round($due, 2), 'items' => $items];
    }
}

/**
 * Verified (ভ্যালিডেটেড) একটা Auto Gateway পেমেন্টকে আসল finance_fee_collections এ Paid
 * এন্ট্রি হিসেবে বসানো — admin/finance_fees_collection.php এর ম্যানুয়াল কালেকশনের মতোই প্রতিটা
 * Account Head-এর জন্য আলাদা রো (একই Folio শেয়ার করে), যাতে হেড-ওয়াইজ Dues ঠিকভাবে মেটে।
 * পেমেন্ট থেকে callback আসা পর্যন্ত dues বদলে যেতে পারে (অন্য কোনোভাবে ইতিমধ্যে জমা হয়ে
 * গেলে) — তাই amount সবসময় সেই মুহূর্তের আসল dues এর সাথে ক্ল্যাম্প করে নেওয়া হয়, বেশি বসে না।
 */
if (!function_exists('mf_post_to_finance')) {
    function mf_post_to_finance(PDO $pdo, array $claim, string $payment_method): array
    {
        require_once __DIR__ . '/../admin/finance_due_report_common.php';
        require_once __DIR__ . '/branch_scope.php';
        require_once __DIR__ . '/fee_collection_sms.php';
        dr_ensure_tables($pdo);
        branch_ensure_column($pdo, 'finance_fee_collections');
        fc_ensure_receipt_token_column($pdo);

        $trx_id = trim((string) ($claim['trx_id'] ?? ''));
        if ($trx_id !== '') {
            $dup = $pdo->prepare(
                "SELECT folio_no, COUNT(*) AS cnt FROM finance_fee_collections
                 WHERE trx_id = ? AND student_id = ? AND session_id = ? AND period_type = 'Monthly' AND status = 'Paid'
                 GROUP BY folio_no LIMIT 1"
            );
            $dup->execute([$trx_id, $claim['student_id'], $claim['session_id']]);
            $prev = $dup->fetch();
            if ($prev && (int) $prev['cnt'] > 0) {
                return ['count' => (int) $prev['cnt'], 'folio_no' => $prev['folio_no']];
            }
        }

        $stu_stmt = $pdo->prepare("SELECT * FROM students WHERE id = ? LIMIT 1");
        $stu_stmt->execute([$claim['student_id']]);
        $student = $stu_stmt->fetch();
        if (!$student) { return ['count' => 0, 'folio_no' => null]; }

        $info = mf_month_due($pdo, $student, (int) $claim['session_id'], (int) $claim['month']);
        $folio_no = $claim['folio_no'] ?: ('FEE' . date('ymd') . strtoupper(bin2hex(random_bytes(3))));
        $receipt_token = fc_new_receipt_token();
        $branch_id = isset($student['branch_id']) && $student['branch_id'] !== null ? (int) $student['branch_id'] : null;

        $head_name_map = [];
        try {
            foreach ($pdo->query("SELECT id, ac_head FROM finance_account_heads")->fetchAll() as $hr) {
                $head_name_map[(int) $hr['id']] = (string) $hr['ac_head'];
            }
        } catch (Throwable $e) {}

        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }
        try {
            $ins = $pdo->prepare(
                "INSERT INTO finance_fee_collections (student_id, session_id, branch_id, period_type, month, ac_head_id, amount, payment_method, trx_id, folio_no, receipt_token, collected_by, status)
                 VALUES (?, ?, ?, 'Monthly', ?, ?, ?, ?, ?, ?, ?, ?, 'Paid')"
            );
            $rc_upd = $pdo->prepare("UPDATE finance_fee_collections SET receipt_no = ? WHERE id = ?");

            $remaining = round((float) $claim['amount'], 2);
            $count = 0;
            $collected_total = 0.0;
            $collected_head_names = [];
            // বর্ণানুক্রমে Late Fee আগে থাকলে প্রথমে মূল ফিগুলোতে টাকা বসানো হয়, তারপর Late Fee-তে
            foreach ([false, true] as $apply_late) {
                foreach ($info['items'] as $it) {
                    if ($remaining <= 0) { break 2; }
                    if ($it['ac_head_id'] <= 0 || $it['dues'] <= 0) { continue; }
                    if ((!empty($it['is_late_fee'])) !== $apply_late) { continue; }
                    $pay = min(round((float) $it['dues'], 2), $remaining);
                    if ($pay <= 0) { continue; }
                    $ins->execute([
                        $claim['student_id'], $claim['session_id'], $branch_id, $claim['month'], $it['ac_head_id'],
                        $pay, $payment_method, $claim['trx_id'], $folio_no, $receipt_token, $payment_method,
                    ]);
                    $new_id = (int) $pdo->lastInsertId();
                    $rc_upd->execute(['RC' . date('ym') . '-' . str_pad((string) $new_id, 5, '0', STR_PAD_LEFT), $new_id]);
                    $remaining = round($remaining - $pay, 2);
                    $collected_total += $pay;
                    $collected_head_names[] = $head_name_map[(int) $it['ac_head_id']] ?? (string) ($it['name'] ?? 'Fees');
                    $count++;
                }
            }

            $due_after = 0.0;
            if ($count > 0) {
                $after_info = mf_month_due($pdo, $student, (int) $claim['session_id'], (int) $claim['month']);
                $due_after = max(0.0, round((float) ($after_info['due'] ?? 0), 2));
            }

            if ($ownTx) {
                $pdo->commit();
            }

            if ($count > 0) {
                $months_map = [
                    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June',
                    7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
                ];
                $m_num = (int) $claim['month'];
                $m_name = $months_map[$m_num] ?? (string) $m_num;
                fc_send_receipt_sms($pdo, (int) $claim['student_id'], $folio_no, $receipt_token, $collected_total, $collected_head_names, [
                    'MONTHS'         => $m_name,
                    'PERIOD'         => $m_name,
                    'DUE_AMOUNT'     => $due_after,
                    'PAYMENT_METHOD' => $payment_method,
                    'DATE'           => date('d/m/Y'),
                ]);
            }

            return ['count' => $count, 'folio_no' => $folio_no];
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
