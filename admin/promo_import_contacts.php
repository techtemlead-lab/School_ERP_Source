<?php
// admin/promo_import_contacts.php - Promotional Module > Import Contacts (CSV থেকে বাল্ক মোবাইল নাম্বার আমদানি)

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS promo_groups (
        id INT AUTO_INCREMENT PRIMARY KEY,
        group_name VARCHAR(150) NOT NULL,
        image_path VARCHAR(255) NULL,
        status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS promo_contacts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        group_id INT NOT NULL,
        mobile VARCHAR(20) NOT NULL,
        status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_group (group_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

// -----------------------------------------------------------
// Sample CSV ডাউনলোড (index.php এর output buffer এর মধ্যে থেকেও কাজ করে,
// কারণ শুরুতেই ob_end_clean() করে হেডার পাঠানো হচ্ছে)
// -----------------------------------------------------------
if (($_GET['action'] ?? '') === 'sample_csv') {
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sample_contacts.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['mobile']);
    fputcsv($out, ['01717xxxxxx']);
    fputcsv($out, ['01625xxxxxx']);
    fclose($out);
    exit();
}

function pic_esc($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

function pic_normalize_mobile(string $num): ?string
{
    $num = str_replace("\xEF\xBB\xBF", '', $num);
    $num = trim($num);
    if ($num === '') return null;
    if (preg_match('/^[+-]?\d+(?:\.\d+)?[eE][+-]?\d+$/', $num)) {
        $num = sprintf('%.0f', (float) $num);
    }
    $num = preg_replace('/[^0-9]/', '', $num);
    if ($num === '') return null;
    if (strlen($num) === 11 && str_starts_with($num, '01')) { return $num; }
    if (strlen($num) === 13 && str_starts_with($num, '8801')) { return substr($num, 2); }
    if (strlen($num) === 10 && str_starts_with($num, '1')) { return '0' . $num; }
    return null;
}

function pic_strip_bom(string $s): string
{
    return preg_replace('/^\xEF\xBB\xBF/', '', $s);
}

function pic_detect_delimiter(array $lines): string
{
    $sample = implode("\n", array_slice($lines, 0, 5));
    $bestDelim = ',';
    $bestCount = 0;
    foreach ([',', ';', "\t"] as $d) {
        $c = substr_count($sample, $d);
        if ($c > $bestCount) {
            $bestCount = $c;
            $bestDelim = $d;
        }
    }
    return $bestDelim;
}

function pic_xlsx_col_index(string $ref): ?int
{
    if (!preg_match('/^([A-Za-z]+)/', $ref, $m)) return null;
    $letters = strtoupper($m[1]);
    $idx = 0;
    for ($i = 0; $i < strlen($letters); $i++) {
        $idx = $idx * 26 + (ord($letters[$i]) - 64);
    }
    return $idx - 1;
}

function pic_parse_rows(string $tmpPath, string $ext, ?string &$parseErr = null): array
{
    $rows = [];
    if ($ext === 'csv') {
        $fh = fopen($tmpPath, 'r');
        if (!$fh) {
            $parseErr = 'ফাইল পড়া যায়নি।';
            return [];
        }
        $sampleLines = [];
        while (count($sampleLines) < 5 && ($line = fgets($fh)) !== false) {
            $line = pic_strip_bom($line);
            if (trim($line) !== '') $sampleLines[] = $line;
        }
        $delim = pic_detect_delimiter($sampleLines);
        rewind($fh);
        while (($row = fgetcsv($fh, 0, $delim)) !== false) {
            if (!empty($row)) {
                $row[0] = pic_strip_bom((string) ($row[0] ?? ''));
            }
            $rows[] = $row;
        }
        fclose($fh);
    } elseif ($ext === 'txt') {
        $content = file_get_contents($tmpPath);
        if ($content === false) {
            $parseErr = 'ফাইল পড়া যায়নি।';
            return [];
        }
        $content = pic_strip_bom($content);
        $rawLines = preg_split('/\r\n|\r|\n/', $content);
        $lines = [];
        foreach ($rawLines as $l) {
            if (trim($l) !== '') $lines[] = $l;
        }
        if (!$lines) return [];

        $firstTokens = preg_split('/[,;\t]+/', $lines[0]);
        $hasHeader = false;
        foreach ($firstTokens as $tok) {
            if (preg_match('/^(mobile|mobile[_\s-]*no|mobile[_\s-]*number|phone|phone[_\s-]*no|phone[_\s-]*number|cell|contact|contact[_\s-]*no|tel|telephone|number|whatsapp|name|full[_\s-]*name|student[_\s-]*name|মোবাইল|ফোন|নাম)$/iu', trim($tok))) {
                $hasHeader = true;
                break;
            }
        }

        $isFlatList = false;
        if (!$hasHeader) {
            foreach ($lines as $l) {
                $parts = preg_split('/[,;\t]+/', $l);
                $validInLine = 0;
                foreach ($parts as $p) {
                    if (pic_normalize_mobile((string) $p) !== null) $validInLine++;
                }
                if ($validInLine >= 2) {
                    $isFlatList = true;
                    break;
                }
            }
        }

        if ($isFlatList) {
            foreach ($lines as $l) {
                foreach (preg_split('/[,;\t]+/', $l) as $tok) {
                    $tok = trim($tok);
                    if ($tok !== '') $rows[] = [$tok];
                }
            }
        } else {
            $delim = pic_detect_delimiter($lines);
            foreach ($lines as $l) {
                $rows[] = str_getcsv($l, $delim);
            }
        }
    } elseif ($ext === 'xlsx') {
        if (!class_exists('ZipArchive')) {
            $parseErr = 'সার্ভারে ZipArchive এক্সটেনশন সক্রিয় নেই, তাই .xlsx পড়া যাচ্ছে না।';
            return [];
        }
        $zip = new ZipArchive();
        if ($zip->open($tmpPath) !== true) {
            $parseErr = 'XLSX ফাইল খোলা যায়নি।';
            return [];
        }

        $prevUseErrors = libxml_use_internal_errors(true);
        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssXml !== false) {
            $sx = simplexml_load_string($ssXml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
            if ($sx !== false && isset($sx->si)) {
                foreach ($sx->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } else {
                        $txt = '';
                        if (isset($si->r)) {
                            foreach ($si->r as $r) {
                                $txt .= (string) ($r->t ?? '');
                            }
                        }
                        $sharedStrings[] = $txt;
                    }
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheetXml === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', (string) $name)) {
                    $sheetXml = $zip->getFromName((string) $name);
                    break;
                }
            }
        }
        $zip->close();

        if ($sheetXml === false) {
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
            $parseErr = 'XLSX ফাইলে worksheet (sheet1.xml) পাওয়া যায়নি।';
            return [];
        }

        $ws = simplexml_load_string($sheetXml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);
        if ($ws === false || !isset($ws->sheetData->row)) {
            $parseErr = 'XLSX ফাইলের ডাটা পার্স করা যায়নি।';
            return [];
        }

        foreach ($ws->sheetData->row as $xmlRow) {
            $rowCells = [];
            $nextCol = 0;
            $maxCol = -1;
            foreach ($xmlRow->c as $c) {
                $colIdx = pic_xlsx_col_index((string) ($c['r'] ?? ''));
                if ($colIdx === null) {
                    $colIdx = $nextCol;
                }
                $nextCol = $colIdx + 1;
                if ($colIdx > $maxCol) $maxCol = $colIdx;

                $type = (string) ($c['t'] ?? '');
                $val = '';
                if ($type === 's') {
                    $sIdx = (int) ($c->v ?? -1);
                    $val = $sharedStrings[$sIdx] ?? '';
                } elseif ($type === 'inlineStr') {
                    if (isset($c->is->t)) {
                        $val = (string) $c->is->t;
                    } elseif (isset($c->is->r)) {
                        foreach ($c->is->r as $r) {
                            $val .= (string) ($r->t ?? '');
                        }
                    }
                } else {
                    $val = (string) ($c->v ?? '');
                }
                $rowCells[$colIdx] = $val;
            }
            if ($maxCol >= 0) {
                $dense = [];
                for ($col = 0; $col <= $maxCol; $col++) {
                    $dense[] = $rowCells[$col] ?? '';
                }
                $rows[] = $dense;
            }
        }
    }

    // Filter out completely empty rows
    return array_values(array_filter($rows, function ($r) {
        if (!is_array($r)) return false;
        foreach ($r as $cell) {
            if (trim(str_replace("\xEF\xBB\xBF", '', (string) $cell)) !== '') return true;
        }
        return false;
    }));
}

$pic_err = $_SESSION['pic_err'] ?? '';
$pic_msg = $_SESSION['pic_msg'] ?? '';
unset($_SESSION['pic_err'], $_SESSION['pic_msg']);

// -----------------------------------------------------------
// POST: CSV Import
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_contacts'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['pic_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=promo_import_contacts');
        exit();
    }

    $group_id = (int) ($_POST['group_id'] ?? 0);
    $status   = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

    if ($group_id <= 0) {
        $_SESSION['pic_err'] = 'Group Name সিলেক্ট করা আবশ্যক।';
    } elseif (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['pic_err'] = 'একটা ফাইল (.csv, .txt বা .xlsx) আপলোড করুন।';
    } else {
        $ext = strtolower(pathinfo($_FILES['csv_file']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['csv', 'txt', 'xlsx'], true)) {
            $_SESSION['pic_err'] = 'শুধুমাত্র .csv, .txt অথবা .xlsx ফাইল আপলোড করা যাবে।';
        } else {
            $parseErr = null;
            $rows = pic_parse_rows($_FILES['csv_file']['tmp_name'], $ext, $parseErr);
            if ($parseErr !== null) {
                $_SESSION['pic_err'] = $parseErr;
            } elseif (!$rows) {
                $_SESSION['pic_err'] = 'ফাইলে কোনো ডাটা পাওয়া যায়নি।';
            } else {
                // Auto-detect mobile / name columns & header row
                $headerRow = array_map(fn($v) => trim(str_replace("\xEF\xBB\xBF", '', (string) $v)), $rows[0]);
                $mobileCol = null;
                $nameCol = null;
                $hasHeader = false;

                foreach ($headerRow as $cIdx => $hVal) {
                    if ($mobileCol === null && preg_match('/^(mobile|mobile[_\s-]*no|mobile[_\s-]*number|phone|phone[_\s-]*no|phone[_\s-]*number|cell|contact|contact[_\s-]*no|tel|telephone|number|whatsapp|মোবাইল|ফোন)$/iu', $hVal)) {
                        $mobileCol = (int) $cIdx;
                        $hasHeader = true;
                    } elseif ($nameCol === null && preg_match('/^(name|full[_\s-]*name|student[_\s-]*name|contact[_\s-]*name|নাম)$/iu', $hVal)) {
                        $nameCol = (int) $cIdx;
                        $hasHeader = true;
                    }
                }

                if ($mobileCol === null) {
                    $colHits = [];
                    $scanLimit = min(count($rows), 50);
                    for ($rIdx = 0; $rIdx < $scanLimit; $rIdx++) {
                        foreach ($rows[$rIdx] as $cIdx => $cVal) {
                            if ($nameCol !== null && (int) $cIdx === $nameCol) continue;
                            if (pic_normalize_mobile((string) $cVal) !== null) {
                                $colHits[$cIdx] = ($colHits[$cIdx] ?? 0) + 1;
                            }
                        }
                    }
                    if ($colHits) {
                        arsort($colHits);
                        $mobileCol = (int) array_key_first($colHits);
                    } else {
                        $mobileCol = 0;
                    }
                }

                $startIdx = 0;
                $firstCell = $headerRow[$mobileCol] ?? '';
                if ($hasHeader) {
                    $startIdx = 1;
                } elseif ($firstCell !== '' && pic_normalize_mobile($firstCell) === null && !preg_match('/\d/', $firstCell)) {
                    $startIdx = 1;
                }

                // Load existing numbers in target group_id for deduplication
                $existingStmt = $pdo->prepare("SELECT mobile FROM promo_contacts WHERE group_id = ?");
                $existingStmt->execute([$group_id]);
                $seenMobiles = [];
                foreach ($existingStmt->fetchAll(PDO::FETCH_COLUMN) as $em) {
                    $emStr = trim((string) $em);
                    if ($emStr !== '') $seenMobiles[$emStr] = true;
                    $normEm = pic_normalize_mobile($emStr);
                    if ($normEm !== null) $seenMobiles[$normEm] = true;
                }

                $added = 0;
                $duplicates = 0;
                $skipped = 0;
                $stmt = $pdo->prepare("INSERT INTO promo_contacts (group_id, mobile, status) VALUES (?, ?, ?)");
                $pdo->beginTransaction();
                try {
                    $totalRows = count($rows);
                    for ($i = $startIdx; $i < $totalRows; $i++) {
                        $raw = trim(str_replace("\xEF\xBB\xBF", '', (string) ($rows[$i][$mobileCol] ?? '')));
                        if ($raw === '') continue;
                        $n = pic_normalize_mobile($raw);
                        if ($n === null) {
                            $skipped++;
                            continue;
                        }
                        if (isset($seenMobiles[$n])) {
                            $duplicates++;
                            continue;
                        }
                        $seenMobiles[$n] = true;
                        $stmt->execute([$group_id, $n, $status]);
                        $added++;
                    }
                    $pdo->commit();
                    $msgParts = ["{$added} টি Contact ইমপোর্ট করা হয়েছে।"];
                    if ($duplicates > 0) $msgParts[] = "{$duplicates} টি ডুপ্লিকেট নাম্বার বাদ পড়েছে।";
                    if ($skipped > 0) $msgParts[] = "{$skipped} টি সারি সঠিক ফরম্যাটে না থাকায় বাদ পড়েছে।";
                    $_SESSION['pic_msg'] = implode(' ', $msgParts);
                    if ($added > 0) {
                        sec_log_activity($pdo, 'Promotional', 'Import', strtoupper($ext) . " থেকে {$added} টি Contact ইমপোর্ট করা হয়েছে (Group ID: {$group_id})");
                    }
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $_SESSION['pic_err'] = 'ইমপোর্ট করতে সমস্যা হয়েছে, আবার চেষ্টা করুন।';
                }
            }
        }
    }

    header('Location: index.php?page=promo_import_contacts');
    exit();
}

$groups = $pdo->query("SELECT id, group_name FROM promo_groups WHERE status = 'Active' ORDER BY group_name ASC")->fetchAll();
?>

<div class="card-custom">
    <?php if ($pic_msg): ?><div class="alert alert-success py-2"><?php echo pic_esc($pic_msg); ?></div><?php endif; ?>
    <?php if ($pic_err): ?><div class="alert alert-danger py-2"><?php echo pic_esc($pic_err); ?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <a href="index.php?page=promo_contacts" class="d-inline-block bg-warning bg-opacity-75 p-2 text-decoration-none" style="width:40px;border-radius:4px;" title="My Contacts এ ফিরে যান">
            <i class="fa-solid fa-gift text-white"></i>
        </a>
    </div>

    <?php if (!$groups): ?>
        <div class="alert alert-warning">প্রথমে <a href="index.php?page=promo_groups&view=add">একটা Group তৈরি করুন</a>, তারপর এখান থেকে CSV ইমপোর্ট করা যাবে।</div>
    <?php else: ?>
    <form method="POST" action="index.php?page=promo_import_contacts" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>

        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">Group Name <span class="text-danger">*</span></label>
            <div class="col-sm-6">
                <select name="group_id" class="form-select" required>
                    <option value="">Select My Group</option>
                    <?php foreach ($groups as $g): ?>
                        <option value="<?php echo (int) $g['id']; ?>"><?php echo pic_esc($g['group_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="row mb-1 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">Import <span class="text-danger">*</span></label>
            <div class="col-sm-6 d-flex align-items-center gap-2">
                <input type="file" name="csv_file" class="form-control" accept=".csv,.txt,.xlsx" required>
                <a href="index.php?page=promo_import_contacts&action=sample_csv" class="btn btn-warning text-nowrap fw-bold">Download Sample File</a>
            </div>
        </div>
        <div class="row mb-3">
            <div class="col-sm-6 offset-sm-3"><small class="text-muted fst-italic">Please Upload .csv, .txt or .xlsx File — মোবাইল নাম্বারের কলাম স্বয়ংক্রিয়ভাবে শনাক্ত হবে (ডুপ্লিকেট বাদ পড়বে)</small></div>
        </div>

        <div class="row mb-4 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">Status <span class="text-danger">*</span></label>
            <div class="col-sm-6">
                <select name="status" class="form-select">
                    <option value="Active">Active</option>
                    <option value="Inactive">Inactive</option>
                </select>
            </div>
        </div>

        <hr>
        <div class="row">
            <div class="col-sm-6 offset-sm-3">
                <?php if (perm_can_add($pdo, 'promo_import_contacts')): ?>
                <button type="submit" name="import_contacts" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;">Create</button>
                <?php endif; ?>
                <a href="index.php?page=promo_contacts" class="btn btn-danger px-4 fw-bold ms-2">Cancel</a>
            </div>
        </div>
    </form>
    <?php endif; ?>
</div>
