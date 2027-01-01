<?php
declare(strict_types=1);

class AdminFinanceAccountsController
{
    private static function branchId(array $auth): int
    {
        return !empty($auth['admin']['branch_id']) ? (int) $auth['admin']['branch_id'] : 0;
    }

    private static function actorName(array $auth): string
    {
        $name = trim((string) ($auth['admin']['full_name'] ?? $auth['admin']['username'] ?? 'Admin'));
        return $name !== '' ? mb_substr($name, 0, 100) : 'Admin';
    }

    private static function currentSessionId(PDO $pdo): int
    {
        try {
            $id = (int) ($pdo->query('SELECT id FROM academic_sessions WHERE is_current_session = 1 LIMIT 1')->fetchColumn() ?: 0);
            if ($id > 0) {
                return $id;
            }
            return (int) ($pdo->query('SELECT id FROM academic_sessions ORDER BY id DESC LIMIT 1')->fetchColumn() ?: 0);
        } catch (Throwable $e) {
            return 0;
        }
    }

    public static function financeCollect(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'finance', 'finance_fees_collection');
        $branchId = self::branchId($auth);
        $body = api_read_json_body();

        $studentRaw = trim((string) ($body['student_id'] ?? ''));
        $studentPk = ctype_digit($studentRaw) ? (int) $studentRaw : 0;
        $sessionId = (int) ($body['session_id'] ?? 0) ?: self::currentSessionId($pdo);
        $method = mb_substr(trim((string) ($body['payment_method'] ?? 'Cash')), 0, 30);
        $trxId = mb_substr(trim((string) ($body['trx_id'] ?? $body['reference_no'] ?? '')), 0, 100) ?: null;
        $customFolio = mb_substr(trim((string) ($body['folio_no'] ?? '')), 0, 50);
        $reqItems = is_array($body['items'] ?? null) ? $body['items'] : [];

        if ($studentRaw === '') {
            api_err('সঠিক student_id দিন।', 422, 'VALIDATION_ERROR');
        }

        // Itemized Multi-Period / Multi-Head Collection (matching admin/finance_fees_collection.php)
        if ($reqItems) {
            try {
                require_once __DIR__ . '/../../../config/fees_period_resolver.php';
                require_once __DIR__ . '/../../../config/fee_collection_sms.php';
                require_once __DIR__ . '/../../../config/branch_scope.php';
                fc_ensure_late_fee_schema($pdo);
                branch_ensure_column($pdo, 'finance_fee_collections');

                $pdo->beginTransaction();
                $sw = ['(id = ? OR student_id = ?)'];
                $sp = [$studentPk, $studentRaw];
                if ($branchId > 0) {
                    $sw[] = '(branch_id = ? OR branch_id IS NULL)';
                    $sp[] = $branchId;
                }
                $sSt = $pdo->prepare('SELECT * FROM students WHERE ' . implode(' AND ', $sw) . ' LIMIT 1 FOR UPDATE');
                $sSt->execute($sp);
                $stu = $sSt->fetch(PDO::FETCH_ASSOC);
                if (!$stu) {
                    $pdo->rollBack();
                    api_err('শিক্ষার্থী পাওয়া যায়নি।', 404, 'NOT_FOUND');
                }
                $studentPk = (int) $stu['id'];
                if ($sessionId <= 0 && !empty($stu['session_id'])) {
                    $sessionId = (int) $stu['session_id'];
                }
                $classId = (int) ($stu['class_id'] ?? 0);
                $effBranch = !empty($stu['branch_id']) ? (int) $stu['branch_id'] : ($branchId > 0 ? $branchId : null);
                $collectedBy = self::actorName($auth);

                $allowInstantWaiver = false;
                try {
                    $allowInstantWaiver = ((int) ($pdo->query('SELECT allow_instant_waiver FROM finance_money_receipt_settings WHERE id = 1 LIMIT 1')->fetchColumn() ?: 0)) === 1;
                } catch (Throwable $eAw) {
                }

                $feeHeads = $pdo->query("SELECT id, ac_code, ac_head, COALESCE(is_late_fee, 0) AS is_late_fee FROM finance_account_heads WHERE ac_type = 'Academic' AND has_child = 'No' AND status = 'Active' ORDER BY ac_head ASC")->fetchAll(PDO::FETCH_ASSOC);
                $p0Label = function_exists('fc_period_zero_label') ? fc_period_zero_label($pdo, $studentPk) : 'Admission Fee';
                $monthNames = [0 => $p0Label, 1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'];

                // Group requested items by period
                $byPeriod = [];
                foreach ($reqItems as $ri) {
                    if (!is_array($ri)) {
                        continue;
                    }
                    $per = max(0, min(12, (int) ($ri['period'] ?? 0)));
                    $hid = (int) ($ri['ac_head_id'] ?? 0);
                    if ($hid <= 0) {
                        continue;
                    }
                    $byPeriod[$per][$hid] = [
                        'pay_now' => max(0.0, round((float) ($ri['pay_now'] ?? 0), 2)),
                        'instant_waiver' => $allowInstantWaiver ? max(0.0, round((float) ($ri['instant_waiver'] ?? 0), 2)) : 0.0,
                        'waive_late_fee' => !empty($ri['waive_late_fee']),
                    ];
                }
                if (!$byPeriod) {
                    $pdo->rollBack();
                    api_err('অন্তত একটি ফি খাত নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
                }

                $folioNo = $customFolio !== '' ? $customFolio : ('FL' . date('ymd') . strtoupper(bin2hex(random_bytes(3))));
                $receiptToken = function_exists('fc_new_receipt_token') ? fc_new_receipt_token() : bin2hex(random_bytes(12));
                $firstReceiptNo = '';
                $collectedTotal = 0.0;
                $waivedTotal = 0.0;
                $collectedLines = [];

                $insCol = $pdo->prepare(
                    "INSERT INTO finance_fee_collections
                     (student_id, session_id, branch_id, period_type, month, ac_head_id, amount, payment_method, trx_id, folio_no, receipt_token, receipt_no, collected_by, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Paid')"
                );
                $updRc = $pdo->prepare('UPDATE finance_fee_collections SET receipt_no = ? WHERE id = ?');
                $insWaiver = $pdo->prepare(
                    "INSERT INTO finance_student_waivers (student_id, session_id, class_id, month, ac_head_id, waiver_type, waiver_value, folio_no, status)
                     VALUES (?, ?, ?, ?, ?, 'Fixed', ?, ?, 'Active')"
                );

                foreach ($byPeriod as $per => $headReqs) {
                    $resolved = sfc_resolve_period($pdo, $studentPk, $sessionId, $classId, (int) $per, $feeHeads);
                    $resItems = $resolved['items'] ?? [];
                    $pType = ((int) $per === 0) ? 'Admission' : 'Monthly';
                    $pLabel = $monthNames[(int) $per] ?? ('Month ' . $per);

                    foreach ($resItems as $it) {
                        $hid = (int) ($it['ac_head_id'] ?? 0);
                        if ($hid <= 0 || !isset($headReqs[$hid])) {
                            continue;
                        }
                        $req = $headReqs[$hid];
                        $duesLeft = max(0.0, round((float) ($it['dues'] ?? 0), 2));
                        if ($duesLeft <= 0) {
                            continue;
                        }

                        $waivedHere = 0.0;
                        if ($req['instant_waiver'] > 0 && $allowInstantWaiver) {
                            $wAmt = min($req['instant_waiver'], $duesLeft);
                            if ($wAmt > 0) {
                                $insWaiver->execute([$studentPk, $sessionId, $classId, (int) $per, $hid, $wAmt, $folioNo]);
                                $duesLeft = round($duesLeft - $wAmt, 2);
                                $waivedHere += $wAmt;
                                $waivedTotal = round($waivedTotal + $wAmt, 2);
                            }
                        }
                        if ((int) $per > 0 && !empty($it['is_late_fee']) && $req['waive_late_fee'] && $duesLeft > 0) {
                            $insWaiver->execute([$studentPk, $sessionId, $classId, (int) $per, $hid, $duesLeft, $folioNo]);
                            $waivedHere += $duesLeft;
                            $waivedTotal = round($waivedTotal + $duesLeft, 2);
                            $duesLeft = 0.0;
                        }

                        $payAmt = min($req['pay_now'], $duesLeft);
                        if ($payAmt > 0) {
                            $tempRc = 'RC' . date('ym') . '-' . strtoupper(bin2hex(random_bytes(3)));
                            $insCol->execute([
                                $studentPk, $sessionId, $effBranch, $pType, (int) $per, $hid,
                                $payAmt, $method, $trxId, $folioNo, $receiptToken, $tempRc, $collectedBy,
                            ]);
                            $newId = (int) $pdo->lastInsertId();
                            $finalRc = $firstReceiptNo !== '' ? $firstReceiptNo : ('RC' . date('ym') . '-' . str_pad((string) $newId, 5, '0', STR_PAD_LEFT));
                            if ($firstReceiptNo === '') {
                                $firstReceiptNo = $finalRc;
                            }
                            $updRc->execute([$finalRc, $newId]);
                            $collectedTotal = round($collectedTotal + $payAmt, 2);
                            $collectedLines[] = [
                                'period' => (int) $per,
                                'period_label' => $pLabel,
                                'ac_head_id' => $hid,
                                'head_name' => (string) ($it['name'] ?? ''),
                                'amount' => $payAmt,
                                'waived' => round($waivedHere, 2),
                            ];
                        } elseif ($waivedHere > 0) {
                            $collectedLines[] = [
                                'period' => (int) $per,
                                'period_label' => $pLabel,
                                'ac_head_id' => $hid,
                                'head_name' => (string) ($it['name'] ?? ''),
                                'amount' => 0.0,
                                'waived' => round($waivedHere, 2),
                            ];
                        }
                    }
                }

                if ($collectedTotal <= 0 && $waivedTotal <= 0) {
                    $pdo->rollBack();
                    api_err('নির্বাচিত খাতগুলোতে কোনো বকেয়া বা জমাযোগ্য পরিমাণ পাওয়া যায়নি।', 422, 'NOTHING_TO_COLLECT');
                }

                $pdo->commit();

                // Best-effort SMS notification (never blocks response)
                if ($collectedTotal > 0 && function_exists('fc_send_receipt_sms')) {
                    try {
                        fc_send_receipt_sms($pdo, $studentPk, $collectedTotal, $folioNo, $receiptToken, $collectedBy);
                    } catch (Throwable $eSms) {
                    }
                }

                api_ok([
                    'receipt_no' => $firstReceiptNo ?: $folioNo,
                    'folio_no' => $folioNo,
                    'student_id' => $studentPk,
                    'student_name' => (string) ($stu['name_en'] ?? ''),
                    'student_code' => (string) ($stu['student_id'] ?? ''),
                    'amount' => $collectedTotal,
                    'collected_total' => $collectedTotal,
                    'waived_total' => $waivedTotal,
                    'payment_method' => $method,
                    'collected_items' => $collectedLines,
                ], 'নির্বাচিত ফি সফলভাবে সংগ্রহ করা হয়েছে', 201);
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[admin/finance/collect itemized] ' . $e->getMessage());
                api_err('ফি সংগ্রহ সংরক্ষণ করা যায়নি।', 500, 'COLLECTION_FAILED');
            }
        }

        // Legacy single-amount fallback
        $periodType = trim((string) ($body['period_type'] ?? 'Monthly'));
        if (!in_array($periodType, ['Admission', 'Monthly'], true)) {
            $periodType = 'Monthly';
        }
        $month = max(0, min(12, (int) ($body['month'] ?? (int) date('n'))));
        if ($periodType === 'Admission') {
            $month = 0;
        }
        $acHeadId = (int) ($body['ac_head_id'] ?? 0) ?: null;
        $feeTitle = trim((string) ($body['fee_title'] ?? ''));
        if ($acHeadId === null && $feeTitle !== '') {
            try {
                $hSt = $pdo->prepare('SELECT id FROM finance_account_heads WHERE ac_head LIKE ? LIMIT 1');
                $hSt->execute(['%' . $feeTitle . '%']);
                $hid = (int) ($hSt->fetchColumn() ?: 0);
                if ($hid > 0) {
                    $acHeadId = $hid;
                }
            } catch (Throwable $eH) {
            }
        }
        $amount = round((float) ($body['amount'] ?? 0), 2);
        if ($amount <= 0) {
            api_err('সঠিক student_id ও amount (> 0) দিন।', 422, 'VALIDATION_ERROR');
        }

        try {
            $sw = ['(id = ? OR student_id = ?)'];
            $sp = [$studentPk, $studentRaw];
            if ($branchId > 0) {
                $sw[] = '(branch_id = ? OR branch_id IS NULL)';
                $sp[] = $branchId;
            }
            $sSt = $pdo->prepare('SELECT id, branch_id, session_id, name_en, student_id FROM students WHERE ' . implode(' AND ', $sw) . ' LIMIT 1');
            $sSt->execute($sp);
            $stu = $sSt->fetch(PDO::FETCH_ASSOC);
            if (!$stu) {
                api_err('শিক্ষার্থী পাওয়া যায়নি।', 404, 'NOT_FOUND');
            }
            $studentPk = (int) $stu['id'];
            if ($sessionId <= 0 && !empty($stu['session_id'])) {
                $sessionId = (int) $stu['session_id'];
            }

            $receiptNo = 'RCP' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
            $folioNo = 'FEE' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
            $collectedBy = self::actorName($auth);
            $effBranch = !empty($stu['branch_id']) ? (int) $stu['branch_id'] : ($branchId > 0 ? $branchId : null);
            try {
                require_once __DIR__ . '/../../../config/branch_scope.php';
                branch_ensure_column($pdo, 'finance_fee_collections');
            } catch (Throwable $eBr) {
            }

            $ins = $pdo->prepare(
                "INSERT INTO finance_fee_collections
                 (student_id, session_id, branch_id, period_type, month, ac_head_id, amount, payment_method, trx_id, folio_no, receipt_no, collected_by, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Paid')"
            );
            $ins->execute([
                $studentPk, $sessionId, $effBranch, $periodType, $month, $acHeadId,
                $amount, $method, $trxId, $folioNo, $receiptNo, $collectedBy,
            ]);
            $id = (int) $pdo->lastInsertId();

            api_ok([
                'id' => $id,
                'receipt_no' => $receiptNo,
                'folio_no' => $folioNo,
                'student_id' => $studentPk,
                'student_name' => (string) ($stu['name_en'] ?? ''),
                'student_code' => (string) ($stu['student_id'] ?? ''),
                'amount' => $amount,
                'payment_method' => $method,
                'period_type' => $periodType,
                'month' => $month,
            ], 'ফি সফলভাবে সংগ্রহ করা হয়েছে', 201);
        } catch (Throwable $e) {
            error_log('[admin/finance/collect] ' . $e->getMessage());
            api_err('ফি সংগ্রহ সংরক্ষণ করা যায়নি।', 500, 'COLLECTION_FAILED');
        }
    }

    public static function financeDues(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'finance', 'finance_students_dues');
        $branchId = self::branchId($auth);
        $classId = (int) ($_GET['class_id'] ?? 0);
        $studentFilter = trim((string) ($_GET['student_id'] ?? ''));
        $q = trim((string) ($_GET['q'] ?? ''));
        $uptoMonth = max(1, min(12, (int) ($_GET['month'] ?? (int) date('n'))));
        $sessionId = (int) ($_GET['session_id'] ?? 0) ?: self::currentSessionId($pdo);

        $totalDue = 0.0;
        $totalCollected = 0.0;
        $items = [];
        $classes = [];
        $sessions = [];
        $breakdown = null;

        try {
            $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY `rank` ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            try {
                $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e2) {
            }
        }
        try {
            $sessions = $pdo->query('SELECT id, session_name, is_current_session FROM academic_sessions ORDER BY is_current_session DESC, id DESC')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        try {
            require_once __DIR__ . '/../../../admin/finance_due_report_common.php';
            require_once __DIR__ . '/../../../config/fees_period_resolver.php';
            dr_ensure_tables($pdo);
            fc_ensure_late_fee_schema($pdo);
            $feeHeads = $pdo->query("SELECT id, ac_code, ac_head, COALESCE(is_late_fee, 0) AS is_late_fee FROM finance_account_heads WHERE ac_type = 'Academic' AND has_child = 'No' AND status = 'Active' ORDER BY ac_head ASC")->fetchAll(PDO::FETCH_ASSOC);

            $allowInstantWaiver = false;
            try {
                $allowInstantWaiver = ((int) ($pdo->query('SELECT allow_instant_waiver FROM finance_money_receipt_settings WHERE id = 1 LIMIT 1')->fetchColumn() ?: 0)) === 1;
            } catch (Throwable $eAw) {
            }

            $w = ["s.status = 'Active'"];
            $p = [];
            if ($branchId > 0) {
                $w[] = '(s.branch_id = ? OR s.branch_id IS NULL)';
                $p[] = $branchId;
            }
            if ($classId > 0) {
                $w[] = 's.class_id = ?';
                $p[] = $classId;
            }
            if ($studentFilter !== '') {
                if (ctype_digit($studentFilter)) {
                    $w[] = '(s.id = ? OR s.student_id = ?)';
                    array_push($p, (int) $studentFilter, $studentFilter);
                } else {
                    $w[] = 's.student_id = ?';
                    $p[] = $studentFilter;
                }
            } elseif ($q !== '') {
                $like = '%' . $q . '%';
                $w[] = '(s.name_en LIKE ? OR s.student_id LIKE ? OR s.roll_no LIKE ? OR s.guardian_phone LIKE ?)';
                array_push($p, $like, $like, $like, $like);
            }
            $st = $pdo->prepare(
                "SELECT s.*, COALESCE(ac.class_name, '') AS class_name, COALESCE(asec.section_name, '') AS section_name
                 FROM students s
                 LEFT JOIN academic_classes ac ON ac.id = s.class_id
                 LEFT JOIN academic_sections asec ON asec.id = s.section_id
                 WHERE " . implode(' AND ', $w) . '
                 ORDER BY s.class_id ASC, CAST(s.roll_no AS UNSIGNED) ASC, s.id ASC LIMIT 100'
            );
            $st->execute($p);
            $stuRows = $st->fetchAll(PDO::FETCH_ASSOC);

            $monthShort = [0 => 'Admission', 1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec'];
            $monthFull = [1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'];

            foreach ($stuRows as $stu) {
                $ds = dr_student_summary($pdo, $stu, $sessionId, $feeHeads, $uptoMonth);
                $due = round((float) ($ds['total_due'] ?? 0), 2);
                $tillCurr = round((float) ($ds['till_current'] ?? 0), 2);
                $col = round((float) ($ds['total_collection'] ?? 0), 2);
                $admDue = round((float) ($ds['admission_due'] ?? 0), 2);
                $unpaidLabels = [];
                if ($admDue > 0) {
                    $unpaidLabels[] = 'Admission';
                }
                if (is_array($ds['months'] ?? null)) {
                    foreach ($ds['months'] as $mNum => $mDue) {
                        if ((float) $mDue > 0 && isset($monthShort[(int) $mNum])) {
                            $unpaidLabels[] = $monthShort[(int) $mNum];
                        }
                    }
                }
                $totalDue += $due;
                $totalCollected += $col;
                if ($due > 0 || $q !== '' || $studentFilter !== '') {
                    $items[] = [
                        'id' => (int) $stu['id'],
                        'student_id' => (string) ($stu['student_id'] ?? ''),
                        'roll_no' => (string) ($stu['roll_no'] ?? ''),
                        'name_en' => (string) ($stu['name_en'] ?? ''),
                        'class_id' => (int) ($stu['class_id'] ?? 0),
                        'class_name' => (string) $stu['class_name'],
                        'section_name' => (string) $stu['section_name'],
                        'guardian_phone' => (string) ($stu['guardian_phone'] ?? ''),
                        'photo_url' => api_photo_url($stu['photo_path'] ?? null),
                        'admission_due' => $admDue,
                        'total_due' => $due,
                        'due_amount' => $due,
                        'due_till_current' => $tillCurr,
                        'total_paid' => round(max(0.0, $col - $due), 2),
                        'unpaid_months_label' => implode(', ', array_slice($unpaidLabels, 0, 5)) . (count($unpaidLabels) > 5 ? ' +' . (count($unpaidLabels) - 5) : ''),
                    ];
                }
            }

            // When a single student is requested, return complete 13-period itemized per-head breakdown
            if ($studentFilter !== '' && count($stuRows) === 1) {
                $stu = $stuRows[0];
                $stuPk = (int) $stu['id'];
                $stuClassId = (int) ($stu['class_id'] ?? 0);
                $p0Label = function_exists('fc_period_zero_label') ? fc_period_zero_label($pdo, $stuPk) : 'Admission Fee';
                $periods = [];
                $totPayable = 0.0;
                $totWaived = 0.0;
                $totPaid = 0.0;
                $totDue = 0.0;
                $totDueTill = 0.0;

                for ($per = 0; $per <= 12; $per++) {
                    $res = sfc_resolve_period($pdo, $stuPk, $sessionId, $stuClassId, $per, $feeHeads);
                    $heads = [];
                    $pBase = 0.0;
                    $pWaived = 0.0;
                    $pPayable = 0.0;
                    $pPaid = 0.0;
                    $pDue = 0.0;
                    foreach (($res['items'] ?? []) as $it) {
                        $hid = (int) ($it['ac_head_id'] ?? 0);
                        if ($hid <= 0) {
                            continue;
                        }
                        $b = round((float) ($it['base'] ?? 0), 2);
                        $wv = round((float) ($it['waived'] ?? 0), 2);
                        $pa = round((float) ($it['payable'] ?? max(0.0, $b - $wv)), 2);
                        $pd = round((float) ($it['paid'] ?? 0), 2);
                        $du = round((float) ($it['dues'] ?? max(0.0, $pa - $pd)), 2);
                        $pBase += $b;
                        $pWaived += $wv;
                        $pPayable += $pa;
                        $pPaid += $pd;
                        $pDue += $du;
                        $heads[] = [
                            'ac_head_id' => $hid,
                            'name' => (string) ($it['name'] ?? ''),
                            'base' => $b,
                            'waived' => $wv,
                            'payable' => $pa,
                            'paid' => $pd,
                            'dues' => $du,
                            'is_late_fee' => !empty($it['is_late_fee']) ? 1 : 0,
                        ];
                    }
                    $totPayable += $pPayable;
                    $totWaived += $pWaived;
                    $totPaid += $pPaid;
                    $totDue += $pDue;
                    if ($per <= $uptoMonth) {
                        $totDueTill += $pDue;
                    }
                    $periods[] = [
                        'period' => $per,
                        'period_type' => $per === 0 ? 'Admission' : 'Monthly',
                        'label' => $per === 0 ? $p0Label : ($monthFull[$per] ?? ('Month ' . $per)),
                        'short_label' => $per === 0 ? $p0Label : ($monthShort[$per] ?? ('M' . $per)),
                        'base_total' => round($pBase, 2),
                        'waived_total' => round($pWaived, 2),
                        'payable_total' => round($pPayable, 2),
                        'paid_total' => round($pPaid, 2),
                        'due_total' => round($pDue, 2),
                        'heads' => $heads,
                    ];
                }

                $breakdown = [
                    'allow_instant_waiver' => $allowInstantWaiver,
                    'student' => [
                        'id' => $stuPk,
                        'student_id' => (string) ($stu['student_id'] ?? ''),
                        'name_en' => (string) ($stu['name_en'] ?? ''),
                        'roll_no' => (string) ($stu['roll_no'] ?? ''),
                        'class_id' => $stuClassId,
                        'class_name' => (string) ($stu['class_name'] ?? ''),
                        'section_name' => (string) ($stu['section_name'] ?? ''),
                        'father_name' => (string) ($stu['father_name'] ?? ''),
                        'guardian_phone' => (string) ($stu['guardian_phone'] ?? ''),
                        'photo_url' => api_photo_url($stu['photo_path'] ?? null),
                        'p0_label' => $p0Label,
                    ],
                    'periods' => $periods,
                    'totals' => [
                        'payable' => round($totPayable, 2),
                        'waived' => round($totWaived, 2),
                        'paid' => round($totPaid, 2),
                        'due' => round($totDue, 2),
                        'due_till_current' => round($totDueTill, 2),
                    ],
                ];
            }
        } catch (Throwable $e) {
            error_log('[admin/finance/dues] ' . $e->getMessage());
        }

        api_ok([
            'session_id' => $sessionId,
            'sessions' => $sessions,
            'classes' => $classes,
            'month' => $uptoMonth,
            'total_due' => round($totalDue, 2),
            'summary' => [
                'total_due' => round($totalDue, 2),
                'total_payable_checked' => round($totalCollected, 2),
                'student_count' => count($items),
            ],
            'items' => $items,
            'breakdown' => $breakdown,
        ]);
    }

    public static function financeOnlinePayments(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'finance', 'finance_fees_collection');
        $branchId = self::branchId($auth);

        try {
            require_once __DIR__ . '/../../../config/monthly_fee_helpers.php';
            mf_ensure_tables($pdo);
        } catch (Throwable $e) {
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $claimId = (int) ($body['claim_id'] ?? $body['id'] ?? 0);
            $action = strtolower(trim((string) ($body['action'] ?? $body['decision'] ?? '')));
            if ($claimId <= 0 || !in_array($action, ['approve', 'approved', 'reject', 'rejected'], true)) {
                api_err('সঠিক claim_id ও action (approve/reject) দিন।', 422, 'VALIDATION_ERROR');
            }

            $adminName = self::actorName($auth);
            $pdo->beginTransaction();
            try {
                $cSt = $pdo->prepare("SELECT * FROM monthly_fee_online_claims WHERE id = ? AND status = 'Pending' LIMIT 1 FOR UPDATE");
                $cSt->execute([$claimId]);
                $claim = $cSt->fetch(PDO::FETCH_ASSOC);
                if (!$claim) {
                    $pdo->rollBack();
                    api_err('এই দাবিটি আর Pending অবস্থায় নেই।', 404, 'NOT_FOUND');
                }
                if ($branchId > 0) {
                    $bChk = $pdo->prepare('SELECT branch_id FROM students WHERE id = ? LIMIT 1');
                    $bChk->execute([(int) $claim['student_id']]);
                    $sBranch = (int) ($bChk->fetchColumn() ?: 0);
                    if ($sBranch > 0 && $sBranch !== $branchId) {
                        $pdo->rollBack();
                        api_err('অন্য ব্রাঞ্চের পেমেন্ট দাবি।', 403, 'FORBIDDEN');
                    }
                }

                if (in_array($action, ['approve', 'approved'], true)) {
                    $result = mf_post_to_finance($pdo, $claim, (string) ($claim['method'] ?? 'Online'));
                    if (($result['count'] ?? 0) <= 0) {
                        $pdo->rollBack();
                        api_err('এই মাসে এখন আর কোনো বকেয়া নেই।', 409, 'NO_DUE_LEFT');
                    }
                    $pdo->prepare("UPDATE monthly_fee_online_claims SET status = 'Approved', verified_by = ?, verified_at = NOW(), folio_no = ? WHERE id = ? AND status = 'Pending'")
                        ->execute([$adminName, $result['folio_no'], $claimId]);
                    $pdo->commit();
                    api_ok(['id' => $claimId, 'status' => 'Approved', 'folio_no' => $result['folio_no'], 'entries' => (int) $result['count']], 'পেমেন্ট অনুমোদন সম্পন্ন হয়েছে');
                }

                $pdo->prepare("UPDATE monthly_fee_online_claims SET status = 'Rejected', verified_by = ?, verified_at = NOW() WHERE id = ? AND status = 'Pending'")
                    ->execute([$adminName, $claimId]);
                $pdo->commit();
                api_ok(['id' => $claimId, 'status' => 'Rejected'], 'পেমেন্ট দাবি প্রত্যাখ্যান করা হয়েছে');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[admin/finance/online-payments POST] ' . $e->getMessage());
                api_err('অনলাইন পেমেন্ট প্রসেস করা যায়নি।', 500, 'PROCESS_FAILED');
            }
        }

        $pending = [];
        $recent = [];
        try {
            $bw = $branchId > 0 ? ' AND (s.branch_id = ? OR s.branch_id IS NULL)' : '';
            $bp = $branchId > 0 ? [$branchId] : [];

            $pSt = $pdo->prepare(
                "SELECT c.*, COALESCE(s.name_en, 'Student') AS student_name, COALESCE(s.student_id, '') AS student_code,
                        COALESCE(ac.class_name, '') AS class_name
                 FROM monthly_fee_online_claims c
                 LEFT JOIN students s ON s.id = c.student_id
                 LEFT JOIN academic_classes ac ON ac.id = c.class_id
                 WHERE c.status = 'Pending'{$bw}
                 ORDER BY c.submitted_at DESC LIMIT 80"
            );
            $pSt->execute($bp);
            $pending = $pSt->fetchAll(PDO::FETCH_ASSOC);

            $rSt = $pdo->prepare(
                "SELECT c.*, COALESCE(s.name_en, 'Student') AS student_name, COALESCE(s.student_id, '') AS student_code
                 FROM monthly_fee_online_claims c
                 LEFT JOIN students s ON s.id = c.student_id
                 WHERE c.status <> 'Pending'{$bw}
                 ORDER BY c.verified_at DESC, c.id DESC LIMIT 40"
            );
            $rSt->execute($bp);
            $recent = $rSt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        api_ok(['pending' => $pending, 'recent' => $recent, 'items' => array_merge($pending, $recent)]);
    }

    public static function payroll(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'hr', 'payroll_generate_salary_sheet');
        $branchId = self::branchId($auth);

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'pay')));
            $itemId = (int) ($body['item_id'] ?? $body['id'] ?? 0);
            $method = mb_substr(trim((string) ($body['payment_method'] ?? 'Cash')), 0, 20);
            $payDate = trim((string) ($body['payment_date'] ?? date('Y-m-d')));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $payDate)) {
                $payDate = date('Y-m-d');
            }
            $ref = mb_substr(trim((string) ($body['payment_reference'] ?? '')), 0, 100);
            $remarks = mb_substr(trim((string) ($body['payment_remarks'] ?? '')), 0, 255);

            if (in_array($action, ['pay', 'mark_paid'], true) && $itemId > 0) {
                try {
                    $pdo->prepare(
                        "UPDATE payroll_salary_sheet_items
                         SET payment_status = 'Paid', payment_method = ?, payment_date = ?, payment_reference = ?,
                             payment_remarks = ?, paid_by = ?, paid_at = NOW()
                         WHERE id = ?"
                    )->execute([$method, $payDate, $ref ?: null, $remarks ?: null, self::actorName($auth), $itemId]);
                    api_ok(['id' => $itemId, 'payment_status' => 'Paid', 'status' => 'Paid'], 'বেতন পরিশোধ হিসেবে চিহ্নিত হয়েছে');
                } catch (Throwable $e) {
                    api_err('বেতন পরিশোধ আপডেট করা যায়নি।', 500, 'UPDATE_FAILED');
                }
            }
            if ($action === 'generate') {
                $monthStr = trim((string) ($body['month'] ?? date('Y-m')));
                $mParts = explode('-', $monthStr);
                $gYear = count($mParts) >= 2 ? (int) $mParts[0] : (int) date('Y');
                $gMonth = count($mParts) >= 2 ? (int) $mParts[1] : (int) date('n');
                if ($gMonth < 1 || $gMonth > 12) {
                    $gMonth = (int) date('n');
                }
                try {
                    require_once __DIR__ . '/../../../config/branch_scope.php';
                    branch_ensure_column($pdo, 'payroll_salary_sheets');
                    foreach ([
                        'payment_status' => "VARCHAR(20) NOT NULL DEFAULT 'Unpaid'",
                        'payment_method' => 'VARCHAR(40) NULL',
                        'payment_date' => 'DATE NULL',
                        'payment_reference' => 'VARCHAR(120) NULL',
                        'payment_remarks' => 'VARCHAR(255) NULL',
                        'paid_by' => 'VARCHAR(100) NULL',
                        'paid_at' => 'DATETIME NULL',
                    ] as $pCol => $pDef) {
                        $chkP = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_salary_sheet_items' AND COLUMN_NAME = ?");
                        $chkP->execute([$pCol]);
                        if (!$chkP->fetch()) {
                            $pdo->exec("ALTER TABLE payroll_salary_sheet_items ADD COLUMN `$pCol` $pDef");
                        }
                    }
                } catch (Throwable $ePCol) {
                }
                try {
                    $ex = $pdo->prepare('SELECT id, payscale_id FROM payroll_salary_sheets WHERE month = ? AND year = ? LIMIT 1');
                    $ex->execute([$gMonth, $gYear]);
                    $exRow = $ex->fetch(PDO::FETCH_ASSOC) ?: [];
                    $sid = (int) ($exRow['id'] ?? 0);
                    $psId = (int) ($exRow['payscale_id'] ?? 0);
                    if ($sid <= 0) {
                        $psId = (int) ($pdo->query('SELECT id FROM payroll_payscales ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 1);
                        $pdo->prepare("INSERT INTO payroll_salary_sheets (branch_id, payscale_id, month, year, working_days, status) VALUES (?, ?, ?, ?, 26, 'Draft')")
                            ->execute([$branchId > 0 ? $branchId : null, $psId, $gMonth, $gYear]);
                        $sid = (int) $pdo->lastInsertId();
                    }
                    $emps = $pdo->query("SELECT id, employee_type_id, grade_id FROM employees WHERE status = 'Active'")->fetchAll(PDO::FETCH_ASSOC);
                    $psRows = [];
                    $defaultSal = 0.0;
                    try {
                        $psRows = $pdo->query('SELECT id, employee_type_id, grade_id, basic_salary FROM payroll_payscales')->fetchAll(PDO::FETCH_ASSOC);
                        foreach ($psRows as $psr) {
                            if ((int) $psr['id'] === $psId) {
                                $defaultSal = (float) ($psr['basic_salary'] ?? 0);
                            }
                        }
                    } catch (Throwable $ePs) {
                    }
                    $chkI = $pdo->prepare('SELECT id FROM payroll_salary_sheet_items WHERE sheet_id = ? AND employee_id = ? LIMIT 1');
                    $insI = $pdo->prepare("INSERT INTO payroll_salary_sheet_items (sheet_id, employee_id, basic_salary, gross_addition, gross_deduction, net_salary, payment_status) VALUES (?, ?, ?, 0, 0, ?, 'Unpaid')");
                    $added = 0;
                    foreach ($emps as $em) {
                        $eid = (int) $em['id'];
                        $chkI->execute([$sid, $eid]);
                        if (!$chkI->fetchColumn()) {
                            $sal = $defaultSal;
                            foreach ($psRows as $psr) {
                                if ((int) ($psr['employee_type_id'] ?? 0) === (int) ($em['employee_type_id'] ?? -1)
                                    && (int) ($psr['grade_id'] ?? 0) === (int) ($em['grade_id'] ?? -1)) {
                                    $sal = (float) ($psr['basic_salary'] ?? 0);
                                    break;
                                }
                            }
                            $insI->execute([$sid, $eid, $sal, $sal]);
                            $added++;
                        }
                    }
                    api_ok(['sheet_id' => $sid, 'added' => $added], "বেতন শিট তৈরি হয়েছে ({$added} জন যুক্ত)");
                } catch (Throwable $eG) {
                    api_err('বেতন শিট তৈরি করা যায়নি।', 500, 'GENERATE_FAILED');
                }
            }
            api_err('সঠিক action (pay/mark_paid/generate) দিন।', 422, 'VALIDATION_ERROR');
        }

        $sheetId = (int) ($_GET['sheet_id'] ?? 0);
        $monthFilter = trim((string) ($_GET['month'] ?? ''));
        $itemId = (int) ($_GET['payslip_id'] ?? $_GET['item_id'] ?? 0);

        if ($itemId > 0) {
            $payslip = null;
            try {
                $st = $pdo->prepare(
                    "SELECT si.*, s.month, s.year, s.working_days, s.status AS sheet_status,
                            COALESCE(e.name, 'Employee') AS employee_name, COALESCE(e.employee_id, '') AS employee_code,
                            COALESCE(d.title, e.type, '') AS designation
                     FROM payroll_salary_sheet_items si
                     JOIN payroll_salary_sheets s ON s.id = si.sheet_id
                     LEFT JOIN employees e ON e.id = si.employee_id
                     LEFT JOIN designations d ON d.id = e.designation_id
                     WHERE si.id = ? LIMIT 1"
                );
                $st->execute([$itemId]);
                $payslip = $st->fetch(PDO::FETCH_ASSOC) ?: null;
                if ($payslip && !empty($payslip['breakdown_json'])) {
                    $payslip['breakdown'] = json_decode((string) $payslip['breakdown_json'], true) ?: [];
                }
            } catch (Throwable $e) {
            }
            api_ok(['payslip' => $payslip]);
        }

        $sheets = [];
        $items = [];
        try {
            $sw = ['1=1'];
            $sp = [];
            if ($branchId > 0) {
                $sw[] = '(s.branch_id = ? OR s.branch_id IS NULL)';
                $sp[] = $branchId;
            }
            $sSt = $pdo->prepare(
                "SELECT s.id, s.payscale_id, s.month, s.year, s.working_days, s.status,
                        COALESCE(p.title, 'Payscale') AS payscale_title,
                        (SELECT COUNT(*) FROM payroll_salary_sheet_items si WHERE si.sheet_id = s.id) AS emp_count,
                        (SELECT COALESCE(SUM(si.net_salary), 0) FROM payroll_salary_sheet_items si WHERE si.sheet_id = s.id) AS total_net
                 FROM payroll_salary_sheets s
                 LEFT JOIN payroll_payscales p ON p.id = s.payscale_id
                 WHERE " . implode(' AND ', $sw) . '
                 ORDER BY s.year DESC, s.month DESC, s.id DESC LIMIT 24'
            );
            $sSt->execute($sp);
            $sheets = $sSt->fetchAll(PDO::FETCH_ASSOC);

            if ($sheetId <= 0 && $monthFilter !== '' && preg_match('/^(\d{4})-(\d{2})$/', $monthFilter, $mm)) {
                foreach ($sheets as $sh) {
                    if ((int) $sh['year'] === (int) $mm[1] && (int) $sh['month'] === (int) $mm[2]) {
                        $sheetId = (int) $sh['id'];
                        break;
                    }
                }
            }
            if ($sheetId <= 0 && $sheets) {
                $sheetId = (int) $sheets[0]['id'];
            }
            if ($sheetId > 0) {
                $iSt = $pdo->prepare(
                    "SELECT si.*, COALESCE(e.name, 'Employee') AS employee_name, COALESCE(e.employee_id, '') AS employee_code,
                            COALESCE(d.title, e.type, '') AS designation
                     FROM payroll_salary_sheet_items si
                     LEFT JOIN employees e ON e.id = si.employee_id
                     LEFT JOIN designations d ON d.id = e.designation_id
                     WHERE si.sheet_id = ?
                     ORDER BY si.id ASC"
                );
                $iSt->execute([$sheetId]);
                foreach ($iSt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $row['status'] = (string) ($row['payment_status'] ?? 'Unpaid');
                    $row['allowance'] = (float) ($row['gross_addition'] ?? $row['total_addition'] ?? 0);
                    $row['deduction'] = (float) ($row['gross_deduction'] ?? $row['total_deduction'] ?? 0);
                    $items[] = $row;
                }
            }
        } catch (Throwable $e) {
        }

        api_ok(['selected_sheet_id' => $sheetId, 'sheets' => $sheets, 'items' => $items]);
    }

    public static function accounts(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'accounts', 'accounts_journal_voucher');
        try {
            require_once __DIR__ . '/../../../config/accounts_helpers.php';
            ac_ensure_tables($pdo);
        } catch (Throwable $e) {
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $jType = trim((string) ($body['journal_type'] ?? $body['voucher_type'] ?? 'Journal'));
            if (!in_array($jType, ['Journal', 'Receipt', 'Payment', 'Contra'], true)) {
                api_err('সঠিক journal_type (Journal/Receipt/Payment/Contra) দিন।', 422, 'VALIDATION_ERROR');
            }
            $jDate = trim((string) ($body['journal_date'] ?? $body['voucher_date'] ?? date('Y-m-d')));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $jDate)) {
                $jDate = date('Y-m-d');
            }
            $narration = mb_substr(trim((string) ($body['narration'] ?? $body['description'] ?? '')), 0, 500);
            $lines = is_array($body['lines'] ?? null) ? $body['lines'] : [];

            // Convenience support for single debit/credit pair
            if (!$lines && isset($body['debit_account_id'], $body['credit_account_id'], $body['amount'])) {
                $amt = round((float) $body['amount'], 2);
                $lines = [
                    ['account_id' => (int) $body['debit_account_id'], 'debit' => $amt, 'credit' => 0, 'remarks' => $narration],
                    ['account_id' => (int) $body['credit_account_id'], 'debit' => 0, 'credit' => $amt, 'remarks' => $narration],
                ];
            }
            // Convenience support for single-account Receipt/Payment/Journal/Contra by account_id OR account_head
            if (!$lines && (!empty($body['account_id']) || !empty($body['account_head'])) && !empty($body['amount'])) {
                $amt = round((float) $body['amount'], 2);
                $accId = (int) ($body['account_id'] ?? 0);
                if ($accId <= 0 && !empty($body['account_head'])) {
                    $headName = mb_substr(trim((string) $body['account_head']), 0, 120);
                    $fSt = $pdo->prepare("SELECT id FROM accounts_chart WHERE is_group = 0 AND (LOWER(name) = LOWER(?) OR code = ?) LIMIT 1");
                    $fSt->execute([$headName, $headName]);
                    $accId = (int) ($fSt->fetchColumn() ?: 0);
                    if ($accId <= 0 && $headName !== '') {
                        $accType = $jType === 'Receipt' ? 'Income' : ($jType === 'Contra' ? 'Asset' : 'Expense');
                        $newCode = ($accType === 'Income' ? '4' : ($accType === 'Asset' ? '1' : '5')) . str_pad((string) random_int(100, 999), 3, '0', STR_PAD_LEFT);
                        $pdo->prepare("INSERT INTO accounts_chart (code, name, account_type, is_group, status) VALUES (?, ?, ?, 0, 'Active')")
                            ->execute([$newCode, $headName, $accType]);
                        $accId = (int) $pdo->lastInsertId();
                    }
                }
                $mode = strtolower(trim((string) ($body['payment_mode'] ?? 'cash')));
                $contraQ = $mode === 'bank'
                    ? "SELECT id FROM accounts_chart WHERE is_group = 0 AND (code = '1001' OR LOWER(name) LIKE '%bank%') ORDER BY id ASC LIMIT 1"
                    : "SELECT id FROM accounts_chart WHERE is_group = 0 AND (code = '1000' OR LOWER(name) LIKE '%cash%') ORDER BY id ASC LIMIT 1";
                $cashId = (int) ($pdo->query($contraQ)->fetchColumn() ?: 0);
                if ($cashId <= 0 || $cashId === $accId) {
                    $altQ = $mode === 'bank'
                        ? "SELECT id FROM accounts_chart WHERE is_group = 0 AND id <> ? AND (code = '1000' OR LOWER(name) LIKE '%cash%') ORDER BY id ASC LIMIT 1"
                        : "SELECT id FROM accounts_chart WHERE is_group = 0 AND id <> ? AND (code = '1001' OR LOWER(name) LIKE '%bank%') ORDER BY id ASC LIMIT 1";
                    $altSt = $pdo->prepare($altQ);
                    $altSt->execute([$accId]);
                    $cashId = (int) ($altSt->fetchColumn() ?: 0);
                    if ($cashId <= 0) {
                        $anySt = $pdo->prepare('SELECT id FROM accounts_chart WHERE is_group = 0 AND id <> ? ORDER BY id ASC LIMIT 1');
                        $anySt->execute([$accId]);
                        $cashId = (int) ($anySt->fetchColumn() ?: 0);
                    }
                }
                if ($cashId > 0 && $accId > 0 && $cashId !== $accId && $amt > 0) {
                    if ($jType === 'Receipt') {
                        $lines = [
                            ['account_id' => $cashId, 'debit' => $amt, 'credit' => 0, 'remarks' => $narration],
                            ['account_id' => $accId, 'debit' => 0, 'credit' => $amt, 'remarks' => $narration],
                        ];
                    } else {
                        $lines = [
                            ['account_id' => $accId, 'debit' => $amt, 'credit' => 0, 'remarks' => $narration],
                            ['account_id' => $cashId, 'debit' => 0, 'credit' => $amt, 'remarks' => $narration],
                        ];
                    }
                }
            }

            try {
                $jid = ac_post_journal($pdo, $jType, $jDate, $narration, $lines, self::actorName($auth));
                $noQ = $pdo->prepare('SELECT journal_no FROM accounts_journals WHERE id = ? LIMIT 1');
                $noQ->execute([$jid]);
                api_ok(['id' => $jid, 'journal_no' => (string) ($noQ->fetchColumn() ?: ''), 'journal_type' => $jType], 'ভাউচার সফলভাবে পোস্ট হয়েছে', 201);
            } catch (Throwable $e) {
                api_err($e->getMessage(), 422, 'JOURNAL_ERROR');
            }
        }

        $chart = [];
        $vouchers = [];
        $trialBalance = [];
        $cashBook = [];
        $summary = ['total_income' => 0.0, 'total_expense' => 0.0, 'net_surplus' => 0.0, 'total_dr' => 0.0, 'total_cr' => 0.0];

        try {
            $chart = $pdo->query("SELECT id, code, name, account_type, is_group, opening_balance, opening_balance_type, status FROM accounts_chart WHERE status = 'Active' ORDER BY code ASC")->fetchAll(PDO::FETCH_ASSOC);

            $vSt = $pdo->query(
                "SELECT j.id, j.journal_no, j.journal_type, j.journal_date, j.narration, j.created_by,
                        COALESCE(SUM(jl.debit), 0) AS total_amount,
                        MAX(CASE WHEN ac.code NOT IN ('1000','1001') THEN ac.name END) AS primary_head,
                        MAX(CASE WHEN ac.code IN ('1000','1001') THEN ac.name END) AS cash_bank_head
                 FROM accounts_journals j
                 LEFT JOIN accounts_journal_lines jl ON jl.journal_id = j.id
                 LEFT JOIN accounts_chart ac ON ac.id = jl.account_id
                 GROUP BY j.id, j.journal_no, j.journal_type, j.journal_date, j.narration, j.created_by
                 ORDER BY j.journal_date DESC, j.id DESC LIMIT 40"
            );
            foreach ($vSt ? $vSt->fetchAll(PDO::FETCH_ASSOC) : [] as $vr) {
                $vr['voucher_no'] = (string) ($vr['journal_no'] ?? '');
                $vr['voucher_type'] = (string) ($vr['journal_type'] ?? 'Journal');
                $vr['voucher_date'] = (string) ($vr['journal_date'] ?? '');
                $vr['amount'] = round((float) ($vr['total_amount'] ?? 0), 2);
                $vr['account_head'] = (string) ($vr['primary_head'] ?? $vr['cash_bank_head'] ?? $vr['narration'] ?? '—');
                $cbName = strtolower((string) ($vr['cash_bank_head'] ?? ''));
                $vr['payment_mode'] = str_contains($cbName, 'bank') ? 'Bank' : 'Cash';
                $vouchers[] = $vr;
            }

            $tbSt = $pdo->query(
                "SELECT a.id, a.code, a.name, a.account_type,
                        COALESCE(SUM(jl.debit), 0) AS dr, COALESCE(SUM(jl.credit), 0) AS cr
                 FROM accounts_chart a
                 LEFT JOIN accounts_journal_lines jl ON jl.account_id = a.id
                 WHERE a.is_group = 0 AND a.status = 'Active'
                 GROUP BY a.id, a.code, a.name, a.account_type
                 ORDER BY a.code ASC"
            );
            foreach ($tbSt ? $tbSt->fetchAll(PDO::FETCH_ASSOC) : [] as $r) {
                $dr = round((float) $r['dr'], 2);
                $cr = round((float) $r['cr'], 2);
                $summary['total_dr'] += $dr;
                $summary['total_cr'] += $cr;
                if ($r['account_type'] === 'Income') {
                    $summary['total_income'] += ($cr - $dr);
                } elseif ($r['account_type'] === 'Expense') {
                    $summary['total_expense'] += ($dr - $cr);
                }
                $trialBalance[] = [
                    'id' => (int) $r['id'],
                    'code' => (string) $r['code'],
                    'name' => (string) $r['name'],
                    'account_type' => (string) $r['account_type'],
                    'debit' => $dr,
                    'credit' => $cr,
                ];
            }
            $summary['total_income'] = round($summary['total_income'], 2);
            $summary['total_expense'] = round($summary['total_expense'], 2);
            $summary['net_surplus'] = round($summary['total_income'] - $summary['total_expense'], 2);
            $summary['total_dr'] = round($summary['total_dr'], 2);
            $summary['total_cr'] = round($summary['total_cr'], 2);

            $cbSt = $pdo->query(
                "SELECT j.journal_no, j.journal_type, j.journal_date, j.narration, a.name AS account_name, jl.debit, jl.credit
                 FROM accounts_journal_lines jl
                 JOIN accounts_journals j ON j.id = jl.journal_id
                 JOIN accounts_chart a ON a.id = jl.account_id
                 WHERE a.code IN ('1000', '1001') OR LOWER(a.name) LIKE '%cash%' OR LOWER(a.name) LIKE '%bank%'
                 ORDER BY j.journal_date DESC, jl.id DESC LIMIT 30"
            );
            $cashBook = $cbSt ? $cbSt->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (Throwable $e) {
        }

        $cashBankAccounts = [];
        $cashBal = 0.0;
        $bankBal = 0.0;
        foreach ($trialBalance as $tb) {
            $isBank = $tb['code'] === '1001' || stripos($tb['name'], 'bank') !== false;
            $isCash = $tb['code'] === '1000' || stripos($tb['name'], 'cash') !== false;
            if ($isCash || $isBank) {
                $bal = round($tb['debit'] - $tb['credit'], 2);
                if ($isBank) {
                    $bankBal += $bal;
                } else {
                    $cashBal += $bal;
                }
                $cashBankAccounts[] = [
                    'id' => $tb['id'],
                    'code' => $tb['code'],
                    'name' => $tb['name'],
                    'account_name' => $tb['name'],
                    'account_type' => $isBank ? 'Bank' : 'Cash',
                    'balance' => $bal,
                ];
            }
        }
        $summary['cash_balance'] = round($cashBal, 2);
        $summary['bank_balance'] = round($bankBal, 2);

        api_ok([
            'summary' => $summary,
            'chart' => $chart,
            'vouchers' => $vouchers,
            'cash_bank_book' => $cashBook,
            'cash_bank_accounts' => $cashBankAccounts,
            'trial_balance' => $trialBalance,
        ]);
    }

    public static function scholarships(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'scholarship', 'scholarship_applications');
        try {
            require_once __DIR__ . '/../../../config/scholarship_helpers.php';
            require_once __DIR__ . '/../../../config/scholarship_application_helpers.php';
            sch_ensure_tables($pdo);
            sa_ensure_tables($pdo);
        } catch (Throwable $e) {
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? '')));

            if ($action === 'create_scheme') {
                $name = mb_substr(trim((string) ($body['name'] ?? $body['title'] ?? '')), 0, 150);
                $catRaw = trim((string) ($body['category'] ?? 'School'));
                $category = in_array($catRaw, ['Government', 'Board', 'NGO', 'School'], true) ? $catRaw : 'School';
                $desc = mb_substr(trim((string) ($body['description'] ?? $body['criteria'] ?? '')), 0, 500);
                $amount = round(max(0.0, (float) ($body['amount'] ?? $body['default_amount'] ?? 0)), 2);
                if ($name === '') {
                    api_err('বৃত্তি স্কিমের নাম আবশ্যক।', 422, 'VALIDATION_ERROR');
                }
                try {
                    $chkA = $pdo->query("SHOW COLUMNS FROM scholarship_types LIKE 'default_amount'")->fetch();
                    if (!$chkA) {
                        $pdo->exec('ALTER TABLE scholarship_types ADD COLUMN default_amount DECIMAL(10,2) NOT NULL DEFAULT 0');
                    }
                } catch (Throwable $eA) {
                }
                try {
                    $pdo->prepare("INSERT INTO scholarship_types (name, category, description, default_amount, status) VALUES (?, ?, ?, ?, 'Active')")
                        ->execute([$name, $category, $desc, $amount]);
                } catch (Throwable $eIns) {
                    $pdo->prepare("INSERT INTO scholarship_types (name, category, description, status) VALUES (?, ?, ?, 'Active')")
                        ->execute([$name, $category, $desc]);
                }
                api_ok(['id' => (int) $pdo->lastInsertId(), 'name' => $name, 'amount' => $amount], 'নতুন বৃত্তি স্কিম যুক্ত হয়েছে', 201);
            }

            if ($action === 'poor_fund_aid') {
                $stuRaw = trim((string) ($body['student_id'] ?? ''));
                $amount = round((float) ($body['amount'] ?? 0), 2);
                $reason = mb_substr(trim((string) ($body['reason'] ?? '')), 0, 255);
                if ($stuRaw === '' || $amount <= 0) {
                    api_err('সঠিক শিক্ষার্থী ও সহায়তার পরিমাণ দিন।', 422, 'VALIDATION_ERROR');
                }
                $sSt = $pdo->prepare('SELECT id FROM students WHERE id = ? OR student_id = ? LIMIT 1');
                $sSt->execute([ctype_digit($stuRaw) ? (int) $stuRaw : 0, $stuRaw]);
                $stuPk = (int) ($sSt->fetchColumn() ?: 0);
                if ($stuPk <= 0) {
                    api_err('শিক্ষার্থী খুঁজে পাওয়া যায়নি।', 404, 'NOT_FOUND');
                }
                $sessionId = self::currentSessionId($pdo) ?: 1;
                $rcNo = 'PF-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
                $pdo->prepare('INSERT INTO poor_fund_aids (session_id, student_id, amount, reason, receipt_no, given_by, given_at) VALUES (?, ?, ?, ?, ?, ?, NOW())')
                    ->execute([$sessionId, $stuPk, $amount, $reason, $rcNo, self::actorName($auth)]);
                api_ok(['id' => (int) $pdo->lastInsertId(), 'receipt_no' => $rcNo], 'দরিদ্র তহবিল সহায়তা রেকর্ড হয়েছে', 201);
            }

            $appId = (int) ($body['application_id'] ?? $body['id'] ?? 0);
            $decRaw = strtolower(trim((string) ($body['decision'] ?? $body['status'] ?? $action)));
            if ($appId <= 0 || !in_array($decRaw, ['approve', 'approved', 'reject', 'rejected'], true)) {
                api_err('সঠিক application_id ও decision (Approved/Rejected) দিন।', 422, 'VALIDATION_ERROR');
            }
            $newStatus = in_array($decRaw, ['approve', 'approved'], true) ? 'Approved' : 'Rejected';
            try {
                $note = mb_substr(trim((string) ($body['remarks'] ?? $body['review_note'] ?? '')), 0, 255);
                $pdo->prepare('UPDATE scholarship_applications SET status = ?, admin_remarks = COALESCE(NULLIF(?, \'\'), admin_remarks), reviewed_by = ?, reviewed_at = NOW() WHERE id = ?')
                    ->execute([$newStatus, $note, self::actorName($auth), $appId]);
                api_ok(['id' => $appId, 'status' => $newStatus, 'note' => $note], $newStatus === 'Approved' ? 'বৃত্তির আবেদন অনুমোদিত হয়েছে' : 'বৃত্তির আবেদন প্রত্যাখ্যান করা হয়েছে');
            } catch (Throwable $e) {
                api_err('বৃত্তির আবেদন আপডেট করা যায়নি।', 500, 'UPDATE_FAILED');
            }
        }

        $schemes = [];
        $applications = [];
        $poorFundTotal = 0.0;
        $poorFundRecords = [];

        try {
            $rawSchemes = $pdo->query("SELECT * FROM scholarship_types ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rawSchemes as $sc) {
                $schemes[] = [
                    'id' => (int) $sc['id'],
                    'name' => (string) ($sc['name'] ?? ''),
                    'title' => (string) ($sc['name'] ?? ''),
                    'category' => (string) ($sc['category'] ?? 'School'),
                    'description' => (string) ($sc['description'] ?? ''),
                    'amount' => round((float) ($sc['default_amount'] ?? $sc['amount'] ?? 0), 2),
                    'status' => (string) ($sc['status'] ?? 'Active'),
                ];
            }
        } catch (Throwable $e) {
        }
        try {
            $applications = $pdo->query(
                "SELECT a.*, COALESCE(s.name_en, 'Student') AS student_name, COALESCE(s.student_id, '') AS student_code,
                        COALESCE(ac.class_name, '') AS class_name,
                        COALESCE(st.name, 'School Scholarship') AS scheme_name,
                        COALESCE(st.name, 'School Scholarship') AS scheme_title
                 FROM scholarship_applications a
                 LEFT JOIN students s ON s.id = a.student_id
                 LEFT JOIN academic_classes ac ON ac.id = a.class_id
                 LEFT JOIN scholarship_types st ON st.id = a.scholarship_type_id
                 ORDER BY CASE WHEN a.status = 'Pending' THEN 0 ELSE 1 END, a.id DESC LIMIT 80"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            try {
                $applications = $pdo->query(
                    "SELECT a.*, COALESCE(s.name_en, 'Student') AS student_name, COALESCE(s.student_id, '') AS student_code,
                            COALESCE(ac.class_name, '') AS class_name, 'School Scholarship' AS scheme_name, 'School Scholarship' AS scheme_title
                     FROM scholarship_applications a
                     LEFT JOIN students s ON s.id = a.student_id
                     LEFT JOIN academic_classes ac ON ac.id = a.class_id
                     ORDER BY CASE WHEN a.status = 'Pending' THEN 0 ELSE 1 END, a.id DESC LIMIT 80"
                )->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e2) {
            }
        }
        try {
            $poorFundTotal = round((float) $pdo->query('SELECT COALESCE(SUM(amount), 0) FROM poor_fund_aids')->fetchColumn(), 2);
            $poorFundRecords = $pdo->query(
                "SELECT pf.id, pf.student_id, pf.amount, pf.reason, pf.receipt_no, pf.given_by, pf.given_at,
                        COALESCE(s.name_en, 'Student') AS student_name, COALESCE(s.student_id, '') AS student_code
                 FROM poor_fund_aids pf
                 LEFT JOIN students s ON s.id = pf.student_id
                 ORDER BY pf.id DESC LIMIT 30"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        api_ok([
            'schemes' => $schemes,
            'applications' => $applications,
            'poor_fund_total' => $poorFundTotal,
            'poor_fund' => $poorFundRecords,
        ]);
    }
}
