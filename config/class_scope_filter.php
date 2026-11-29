<?php
/**
 * config/class_scope_filter.php
 * -----------------------------------------------------------
 * সাইটজুড়ে context-aware স্মার্ট ক্যাসকেডিং ফিল্টার হেল্পার ও গ্লোবাল স্ক্রিপ্ট:
 *  - Academic: Branch -> Session -> Medium -> Shift -> Class -> Group (only if has_group=1)
 *              -> Section -> Subject -> Exam Term / Part -> Student
 *  - HR:       Role Type (Teachers / Staffs / Board Of Directors / Academic Committee)
 *              -> Designation / Employee Type / Working Shift / Salary Grade / Employee
 *
 * রিইউজেবল হেল্পার:
 *  - csf_class_has_group(PDO $pdo, int $class_id): bool
 *  - csf_classes_group_map(PDO $pdo): array
 *  - csf_eligible_subject_types(PDO $pdo, array $filters = []): array
 *  - csf_scope_data(PDO $pdo): array
 *  - csf_hr_role_types(): array
 *  - csf_hr_scope_maps(PDO $pdo): array
 *  - csf_hr_options_for_role(PDO $pdo, string $role_type = ''): array
 *  - csf_filter_js(PDO $pdo): string
 *
 * ব্যবহার:
 *  - হেল্পার ব্যবহার করতে পেজের শুরুতে require_once __DIR__ . '/../config/class_scope_filter.php';
 *    (কোনো HTML/JS আউটপুট দেয় না)।
 *  - admin/index.php ও teacher/index.php এর শেষে include করলে স্বয়ংক্রিয়ভাবে গ্লোবাল JS যুক্ত হয়।
 */

if (!function_exists('csf_db_key')) {
    function csf_db_key(PDO $pdo, string $name): string
    {
        try {
            $db = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
        } catch (Throwable $e) {
            $db = '';
        }
        return $db . '|' . $name;
    }
}

if (!function_exists('csf_table_exists')) {
    function csf_table_exists(PDO $pdo, string $table): bool
    {
        static $cache = [];
        $k = csf_db_key($pdo, 'tbl_' . $table);
        if (isset($cache[$k])) {
            return $cache[$k];
        }
        try {
            $st = $pdo->prepare(
                "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1"
            );
            $st->execute([$table]);
            return $cache[$k] = (bool) $st->fetchColumn();
        } catch (Throwable $e) {
            return $cache[$k] = false;
        }
    }
}

if (!function_exists('csf_column_exists')) {
    function csf_column_exists(PDO $pdo, string $table, string $column): bool
    {
        static $cache = [];
        $k = csf_db_key($pdo, 'col_' . $table . '.' . $column);
        if (isset($cache[$k])) {
            return $cache[$k];
        }
        try {
            $st = $pdo->prepare(
                "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1"
            );
            $st->execute([$table, $column]);
            return $cache[$k] = (bool) $st->fetchColumn();
        } catch (Throwable $e) {
            return $cache[$k] = false;
        }
    }
}

if (!function_exists('csf_classes_group_map')) {
    function csf_classes_group_map(PDO $pdo): array
    {
        static $cache = [];
        $k = csf_db_key($pdo, 'cls_grp_map');
        if (isset($cache[$k])) {
            return $cache[$k];
        }
        $map = [];
        try {
            $has_medium = csf_column_exists($pdo, 'academic_classes', 'medium_id');
            $sql = $has_medium
                ? "SELECT id, COALESCE(medium_id, 0) AS medium_id, COALESCE(has_group, 0) AS has_group FROM academic_classes WHERE status = 'Active'"
                : "SELECT id, 0 AS medium_id, COALESCE(has_group, 0) AS has_group FROM academic_classes WHERE status = 'Active'";
            foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $cid = (int) $c['id'];
                $map[$cid] = [
                    'has_group' => ((int) $c['has_group'] === 1),
                    'medium_id' => (int) $c['medium_id'],
                    'groups'    => [],
                ];
            }
            if (csf_table_exists($pdo, 'academic_groups')) {
                $gq = $pdo->query(
                    "SELECT id, class_id, group_name FROM academic_groups WHERE status = 'Active' ORDER BY group_name ASC, id ASC"
                );
                foreach ($gq->fetchAll(PDO::FETCH_ASSOC) as $g) {
                    $cid = (int) $g['class_id'];
                    if (isset($map[$cid]) && $map[$cid]['has_group']) {
                        $map[$cid]['groups'][(int) $g['id']] = (string) $g['group_name'];
                    }
                }
            }
        } catch (Throwable $e) {
            $map = [];
        }
        return $cache[$k] = $map;
    }
}

if (!function_exists('csf_class_has_group')) {
    function csf_class_has_group(PDO $pdo, int $class_id): bool
    {
        if ($class_id <= 0) {
            return false;
        }
        $map = csf_classes_group_map($pdo);
        return !empty($map[$class_id]['has_group']) && !empty($map[$class_id]['groups']);
    }
}

if (!function_exists('csf_eligible_subject_types')) {
    /**
     * Context-aware Subject Type options:
     * - for_modal=true: Add/Edit form; excludes 'Optional' when selected class(es) have has_group=0.
     * - for_modal=false: List filter bar; returns ONLY distinct subject_type values present in DB
     *   for the selected filters, and NEVER offers 'Optional' when class has_group=0.
     */
    function csf_eligible_subject_types(PDO $pdo, array $filters = []): array
    {
        $canonical = ['Compulsory', 'Optional', 'Continuous Assessment'];
        $for_modal = !empty($filters['for_modal']);
        $class_id  = (int) ($filters['class_id'] ?? 0);
        $class_ids = array_values(array_unique(array_filter(array_map('intval', (array) ($filters['class_ids'] ?? [])))));

        if ($for_modal) {
            if ($class_id > 0) {
                $allow_opt = csf_class_has_group($pdo, $class_id);
            } elseif ($class_ids) {
                $allow_opt = false;
                foreach ($class_ids as $cid) {
                    if (csf_class_has_group($pdo, $cid)) {
                        $allow_opt = true;
                        break;
                    }
                }
            } else {
                $allow_opt = true;
            }
            return $allow_opt ? $canonical : ['Compulsory', 'Continuous Assessment'];
        }

        if (!csf_table_exists($pdo, 'academic_subjects')) {
            return [];
        }

        $where  = [];
        $params = [];
        if ($class_id > 0) {
            $where[]  = 's.class_id = ?';
            $params[] = $class_id;
        }
        $group_name = trim((string) ($filters['group_name'] ?? ''));
        $group_id   = (int) ($filters['group_id'] ?? 0);
        if ($group_name === 'None' || $group_id === -1) {
            $where[] = 's.group_id IS NULL';
        } elseif ($group_name !== '' && $group_name !== 'All') {
            $where[]  = 'g.group_name = ?';
            $params[] = $group_name;
        } elseif ($group_id > 0) {
            $where[]  = '(s.group_id = ? OR s.group_id IS NULL)';
            $params[] = $group_id;
        }
        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '' && $status !== 'All') {
            $where[]  = 's.status = ?';
            $params[] = $status;
        }

        $sql = "SELECT DISTINCT s.subject_type
                FROM academic_subjects s
                LEFT JOIN academic_groups g ON g.id = s.group_id"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
        try {
            $st = $pdo->prepare($sql);
            $st->execute($params);
            $found = array_values(array_filter(array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN))));
        } catch (Throwable $e) {
            return $canonical;
        }

        if ($class_id > 0 && !csf_class_has_group($pdo, $class_id)) {
            $found = array_values(array_filter($found, fn($t) => $t !== 'Optional'));
        }

        $ordered = [];
        foreach ($canonical as $t) {
            if (in_array($t, $found, true)) {
                $ordered[] = $t;
            }
        }
        foreach ($found as $t) {
            if (!in_array($t, $ordered, true)) {
                $ordered[] = $t;
            }
        }
        return $ordered;
    }
}

if (!function_exists('csf_hr_role_types')) {
    function csf_hr_role_types(): array
    {
        return ['Teachers', 'Staffs', 'Board Of Directors', 'Academic Committee'];
    }
}

if (!function_exists('csf_hr_scope_maps')) {
    function csf_hr_scope_maps(PDO $pdo): array
    {
        static $cache = [];
        $bid = function_exists('branch_current_id') ? branch_current_id() : null;
        $k = csf_db_key($pdo, 'hr_maps_' . ($bid === null ? 'all' : $bid));
        if (isset($cache[$k])) {
            return $cache[$k];
        }

        $out = [
            'desig_types'            => [], // [desig_id => role_type]
            'employee_types_by_role' => [], // [role_type => [id => true]]
            'shifts_by_role'         => [], // [role_type => [id => true]]
            'grades_by_role'         => [], // [role_type => [id => true]]
            'employees'              => [], // [[id, type, shift_id, designation_id], ...]
        ];

        try {
            require_once __DIR__ . '/branch_scope.php';
            if (csf_table_exists($pdo, 'designations')) {
                $dw = ["status = 'Active'"];
                $dp = [];
                if ($bid !== null && csf_column_exists($pdo, 'designations', 'branch_id')) {
                    $dw[] = '(branch_id = ? OR branch_id IS NULL)';
                    $dp[] = $bid;
                }
                $ds = $pdo->prepare('SELECT id, type FROM designations WHERE ' . implode(' AND ', $dw));
                $ds->execute($dp);
                foreach ($ds->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $out['desig_types'][(int) $r['id']] = (string) $r['type'];
                }
            }

            if (csf_table_exists($pdo, 'employees')) {
                $ew = ['is_current = 1'];
                $ep = [];
                if (function_exists('branch_apply_filter') && csf_column_exists($pdo, 'employees', 'branch_id')) {
                    branch_apply_filter($ew, $ep, 'branch_id');
                }
                $es = $pdo->prepare(
                    'SELECT id, type, employee_type_id, designation_id, shift_id, grade_id, status FROM employees WHERE ' . implode(' AND ', $ew)
                );
                $es->execute($ep);
                foreach ($es->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $rt = (string) $r['type'];
                    if (!empty($r['employee_type_id'])) {
                        $out['employee_types_by_role'][$rt][(int) $r['employee_type_id']] = true;
                    }
                    if (!empty($r['shift_id'])) {
                        $out['shifts_by_role'][$rt][(int) $r['shift_id']] = true;
                    }
                    if (!empty($r['grade_id'])) {
                        $out['grades_by_role'][$rt][(int) $r['grade_id']] = true;
                    }
                    if (($r['status'] ?? 'Active') === 'Active') {
                        $out['employees'][] = [
                            (int) $r['id'],
                            $rt,
                            (int) ($r['shift_id'] ?? 0),
                            (int) ($r['designation_id'] ?? 0),
                        ];
                    }
                }
            }
        } catch (Throwable $e) {
            // টেবিল না থাকলে খালি ম্যাপ
        }

        return $cache[$k] = $out;
    }
}

if (!function_exists('csf_hr_options_for_role')) {
    /**
     * Returns HR dropdown lists narrowed by $role_type (if non-empty and not 'All'/'ALL'),
     * plus role-type lookup maps for data-role-types attributes.
     */
    function csf_hr_options_for_role(PDO $pdo, string $role_type = ''): array
    {
        $role_type = trim($role_type);
        $valid_role = in_array($role_type, csf_hr_role_types(), true) ? $role_type : '';
        $maps = csf_hr_scope_maps($pdo);
        $bid  = function_exists('branch_current_id') ? branch_current_id() : null;

        $designations = [];
        $employee_types = [];
        $shifts = [];
        $grades = [];

        $invert = function (array $by_role): array {
            $res = [];
            foreach ($by_role as $rt => $idMap) {
                foreach (array_keys($idMap) as $id) {
                    $res[(int) $id][] = $rt;
                }
            }
            return $res;
        };
        $et_roles = $invert($maps['employee_types_by_role']);
        $sh_roles = $invert($maps['shifts_by_role']);
        $gr_roles = $invert($maps['grades_by_role']);

        try {
            if (csf_table_exists($pdo, 'designations')) {
                $dw = ["status = 'Active'"];
                $dp = [];
                if ($bid !== null && csf_column_exists($pdo, 'designations', 'branch_id')) {
                    $dw[] = '(branch_id = ? OR branch_id IS NULL)';
                    $dp[] = $bid;
                }
                if ($valid_role !== '') {
                    $dw[] = 'type = ?';
                    $dp[] = $valid_role;
                }
                $st = $pdo->prepare('SELECT id, title, type FROM designations WHERE ' . implode(' AND ', $dw) . ' ORDER BY title ASC');
                $st->execute($dp);
                $designations = $st->fetchAll(PDO::FETCH_ASSOC);
            }

            if (csf_table_exists($pdo, 'employee_types')) {
                $rows = $pdo->query("SELECT id, name FROM employee_types WHERE status = 'Active' ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $r) {
                    $id = (int) $r['id'];
                    $r['role_types'] = $et_roles[$id] ?? [];
                    if ($valid_role === '' || !empty($maps['employee_types_by_role'][$valid_role][$id])) {
                        $employee_types[] = $r;
                    }
                }
            }

            if (csf_table_exists($pdo, 'employee_shifts')) {
                $rows = $pdo->query("SELECT * FROM employee_shifts WHERE status = 'Active' ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $r) {
                    $id = (int) $r['id'];
                    $r['role_types'] = $sh_roles[$id] ?? [];
                    if ($valid_role === '' || !empty($maps['shifts_by_role'][$valid_role][$id])) {
                        $shifts[] = $r;
                    }
                }
            }

            if (csf_table_exists($pdo, 'employee_grades')) {
                $rows = $pdo->query("SELECT id, grade_name FROM employee_grades WHERE status = 'Active' ORDER BY grade_name ASC")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $r) {
                    $id = (int) $r['id'];
                    $r['role_types'] = $gr_roles[$id] ?? [];
                    if ($valid_role === '' || !empty($maps['grades_by_role'][$valid_role][$id])) {
                        $grades[] = $r;
                    }
                }
            }
        } catch (Throwable $e) {
            // ignore missing tables
        }

        return [
            'role_type'      => $valid_role,
            'designations'   => $designations,
            'employee_types' => $employee_types,
            'shifts'         => $shifts,
            'grades'         => $grades,
            'maps'           => $maps,
        ];
    }
}

if (!function_exists('csf_scope_data')) {
    function csf_scope_data(PDO $pdo): array
    {
        static $cache = [];
        $bid = function_exists('branch_current_id') ? branch_current_id() : null;
        $k = csf_db_key($pdo, 'scope_' . ($bid === null ? 'all' : $bid));
        if (isset($cache[$k])) {
            return $cache[$k];
        }

        require_once __DIR__ . '/branch_scope.php';
        $data = [
            'classes'  => [],
            'shifts'   => [],
            'groups'   => [],
            'sections' => [],
            'subjects' => [],
            'terms'    => [],
            'parts'    => [],
            'assigns'  => [],
        ];

        try {
            $cls_map = csf_classes_group_map($pdo);
            foreach ($cls_map as $cid => $info) {
                $data['classes'][] = [(int) $cid, (int) $info['medium_id'], $info['has_group'] ? 1 : 0];
                foreach ($info['groups'] as $gid => $gname) {
                    $data['groups'][] = [(int) $gid, (int) $cid, (string) $gname];
                }
            }

            if (csf_table_exists($pdo, 'academic_shifts')) {
                $sw = ["status = 'Active'"];
                $sp = [];
                $sh_has_br = csf_column_exists($pdo, 'academic_shifts', 'branch_id');
                $sh_has_md = csf_column_exists($pdo, 'academic_shifts', 'medium_id');
                if ($sh_has_br && function_exists('branch_apply_filter')) {
                    branch_apply_filter($sw, $sp, 'branch_id');
                }
                $sh_sql = 'SELECT id, '
                    . ($sh_has_md ? 'COALESCE(medium_id, 0)' : '0') . ', '
                    . ($sh_has_br ? 'COALESCE(branch_id, 0)' : '0')
                    . ' FROM academic_shifts WHERE ' . implode(' AND ', $sw);
                $sh_st = $pdo->prepare($sh_sql);
                $sh_st->execute($sp);
                foreach ($sh_st->fetchAll(PDO::FETCH_NUM) as $r) {
                    $data['shifts'][] = [(int) $r[0], (int) $r[1], (int) $r[2]];
                }
            }

            if (csf_table_exists($pdo, 'academic_sections')) {
                $cw = ["status = 'Active'"];
                $cp = [];
                $sec_has_br = csf_column_exists($pdo, 'academic_sections', 'branch_id');
                if ($sec_has_br && function_exists('branch_apply_filter')) {
                    branch_apply_filter($cw, $cp, 'branch_id');
                }
                $sec_sql = 'SELECT id, class_id, COALESCE(shift_id, 0), '
                    . ($sec_has_br ? 'COALESCE(branch_id, 0)' : '0')
                    . ' FROM academic_sections WHERE ' . implode(' AND ', $cw);
                $sec_st = $pdo->prepare($sec_sql);
                $sec_st->execute($cp);
                foreach ($sec_st->fetchAll(PDO::FETCH_NUM) as $r) {
                    $data['sections'][] = [(int) $r[0], (int) $r[1], (int) $r[2], (int) $r[3]];
                }
            }

            if (csf_table_exists($pdo, 'academic_subjects')) {
                $sb_st = $pdo->query(
                    "SELECT id, COALESCE(class_id, 0), COALESCE(group_id, 0), COALESCE(subject_type, 'Compulsory')
                     FROM academic_subjects WHERE status = 'Active' ORDER BY sort_order ASC, id ASC"
                );
                foreach ($sb_st->fetchAll(PDO::FETCH_NUM) as $r) {
                    $data['subjects'][] = [(int) $r[0], (int) $r[1], (int) $r[2], (string) $r[3]];
                }
            }

            if (csf_table_exists($pdo, 'exam_terms')) {
                foreach ($pdo->query("SELECT id, session_id FROM exam_terms WHERE status = 'Active'")->fetchAll(PDO::FETCH_NUM) as $r) {
                    $data['terms'][] = [(int) $r[0], (int) $r[1]];
                }
            }

            if (csf_table_exists($pdo, 'exam_parts')) {
                foreach ($pdo->query("SELECT id, session_id FROM exam_parts WHERE status = 'Active'")->fetchAll(PDO::FETCH_NUM) as $r) {
                    $data['parts'][] = [(int) $r[0], (int) $r[1]];
                }
            }

            if (csf_table_exists($pdo, 'exam_assign_subjects')) {
                foreach ($pdo->query("SELECT DISTINCT class_id, term_id, part_id, subject_id FROM exam_assign_subjects WHERE status = 'Active'")->fetchAll(PDO::FETCH_NUM) as $r) {
                    $data['assigns'][] = [(int) $r[0], (int) $r[1], (int) $r[2], (int) $r[3]];
                }
            }
        } catch (Throwable $e) {
            // নতুন ইনস্টলেশন বা টেবিল অনুপস্থিত হলে স্কিপ
        }

        return $cache[$k] = $data;
    }
}

if (!function_exists('csf_filter_js')) {
    function csf_filter_js(PDO $pdo): string
    {
        static $printed = false;
        if ($printed) {
            return '';
        }
        $data = csf_scope_data($pdo);
        $hr   = csf_hr_scope_maps($pdo);
        if (!$data['sections'] && !$data['classes'] && !$hr['desig_types'] && !$hr['employees']) {
            return '';
        }
        $printed = true;
        $json_flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP;
        $data_json = json_encode($data, $json_flags);
        $hr_json   = json_encode([
            'desig' => $hr['desig_types'],
            'etype' => array_map('array_keys', $hr['employee_types_by_role']),
            'shift' => array_map('array_keys', $hr['shifts_by_role']),
            'grade' => array_map('array_keys', $hr['grades_by_role']),
        ], $json_flags);

        return <<<HTML
<script id="csf-script">
(function () {
    if (window.__csfInit) { return; }
    window.__csfInit = true;

    var D = {$data_json};
    var HR = {$hr_json};

    var CLS_MAP = {};
    (D.classes || []).forEach(function (c) { CLS_MAP[c[0]] = { medium: c[1], hasGroup: !!c[2], groups: {} }; });
    (D.groups || []).forEach(function (g) { if (CLS_MAP[g[1]]) { CLS_MAP[g[1]].groups[g[0]] = g[2]; } });
    var SH_MAP = {};
    (D.shifts || []).forEach(function (s) { SH_MAP[s[0]] = { medium: s[1], branch: s[2] }; });
    var SUB_MAP = {};
    (D.subjects || []).forEach(function (s) { SUB_MAP[s[0]] = { cls: s[1], grp: s[2], type: s[3] }; });

    function isId(v) { return /^[0-9]+$/.test(String(v)) && Number(v) > 0; }
    function isPlaceholderVal(v) {
        var s = String(v == null ? '' : v);
        return s === '' || s === '0' || /^all$/i.test(s) || s === 'None';
    }
    function notifySS(sel) {
        try { sel.dispatchEvent(new CustomEvent('ss:refresh', { bubbles: true })); } catch (e) {}
    }
    function shouldAutoSelectSingle(sel) {
        if (!sel || sel.multiple || sel.disabled || sel.dataset.autoSelect === 'off') { return false; }
        if (sel.required || sel.dataset.autoSelect === 'on') { return true; }
        var ph = sel.options && sel.options[0] ? String(sel.options[0].textContent || '').trim() : '';
        if (/(all|সব|সকল|any|none|combined|কোনো)/i.test(ph)) { return false; }
        return /(select|সিলেক্ট|বেছে নিন|choose)/i.test(ph);
    }

    function findFieldWrapper(sel) {
        if (!sel || sel.closest('th, td')) { return null; }
        var row = sel.closest('.row');
        if (row && row.parentElement && row.parentElement.closest('.row')) {
            var outerCol = row.parentElement.closest('[class*="col-"]');
            if (outerCol && outerCol.querySelectorAll('select').length === 1) { return outerCol; }
            if (row.querySelectorAll('select').length === 1) { return row; }
        }
        var col = sel.closest('[class*="col-"]');
        if (col && col.parentElement && col.parentElement.classList.contains('row')) {
            var cols = Array.prototype.filter.call(col.parentElement.children, function (ch) {
                return /\bcol(-|$)/.test(ch.className);
            });
            if (cols.length > 2 || (cols.length === 2 && !cols[0].matches('label'))) {
                return col;
            }
        }
        if (row && row.querySelectorAll('select').length === 1) { return row; }
        return col;
    }

    function classHasGroup(cid) {
        var c = CLS_MAP[cid];
        return !!(c && c.hasGroup && Object.keys(c.groups).length > 0);
    }

    // ---- ফর্ম ও প্রিফিক্স অনুযায়ী সিলেক্ট জোড়া খোঁজা ----
    var forms = [];
    var groups = {};
    var hrGroups = {};
    var allApplyFns = [];
    var selectToApply = new WeakMap();

    document.querySelectorAll('select[name]').forEach(function (el) {
        if (el.multiple) { return; }
        var form = el.form;
        if (form && form.hasAttribute('data-no-class-scope')) { return; }
        var fi = form ? forms.indexOf(form) : -2;
        if (form && fi === -1) { forms.push(form); fi = forms.length - 1; }

        var m = el.name.match(/^(.*?)(branch|session|medium|shift|class|group|section|subject|term|part|student)(?:_id)?$/);
        if (m) {
            var key = fi + '|' + m[1];
            (groups[key] = groups[key] || { _form: form, _prefix: m[1] })[m[2]] = el;
        }

        // HR fields
        var nm = el.name;
        var hkey = String(fi);
        if (nm === 'f_role_type' || nm === 'role_type' || (nm === 'f_type' && form && form.querySelector('select[name="f_desig"], select[name="f_shift"], select[name="designation_id"], select[name="f_emp"]'))) {
            (hrGroups[hkey] = hrGroups[hkey] || {}).role = el;
        } else if (nm === 'f_desig' || nm === 'designation_id') {
            (hrGroups[hkey] = hrGroups[hkey] || {}).desig = el;
        } else if (nm === 'f_etype' || nm === 'employee_type_id') {
            (hrGroups[hkey] = hrGroups[hkey] || {}).etype = el;
        } else if (nm === 'f_grade' || nm === 'grade_id') {
            (hrGroups[hkey] = hrGroups[hkey] || {}).grade = el;
        } else if (nm === 'f_emp' || nm === 'employee_id') {
            if (el.tagName === 'SELECT') { (hrGroups[hkey] = hrGroups[hkey] || {}).emp = el; }
        } else if (nm === 'f_shift' || nm === 'shift_id') {
            (hrGroups[hkey] = hrGroups[hkey] || {}).shift = el;
        }
    });

    // একই ফর্মে unprefixed session/branch/medium/student থাকলে তা f_ গ্রুপের সাথেও শেয়ার করা
    Object.keys(groups).forEach(function (k) {
        var g = groups[k];
        if (g._prefix && g._form) {
            var base = groups[forms.indexOf(g._form) + '|'];
            if (base) {
                ['branch', 'session', 'medium', 'student'].forEach(function (p) {
                    if (!g[p] && base[p]) { g[p] = base[p]; }
                });
            }
        }
    });

    Object.keys(groups).forEach(function (k) {
        var g = groups[k];
        if (!(g['class'] || g.session || g.medium || g.term)) { return; }
        if (g['class'] || g.shift || g.section || g.group || g.subject || g.term || g.part || g.student) {
            wireAcademic(g);
        }
    });

    Object.keys(hrGroups).forEach(function (k) {
        var hg = hrGroups[k];
        if (hg.role && (hg.desig || hg.etype || hg.shift || hg.grade || hg.emp)) {
            wireHR(hg);
        }
    });

    // Capture-phase listener: inline onchange="this.form.submit()" চলার আগেই চাইল্ড ফিল্টার আপডেট/রিসেট করে
    document.addEventListener('change', function (e) {
        var t = e && e.target;
        if (!t) { return; }
        var fns = selectToApply.get(t);
        if (fns) {
            fns.forEach(function (fn) { fn(); });
        }
    }, true);

    function registerTrigger(sel, fn) {
        if (!sel) { return; }
        var arr = selectToApply.get(sel);
        if (!arr) { arr = []; selectToApply.set(sel, arr); }
        if (arr.indexOf(fn) === -1) { arr.push(fn); }
    }

    function wireAcademic(g) {
        var busy = false;
        var stash = {};

        function remember(sel, resetIfEmpty) {
            var sk = sel.name + '|' + (sel.id || '');
            var st = stash[sk] = stash[sk] || { order: [], opts: {}, initCount: sel.options.length };
            if (resetIfEmpty && sel.options.length <= 1 && st.order.length > 1) {
                st.order = [];
                st.opts = {};
            }
            Array.prototype.forEach.call(sel.options, function (o) {
                if (!(o.value in st.opts)) { st.order.push(o.value); }
                st.opts[o.value] = o;
            });
            return st;
        }

        function rebuild(sel, allowFn) {
            if (!sel) { return false; }
            var st = remember(sel, false);
            var cur = sel.value;
            var keep = [];
            st.order.forEach(function (v) {
                var o = st.opts[v];
                if (!o) { return; }
                if (isPlaceholderVal(v) || allowFn === null || allowFn(v, o)) {
                    keep.push(o);
                }
            });
            var same = keep.length === sel.options.length && keep.every(function (o, i) { return sel.options[i] === o; });
            if (!same) {
                var wasDisabled = sel.disabled;
                sel.innerHTML = '';
                keep.forEach(function (o) { sel.appendChild(o); });
                sel.disabled = wasDisabled;
            }
            var stillThere = keep.some(function (o) { return o.value === cur; });
            var changed = false;
            if (stillThere && !isPlaceholderVal(cur)) {
                sel.value = cur;
            } else {
                var validIds = keep.filter(function (o) { return !isPlaceholderVal(o.value) && !o.disabled && !o.hidden; });
                if (validIds.length === 1 && shouldAutoSelectSingle(sel)) {
                    sel.value = validIds[0].value;
                    changed = (sel.value !== cur);
                } else if (stillThere) {
                    sel.value = cur;
                } else if (sel.options.length) {
                    sel.selectedIndex = 0;
                    changed = (sel.value !== cur);
                }
            }
            if (!same || changed) { notifySS(sel); }
            return changed;
        }

        function apply() {
            if (busy) { return; }
            busy = true;
            try {
                var bid    = g.branch && isId(g.branch.value) ? Number(g.branch.value) : 0;
                var sessId = g.session && isId(g.session.value) ? Number(g.session.value) : 0;
                var mid    = g.medium && isId(g.medium.value) ? Number(g.medium.value) : 0;

                if (g['class'] && mid > 0) {
                    rebuild(g['class'], function (v) {
                        if (!isId(v)) { return true; }
                        var ci = CLS_MAP[Number(v)];
                        return !ci || !ci.medium || ci.medium === mid;
                    });
                } else if (g['class'] && g.medium) {
                    rebuild(g['class'], null);
                }

                var cid = g['class'] && isId(g['class'].value) ? Number(g['class'].value) : 0;

                // Shift
                if (g.shift) {
                    var allowShift = null;
                    if (cid || bid || mid) {
                        var shSet = {}, anySecShift = false;
                        if (cid || bid) {
                            (D.sections || []).forEach(function (r) {
                                if ((!cid || r[1] === cid) && (!bid || !r[3] || r[3] === bid) && r[2] > 0) {
                                    anySecShift = true; shSet[r[2]] = true;
                                }
                            });
                        }
                        if (anySecShift || mid > 0) {
                            allowShift = function (v) {
                                if (!isId(v)) { return true; }
                                var n = Number(v);
                                if (anySecShift && !shSet[n]) { return false; }
                                if (mid > 0 && SH_MAP[n] && SH_MAP[n].medium && SH_MAP[n].medium !== mid) { return false; }
                                return true;
                            };
                        }
                    }
                    rebuild(g.shift, allowShift);
                }
                var sid = g.shift && isId(g.shift.value) ? Number(g.shift.value) : 0;

                // Group (শুধু class has_group = 1 হলেই দেখাবে ও অপশন রাখবে)
                if (g.group) {
                    var wrap = findFieldWrapper(g.group);
                    var hasGrp = cid > 0 ? classHasGroup(cid) : null;
                    var isNameGroup = Array.prototype.some.call(g.group.options, function (o) {
                        return !isPlaceholderVal(o.value) && !isId(o.value);
                    }) || (stash[g.group.name + '|' + (g.group.id || '')] && stash[g.group.name + '|' + (g.group.id || '')].order.some(function (v) {
                        return !isPlaceholderVal(v) && !isId(v);
                    }));

                    if (cid > 0 && !hasGrp) {
                        rebuild(g.group, function () { return false; });
                        if (g.group.options.length) { g.group.selectedIndex = 0; }
                        if (wrap) {
                            wrap.style.display = 'none';
                            wrap.dataset.csfHid = '1';
                            g.group.disabled = true;
                            g.group.dataset.csfDis = '1';
                        }
                        notifySS(g.group);
                    } else {
                        var allowGrp = null;
                        if (cid > 0 && hasGrp) {
                            var allowedGids = CLS_MAP[cid].groups;
                            var allowedGnames = {};
                            Object.keys(allowedGids).forEach(function (k) { allowedGnames[allowedGids[k]] = true; });
                            allowGrp = function (v) {
                                return isNameGroup ? !!allowedGnames[v] : !!allowedGids[Number(v)];
                            };
                        } else if (mid > 0) {
                            var medGids = {}, medGnames = {};
                            (D.groups || []).forEach(function (gr) {
                                var ci = CLS_MAP[gr[1]];
                                if (!ci || !ci.medium || ci.medium === mid) {
                                    medGids[gr[0]] = true; medGnames[gr[2]] = true;
                                }
                            });
                            allowGrp = function (v) {
                                return isNameGroup ? !!medGnames[v] : !!medGids[Number(v)];
                            };
                        }
                        rebuild(g.group, allowGrp);
                        if (wrap && wrap.dataset.csfHid === '1') {
                            var nonEmpty = Array.prototype.some.call(g.group.options, function (o) { return !isPlaceholderVal(o.value); });
                            if (cid === 0 || nonEmpty) {
                                wrap.style.display = '';
                                delete wrap.dataset.csfHid;
                                if (g.group.dataset.csfDis === '1') {
                                    g.group.disabled = false;
                                    delete g.group.dataset.csfDis;
                                }
                            }
                        }
                    }
                }
                var gid = g.group && isId(g.group.value) ? Number(g.group.value) : 0;

                // Section
                if (g.section) {
                    var allowSec = null;
                    if (cid || sid || bid) {
                        var secSet = {}, anySec = false;
                        (D.sections || []).forEach(function (r) {
                            if ((!cid || r[1] === cid) && (!sid || r[2] === sid) && (!bid || !r[3] || r[3] === bid)) {
                                anySec = true; secSet[r[0]] = true;
                            }
                        });
                        if (cid || sid || anySec) {
                            allowSec = function (v) { return !!secSet[Number(v)]; };
                        }
                    }
                    rebuild(g.section, allowSec);
                }
                var secId = g.section && isId(g.section.value) ? Number(g.section.value) : 0;

                // Session -> Term & Part
                if (g.term && sessId > 0) {
                    var tSet = {}, hasTerm = false;
                    (D.terms || []).forEach(function (t) {
                        if (t[1] === sessId) { hasTerm = true; tSet[t[0]] = true; }
                    });
                    if (hasTerm) {
                        rebuild(g.term, function (v) { return !!tSet[Number(v)]; });
                    }
                }
                var tid = g.term && isId(g.term.value) ? Number(g.term.value) : 0;

                if (g.part) {
                    var allowPart = null;
                    var pSet = {}, hasPart = false;
                    if (sessId > 0) {
                        (D.parts || []).forEach(function (p) {
                            if (p[1] === sessId) { hasPart = true; pSet[p[0]] = true; }
                        });
                    }
                    var aPartSet = {}, hasAssignPart = false;
                    if (g.part.dataset.assignedOnly === '1' && cid > 0 && tid > 0) {
                        (D.assigns || []).forEach(function (a) {
                            if (a[0] === cid && a[1] === tid) { hasAssignPart = true; aPartSet[a[2]] = true; }
                        });
                    }
                    if (hasPart || hasAssignPart) {
                        allowPart = function (v) {
                            var n = Number(v);
                            if (hasPart && !pSet[n]) { return false; }
                            if (hasAssignPart && !aPartSet[n]) { return false; }
                            return true;
                        };
                    }
                    rebuild(g.part, allowPart);
                }
                var pid = g.part && isId(g.part.value) ? Number(g.part.value) : 0;

                // Subject (Class + Group [+ Assigned Term/Part])
                if (g.subject) {
                    var allowSub = null;
                    if (cid > 0) {
                        var hasNumericSub = Array.prototype.some.call(g.subject.options, function (o) { return isId(o.value); });
                        if (hasNumericSub) {
                            var aSubSet = {}, hasAssignSub = false;
                            if (g.subject.dataset.assignedOnly === '1' && tid > 0) {
                                (D.assigns || []).forEach(function (a) {
                                    if (a[0] === cid && a[1] === tid && (!pid || a[2] === pid)) {
                                        hasAssignSub = true; aSubSet[a[3]] = true;
                                    }
                                });
                            }
                            allowSub = function (v, o) {
                                var n = Number(v);
                                var sb = SUB_MAP[n];
                                if (sb) {
                                    if (sb.cls !== cid) { return false; }
                                    if (gid > 0 && sb.grp > 0 && sb.grp !== gid) { return false; }
                                } else if (o.dataset.class && Number(o.dataset.class) !== cid) {
                                    return false;
                                }
                                if (hasAssignSub && !aSubSet[n]) { return false; }
                                return true;
                            };
                        }
                    }
                    rebuild(g.subject, allowSub);
                }

                // Student (data-class / data-session / data-shift / data-section / data-group)
                if (g.student && g.student.tagName === 'SELECT') {
                    var hasStuMeta = Array.prototype.some.call(g.student.options, function (o) {
                        return o.dataset && (o.dataset['class'] || o.dataset.session || o.dataset.shift || o.dataset.section || o.dataset.group);
                    });
                    if (hasStuMeta) {
                        rebuild(g.student, function (v, o) {
                            var ds = o.dataset;
                            if (sessId > 0 && ds.session && Number(ds.session) !== sessId) { return false; }
                            if (cid > 0 && ds['class'] && Number(ds['class']) !== cid) { return false; }
                            if (sid > 0 && ds.shift && Number(ds.shift) !== sid) { return false; }
                            if (secId > 0 && ds.section && Number(ds.section) !== secId) { return false; }
                            if (gid > 0 && ds.group && Number(ds.group) > 0 && Number(ds.group) !== gid) { return false; }
                            return true;
                        });
                    }
                }
            } finally { busy = false; }
        }

        ['branch', 'session', 'medium', 'class', 'shift', 'group', 'section', 'term', 'part'].forEach(function (k) {
            if (g[k]) {
                registerTrigger(g[k], apply);
                g[k].addEventListener('change', apply);
            }
        });

        var pending = false;
        var mo = new MutationObserver(function (ms) {
            if (busy || pending) { return; }
            ms.forEach(function (m) {
                if (m.type === 'childList' && m.target && m.target.tagName === 'SELECT') {
                    remember(m.target, true);
                }
            });
            pending = true;
            setTimeout(function () { pending = false; apply(); }, 0);
        });
        [g['class'], g.shift, g.group, g.section, g.subject, g.term, g.part, g.student].forEach(function (sel) {
            if (sel) { mo.observe(sel, { childList: true }); }
        });

        allApplyFns.push(apply);
        apply();
    }

    function wireHR(hg) {
        var busy = false;
        var stash = {};

        function remember(sel) {
            var sk = sel.name + '|' + (sel.id || '');
            var st = stash[sk] = stash[sk] || { order: [], opts: {} };
            Array.prototype.forEach.call(sel.options, function (o) {
                if (!(o.value in st.opts)) { st.order.push(o.value); }
                st.opts[o.value] = o;
            });
            return st;
        }

        function rebuildHR(sel, allowFn) {
            if (!sel) { return; }
            var st = remember(sel);
            var cur = sel.value;
            var keep = [];
            st.order.forEach(function (v) {
                var o = st.opts[v];
                if (!o) { return; }
                if (isPlaceholderVal(v) || allowFn === null || allowFn(v, o)) {
                    keep.push(o);
                }
            });
            var same = keep.length === sel.options.length && keep.every(function (o, i) { return sel.options[i] === o; });
            if (!same) {
                var wasDisabled = sel.disabled;
                sel.innerHTML = '';
                keep.forEach(function (o) { sel.appendChild(o); });
                sel.disabled = wasDisabled;
            }
            var stillThere = keep.some(function (o) { return o.value === cur; });
            var changed = false;
            if (stillThere) {
                sel.value = cur;
            } else if (sel.options.length) {
                sel.selectedIndex = 0;
                changed = (sel.value !== cur);
            }
            if (!same || changed) { notifySS(sel); }
        }

        function applyHR() {
            if (busy) { return; }
            busy = true;
            try {
                var rv = hg.role ? String(hg.role.value || '').trim() : '';
                var activeRole = (!rv || /^all$/i.test(rv)) ? '' : rv;

                if (hg.desig) {
                    rebuildHR(hg.desig, !activeRole ? null : function (v, o) {
                        var rt = o.dataset.roleType || HR.desig[Number(v)] || '';
                        return rt === activeRole;
                    });
                }
                if (hg.etype) {
                    var etIds = activeRole && HR.etype[activeRole] ? HR.etype[activeRole] : null;
                    rebuildHR(hg.etype, !activeRole ? null : function (v, o) {
                        if (o.dataset.roleTypes !== undefined) {
                            return o.dataset.roleTypes.split(',').indexOf(activeRole) !== -1;
                        }
                        return etIds ? etIds.indexOf(Number(v)) !== -1 : false;
                    });
                }
                if (hg.shift) {
                    var shIds = activeRole && HR.shift[activeRole] ? HR.shift[activeRole] : null;
                    rebuildHR(hg.shift, !activeRole ? null : function (v, o) {
                        if (o.dataset.roleTypes !== undefined) {
                            return o.dataset.roleTypes.split(',').indexOf(activeRole) !== -1;
                        }
                        return shIds ? shIds.indexOf(Number(v)) !== -1 : false;
                    });
                }
                if (hg.grade) {
                    var grIds = activeRole && HR.grade[activeRole] ? HR.grade[activeRole] : null;
                    rebuildHR(hg.grade, !activeRole ? null : function (v, o) {
                        if (o.dataset.roleTypes !== undefined) {
                            return o.dataset.roleTypes.split(',').indexOf(activeRole) !== -1;
                        }
                        return grIds ? grIds.indexOf(Number(v)) !== -1 : false;
                    });
                }
                if (hg.emp) {
                    var shVal = hg.shift && isId(hg.shift.value) ? Number(hg.shift.value) : 0;
                    var dgVal = hg.desig && isId(hg.desig.value) ? Number(hg.desig.value) : 0;
                    rebuildHR(hg.emp, (!activeRole && !shVal && !dgVal) ? null : function (v, o) {
                        if (activeRole && o.dataset.roleType && o.dataset.roleType !== activeRole) { return false; }
                        if (shVal > 0 && o.dataset.shift && Number(o.dataset.shift) !== shVal) { return false; }
                        if (dgVal > 0 && o.dataset.desig && Number(o.dataset.desig) !== dgVal) { return false; }
                        return true;
                    });
                }
            } finally { busy = false; }
        }

        [hg.role, hg.shift, hg.desig].forEach(function (sel) {
            if (sel) {
                registerTrigger(sel, applyHR);
                sel.addEventListener('change', applyHR);
            }
        });
        applyHR();
    }

    window.csfRefreshAll = function () { allApplyFns.forEach(function (fn) { fn(); }); };
})();
</script>
HTML;
    }
}

if (!function_exists('csf_hr_filter_js')) {
    function csf_hr_filter_js(PDO $pdo): string
    {
        return csf_filter_js($pdo);
    }
}

// admin/index.php বা teacher/index.php থেকে সরাসরি include হলে অটো-আউটপুট
$__csf_caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['file'] ?? '';
$__csf_caller_norm = str_replace('\\', '/', $__csf_caller);
if (isset($pdo) && $pdo instanceof PDO && preg_match('#/(admin|teacher)/index\.php$#', $__csf_caller_norm)) {
    echo csf_filter_js($pdo);
}
