<?php
if (!function_exists('sp_page_enabled')) {
    require_once __DIR__ . '/../config/school_policy.php';
}
$tp_page = $_GET['page'] ?? 'dashboard';
function tp_sb_ok(string $key): bool { return sp_page_enabled($key); }
function tp_sb_any(array $keys): bool {
    foreach ($keys as $k) { if (tp_sb_ok($k)) return true; }
    return false;
}
// লোগো আইকন base64 data URI হিসেবে সরাসরি এমবেড করা — আলাদা ফাইল পাথের উপর
// নির্ভরতা নেই, তাই কখনো broken image দেখাবে না
$tp_brand_icon_data_uri = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyNTYgMjU2Ij48Y2lyY2xlIGN4PSIxMjgiIGN5PSIxMjgiIHI9IjEyMCIgZmlsbD0iIzFlNDA3YyIvPjxwYXRoIGQ9Ik0xMjggNjRsODggNDAtODggNDAtODgtNDB6IiBmaWxsPSIjZmZmIi8+PHBhdGggZD0iTTg0IDEzOHYzNGMwIDEyIDIwIDIyIDQ0IDIyczQ0LTEwIDQ0LTIydi0zNGwtNDQgMjB6IiBmaWxsPSIjZmZmIi8+PC9zdmc+';
?>
<div class="sidebar" id="sidebar">
    <div class="sidebar-brand d-flex align-items-center justify-content-between px-3">
        <div class="d-flex align-items-center gap-2">
            <img src="<?php echo $tp_brand_icon_data_uri; ?>" alt="School ERP" style="width:28px;height:auto;flex-shrink:0;">
            <span class="brand-text fw-bold text-white" style="font-size:15px;line-height:1.1;">School ERP</span>
        </div>
        <i class="fa-solid fa-bars fs-5 sidebar-toggle-btn text-white" id="toggleSidebar" style="cursor: pointer;"></i>
    </div>

    <div class="sidebar-search">
        <input type="text" class="form-control form-control-sm search-input" placeholder="Search for menu items...">
    </div>

    <ul class="sidebar-menu">
        <!-- Dashboard -->
        <li>
            <a href="index.php" class="<?php echo ($tp_page === 'dashboard') ? 'active' : ''; ?>" title="Dashboard">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-house menu-icon"></i>
                    <span class="menu-text">Dashboard</span>
                </span>
            </a>
        </li>

        <?php if (tp_sb_ok('routine_view')): ?>
        <!-- Routine Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#tRoutineSubmenu" aria-expanded="<?php echo $tp_page === 'routine_view' ? 'true' : 'false'; ?>" title="Routine Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-table-cells-large menu-icon"></i>
                    <span class="menu-text">Routine Module</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu <?php echo $tp_page === 'routine_view' ? 'show' : ''; ?>" id="tRoutineSubmenu">
                <li><a href="index.php?page=routine_view" class="<?php echo $tp_page === 'routine_view' ? 'active' : ''; ?>">My Class Routine</a></li>
            </ul>
        </li>
        <?php endif; ?>

        <?php
        $tp_hr_mod_on = sp_module_enabled('hr');
        $tp_pending_leaves = 0;
        if ($tp_hr_mod_on && !empty($_SESSION['teacher_id']) && isset($pdo)) {
            try {
                $pl_st = $pdo->prepare("SELECT COUNT(*) FROM leave_registers WHERE employee_id = ? AND approval_status = 'Pending'");
                $pl_st->execute([(int) $_SESSION['teacher_id']]);
                $tp_pending_leaves = (int) $pl_st->fetchColumn();
            } catch (Throwable $e) {
                $tp_pending_leaves = 0;
            }
        }
        if (tp_sb_any(['hr_view_info', 'hr_update_info']) || ($tp_hr_mod_on && tp_sb_ok('leave_applications'))): ?>
        <!-- Human Resource -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#tHrSubmenu" aria-expanded="<?php echo in_array($tp_page, ['hr_view_info', 'hr_update_info', 'leave_applications'], true) ? 'true' : 'false'; ?>" title="Human Resource">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-user-tie menu-icon"></i>
                    <span class="menu-text">Human Resource</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu <?php echo in_array($tp_page, ['hr_view_info', 'hr_update_info', 'leave_applications'], true) ? 'show' : ''; ?>" id="tHrSubmenu">
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#tHrModuleSubmenu" aria-expanded="true" title="HR Module">
                        <span>HR Module</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested show" id="tHrModuleSubmenu">
                        <?php if (tp_sb_ok('hr_view_info')): ?><li><a href="index.php?page=hr_view_info" class="<?php echo $tp_page === 'hr_view_info' ? 'active' : ''; ?>">View Information</a></li><?php endif; ?>
                        <?php if (tp_sb_ok('hr_update_info')): ?><li><a href="index.php?page=hr_update_info" class="<?php echo $tp_page === 'hr_update_info' ? 'active' : ''; ?>">Update Information</a></li><?php endif; ?>
                        <?php if ($tp_hr_mod_on && tp_sb_ok('leave_applications')): ?>
                        <li>
                            <a href="index.php?page=leave_applications" class="<?php echo $tp_page === 'leave_applications' ? 'active' : ''; ?>">
                                <span>Leave Applications</span>
                                <?php if ($tp_pending_leaves > 0): ?><span class="badge bg-warning text-dark ms-1"><?php echo $tp_pending_leaves; ?></span><?php endif; ?>
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </li>
            </ul>
        </li>
        <?php endif; ?>

        <?php if (tp_sb_any(['result_exam_routine', 'result_marks_entry_subject', 'result_formative_entry', 'result_formative_report', 'teacher_questions'])): ?>
        <!-- Result Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#tResultSubmenu" aria-expanded="<?php echo in_array($tp_page, ['result_exam_routine', 'result_marks_entry_subject', 'result_formative_entry', 'result_formative_report', 'teacher_questions'], true) ? 'true' : 'false'; ?>" title="Result Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-graduation-cap menu-icon"></i>
                    <span class="menu-text">Result Module</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu <?php echo in_array($tp_page, ['result_exam_routine', 'result_marks_entry_subject', 'result_formative_entry', 'result_formative_report', 'teacher_questions'], true) ? 'show' : ''; ?>" id="tResultSubmenu">
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#tExamProcedureSubmenu" aria-expanded="true" title="Exam Procedure">
                        <span>Exam Procedure</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested show" id="tExamProcedureSubmenu">
                        <?php if (tp_sb_ok('result_exam_routine')): ?><li><a href="index.php?page=result_exam_routine" class="<?php echo $tp_page === 'result_exam_routine' ? 'active' : ''; ?>">Exam Routine</a></li><?php endif; ?>
                        <?php if (tp_sb_ok('result_marks_entry_subject')): ?><li><a href="index.php?page=result_marks_entry_blank_sheet" class="<?php echo $tp_page === 'result_marks_entry_blank_sheet' ? 'active' : ''; ?>">Blank Marks Sheet</a></li><?php endif; ?>
                        <?php if (tp_sb_ok('result_marks_entry_subject')): ?><li><a href="index.php?page=result_v2_marks_entry" class="<?php echo $tp_page === 'result_v2_marks_entry' ? 'active' : ''; ?>">Unified Marks Entry</a></li><?php endif; ?>
                        <?php if (tp_sb_ok('result_marks_entry_subject')): ?><li><a href="index.php?page=result_marks_entry_subject" class="<?php echo $tp_page === 'result_marks_entry_subject' ? 'active' : ''; ?>">Marks Entry (Subject)</a></li><?php endif; ?>
                        <?php if (tp_sb_ok('result_formative_entry')): ?><li><a href="index.php?page=result_formative_entry" class="<?php echo $tp_page === 'result_formative_entry' ? 'active' : ''; ?>">Formative / Class Test Entry</a></li><?php endif; ?>
                        <?php if (tp_sb_ok('result_formative_report')): ?><li><a href="index.php?page=result_formative_report" class="<?php echo $tp_page === 'result_formative_report' ? 'active' : ''; ?>">Formative / Class Test Report</a></li><?php endif; ?>
                        <?php if (tp_sb_ok('teacher_questions')): ?><li><a href="index.php?page=teacher_questions" class="<?php echo $tp_page === 'teacher_questions' ? 'active' : ''; ?>">Question Upload</a></li><?php endif; ?>
                    </ul>
                </li>
            </ul>
        </li>
        <?php endif; ?>

        <?php if (tp_sb_any(['homework', 'lesson_plan', 'live_class', 'recorded_class'])): ?>
        <!-- E-Learning Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#tElearningSubmenu" aria-expanded="<?php echo in_array($tp_page, ['homework', 'lesson_plan', 'live_class', 'recorded_class'], true) ? 'true' : 'false'; ?>" title="E-Learning Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-laptop menu-icon"></i>
                    <span class="menu-text">E-Learning Module</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu <?php echo in_array($tp_page, ['homework', 'lesson_plan', 'live_class', 'recorded_class'], true) ? 'show' : ''; ?>" id="tElearningSubmenu">
                <?php if (tp_sb_ok('homework')): ?><li><a href="index.php?page=homework" class="<?php echo $tp_page === 'homework' ? 'active' : ''; ?>">Homework</a></li><?php endif; ?>
                <?php if (tp_sb_ok('lesson_plan')): ?><li><a href="index.php?page=lesson_plan" class="<?php echo $tp_page === 'lesson_plan' ? 'active' : ''; ?>">Lesson Plan</a></li><?php endif; ?>
                <?php if (tp_sb_ok('live_class')): ?><li><a href="index.php?page=live_class" class="<?php echo $tp_page === 'live_class' ? 'active' : ''; ?>">Live Class</a></li><?php endif; ?>
                <?php if (tp_sb_ok('recorded_class')): ?><li><a href="index.php?page=recorded_class" class="<?php echo $tp_page === 'recorded_class' ? 'active' : ''; ?>">Recorded Class</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>
    </ul>
</div>
