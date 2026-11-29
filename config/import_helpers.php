<?php
// config/import_helpers.php - Excel(.xlsx)/CSV/TXT বাল্ক ইমপোর্টের জন্য শেয়ার্ড হেল্পার ফাংশন।
// Student Import, Employee Import ইত্যাদি সব বাল্ক-ইমপোর্ট ফিচার এই একই ফাইল ব্যবহার করে
// — কোনো composer library ছাড়াই .xlsx পড়া হয় (Excel ফাইল আসলে একটা ZIP + XML,
// ZipArchive + SimpleXML দিয়ে হালকা-পাতলা নিজস্ব রিডার)।

if (!function_exists('import_detect_delimiter')) {

function import_detect_delimiter(string $firstLine): string
{
    $counts = [',' => substr_count($firstLine, ','), "\t" => substr_count($firstLine, "\t"), ';' => substr_count($firstLine, ';')];
    arsort($counts);
    return array_key_first($counts) ?: ',';
}

function import_parse_csv_txt(string $path): array
{
    $fh = @fopen($path, 'rb');
    if (!$fh) {
        return [];
    }
    try {
        $bom = fread($fh, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($fh);
        }
        $firstLine = fgets($fh);
        if ($firstLine === false) {
            return [];
        }
        $delim = import_detect_delimiter($firstLine);
        if ($bom === "\xEF\xBB\xBF") {
            fseek($fh, 3);
        } else {
            rewind($fh);
        }
        $rows = [];
        while (($row = fgetcsv($fh, 0, $delim, '"', '\\')) !== false) {
            if ($row === [null] || (count($row) === 1 && trim((string) $row[0]) === '')) {
                continue;
            }
            $rows[] = $row;
        }
        return $rows;
    } finally {
        fclose($fh);
    }
}

function import_xlsx_col_to_index(string $ref): int
{
    preg_match('/^([A-Z]+)/', strtoupper($ref), $m);
    $letters = $m[1] ?? 'A';
    if (strlen($letters) > 3) {
        return 1000;
    }
    $col = 0;
    foreach (str_split($letters) as $ch) {
        $col = $col * 26 + (ord($ch) - 64);
    }
    return max(0, $col - 1);
}

function import_xlsx_read_entry_bounded(ZipArchive $zip, string $name, int $maxBytes = 10485760): string|false
{
    $stat = $zip->statName($name);
    if (!$stat || ($stat['size'] ?? 0) > $maxBytes) {
        return false;
    }
    $fp = $zip->getStream($name);
    if (!$fp) {
        return false;
    }
    $data = '';
    try {
        while (!feof($fp)) {
            $chunk = fread($fp, 65536);
            if ($chunk === false) {
                return false;
            }
            $data .= $chunk;
            if (strlen($data) > $maxBytes) {
                return false;
            }
        }
    } finally {
        fclose($fp);
    }
    return $data;
}

function import_parse_xlsx(string $path): array
{
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new Exception('ফাইলটি বৈধ .xlsx ফাইল না (ZIP হিসেবে খোলা যায়নি)।');
    }

    $sharedStrings = [];
    $ssXml = import_xlsx_read_entry_bounded($zip, 'xl/sharedStrings.xml');
    if ($ssXml !== false) {
        $ssDom = @simplexml_load_string($ssXml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        if ($ssDom !== false) {
            foreach ($ssDom->si as $si) {
                if (isset($si->t)) {
                    $sharedStrings[] = (string) $si->t;
                } else {
                    $text = '';
                    foreach ($si->r as $r) { $text .= (string) $r->t; }
                    $sharedStrings[] = $text;
                }
            }
        }
    }

    $sheetXml = import_xlsx_read_entry_bounded($zip, 'xl/worksheets/sheet1.xml');
    if ($sheetXml === false) {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name)) {
                $sheetXml = import_xlsx_read_entry_bounded($zip, $name);
                break;
            }
        }
    }
    $zip->close();

    if ($sheetXml === false) {
        throw new Exception('এই .xlsx ফাইলে কোনো শীট খুঁজে পাওয়া যায়নি (অথবা ফাইলটি ১০MB সীমার বেশি)।');
    }

    $dom = @simplexml_load_string($sheetXml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    if ($dom === false) {
        throw new Exception('.xlsx ফাইলের শীট পড়া যায়নি (corrupted হতে পারে)।');
    }

    $maxAllowedCol = 100;
    $rows = [];
    if (!isset($dom->sheetData->row)) {
        return $rows;
    }
    foreach ($dom->sheetData->row as $row) {
        $rowData = [];
        $maxCol = -1;
        $cellMap = [];
        foreach ($row->c as $c) {
            $ref = (string) $c['r'];
            $idx = $ref ? import_xlsx_col_to_index($ref) : count($cellMap);
            if ($idx > $maxAllowedCol) {
                continue;
            }
            $type = (string) $c['t'];
            $value = '';
            if ($type === 's') {
                $si = (int) $c->v;
                $value = $sharedStrings[$si] ?? '';
            } elseif ($type === 'inlineStr') {
                $value = (string) $c->is->t;
            } else {
                $value = (string) $c->v;
            }
            $cellMap[$idx] = $value;
            $maxCol = max($maxCol, $idx);
        }
        if ($maxCol >= 0) {
            for ($i = 0; $i <= $maxCol; $i++) {
                $rowData[] = $cellMap[$i] ?? '';
            }
            $rows[] = $rowData;
        }
    }
    return $rows;
}

function import_normalize_header(string $h): string
{
    $h = mb_strtolower(trim($h));
    $h = preg_replace('/\s+/', ' ', $h);
    return $h;
}

function import_map_headers(array $headerRow, array $aliases): array
{
    $map = []; // column index => field key
    foreach ($headerRow as $idx => $raw) {
        $norm = import_normalize_header((string) $raw);
        foreach ($aliases as $field => $variants) {
            if (in_array($norm, $variants, true)) {
                $map[$idx] = $field;
                break;
            }
        }
    }
    return $map;
}

// ফাইল এক্সটেনশন অনুযায়ী সঠিক পার্সার কল করা — সব import ফাইলের জন্য একই এন্ট্রি পয়েন্ট
function import_excel_date($val): string
{
    $s = trim((string) ($val ?? ''));
    if ($s === '') return '';
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return $s;
    if (is_numeric($s) && (float) $s >= 1 && (float) $s <= 2958465) {
        $unix = (int) round(((float) $s - 25569) * 86400);
        return gmdate('Y-m-d', $unix);
    }
    $ts = strtotime($s);
    return $ts !== false ? date('Y-m-d', $ts) : $s;
}

function import_parse_file(string $tmpPath, string $ext): array
{
    return $ext === 'xlsx' ? import_parse_xlsx($tmpPath) : import_parse_csv_txt($tmpPath);
}

// প্রাইভেট টেম্প ডিরেক্টরি (ওয়েবরুটের বাইরে — HTTP থেকে ডাউনলোডযোগ্য নয়)
function import_temp_dir(): string
{
    $code = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) ($GLOBALS['tenant']['school_code'] ?? 'legacy'));
    $dir = rtrim(sys_get_temp_dir(), '/\\') . '/erp_import_tmp_' . $code . '/';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir;
}

function import_save_preview(string $dir, string $prefix, array $rows): string
{
    $token = bin2hex(random_bytes(16));
    $payload = [
        'tenant' => (string) ($GLOBALS['tenant']['school_code'] ?? 'legacy'),
        'user'   => (string) ($_SESSION['admin_user'] ?? ''),
        'branch' => function_exists('branch_current_id') ? branch_current_id() : null,
        'rows'   => $rows,
    ];
    $path = $dir . $prefix . $token . '.json';
    file_put_contents($path, json_encode($payload, JSON_UNESCAPED_UNICODE), LOCK_EX);
    @chmod($path, 0600);
    return $token;
}

function import_load_preview(string $dir, string $prefix, string $token, ?string &$filePath = null): ?array
{
    if (!preg_match('/^[a-f0-9]{16,64}$/', $token)) {
        return null;
    }
    $path = $dir . $prefix . $token . '.json';
    if (!is_file($path)) {
        return null;
    }
    $decoded = json_decode((string) file_get_contents($path), true);
    if (!is_array($decoded)) {
        return null;
    }
    // পুরনো ফরম্যাট (raw array) বনাম নতুন বাউন্ড ফরম্যাট
    if (isset($decoded['rows']) && array_key_exists('tenant', $decoded)) {
        $curTenant = (string) ($GLOBALS['tenant']['school_code'] ?? 'legacy');
        $curUser   = (string) ($_SESSION['admin_user'] ?? '');
        if ($decoded['tenant'] !== $curTenant || ($decoded['user'] !== '' && $decoded['user'] !== $curUser)) {
            return null;
        }
        $filePath = $path;
        return is_array($decoded['rows']) ? $decoded['rows'] : [];
    }
    $filePath = $path;
    return $decoded;
}

// টেম্প ফোল্ডারে ১ ঘন্টার বেশি পুরনো import_*.json ফাইল অটো ক্লিনআপ
function import_cleanup_old_temp(string $dir): void
{
    foreach (glob($dir . 'import_*') ?: [] as $f) {
        if (is_file($f) && (time() - filemtime($f)) > 3600) { @unlink($f); }
    }
}

} // function_exists guard
