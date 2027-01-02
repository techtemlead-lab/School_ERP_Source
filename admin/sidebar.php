<?php
// User Permission ফিচার — Super Admin কোনো user-কে restrict করে থাকলে,
// এখান থেকেই সেই মডিউল sidebar-এ hide হয়ে যায় (আসল ব্লক index.php রাউটারে হয়,
// এটা শুধু cosmetic — restricted user URL সরাসরি টাইপ করলেও access_denied.php দেখবে)
$__perm_tree = require __DIR__ . '/inc/menu_permissions_tree.php';
function sb_mod_ok(PDO $pdo, array $tree, string $modkey): bool
{
    return perm_module_allowed($pdo, perm_flatten_module_keys($tree[$modkey]));
}
function sb_page_ok(PDO $pdo, string $page_key): bool
{
    return sp_page_enabled($page_key) && perm_page_allowed($pdo, $page_key);
}
function sb_any_ok(PDO $pdo, array $page_keys): bool
{
    foreach ($page_keys as $k) {
        if (sb_page_ok($pdo, $k)) {
            return true;
        }
    }
    return false;
}
?>
<div class="sidebar" id="sidebar">
    <div class="sidebar-brand d-flex align-items-center justify-content-between px-3">
        <div class="d-flex align-items-center gap-2">
            <img src="../assets/erp-mark.svg" alt="School ERP" style="width:28px;height:28px;flex-shrink:0;">
            <span class="brand-text fw-bold fs-5 text-white">School ERP</span>
        </div>
        <i class="fa-solid fa-bars fs-5 sidebar-toggle-btn text-white" id="toggleSidebar" style="cursor: pointer;"></i>
    </div>
    
    <div class="sidebar-search">
        <input type="text" class="form-control form-control-sm search-input" placeholder="Search for menu items...">
    </div>

    <ul class="sidebar-menu">
        <!-- Dashboard -->
        <li>
            <a href="index.php" class="<?php echo (!isset($_GET['page']) || $_GET['page'] == 'dashboard') ? 'active' : ''; ?>" title="Dashboard">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-house menu-icon"></i> 
                    <span class="menu-text">Dashboard</span>
                </span>
            </a>
        </li>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'global_settings')): ?>
        <!-- Global Settings -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#globalSettingsSubmenu" aria-expanded="false" title="Global Settings">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-gears menu-icon"></i> 
                    <span class="menu-text">Global Settings</span>
                </span> 
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="globalSettingsSubmenu">
                <?php if (sb_page_ok($pdo, 'institute')): ?><li><a href="index.php?page=institute">Institute Settings</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'branch')): ?><li><a href="index.php?page=branch">Branch Settings</a></li><?php endif; ?>
                <?php if (sb_any_ok($pdo, ['sms_settings', 'whatsapp_settings', 'admission_payment_settings'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#settingsSubmenu" aria-expanded="false" title="Settings">
                        <span>Settings</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="settingsSubmenu">
                        <?php if (sb_page_ok($pdo, 'sms_settings')): ?>
                        <li><a href="index.php?page=sms_settings&tab=home">Home Page Settings</a></li>
                        <li><a href="index.php?page=sms_settings&tab=sms_toggle">SMS Settings (On/Off)</a></li>
                        <li><a href="index.php?page=sms_settings&tab=content">SMS Template Settings</a></li>
                        <li><a href="index.php?page=sms_settings&tab=api">SMS Gateway Settings</a></li>
                        <?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'whatsapp_settings')): ?><li><a href="index.php?page=whatsapp_settings">WhatsApp API Settings</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'admission_payment_settings')): ?><li><a href="index.php?page=admission_payment_settings">Payment Gateway Settings</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if (sb_page_ok($pdo, 'device_settings')): ?><li><a href="index.php?page=device_settings">Device Settings</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: global_settings ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'academic')): ?>
        <!-- Academic Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#academicModuleSubmenu" aria-expanded="false" title="Academic Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-book-open menu-icon"></i> 
                    <span class="menu-text">Academic Module</span>
                </span> 
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="academicModuleSubmenu">
                <?php if (sb_page_ok($pdo, 'academic_session')): ?><li><a href="index.php?page=academic_session">All Session</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'academic_medium')): ?><li><a href="index.php?page=academic_medium">All Medium</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'academic_shift')): ?><li><a href="index.php?page=academic_shift">All Shift List</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'academic_class')): ?><li><a href="index.php?page=academic_class">All Class List</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'academic_section')): ?><li><a href="index.php?page=academic_section">All Section List</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'academic_group')): ?><li><a href="index.php?page=academic_group">All Group List</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'academic_subject')): ?><li><a href="index.php?page=academic_subject">All Subject List</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'academic_calendar')): ?><li><a href="index.php?page=academic_calendar">Academic Calendar</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'academic_transfer_certificate')): ?><li><a href="index.php?page=academic_transfer_certificate">Transfer Certificate (TC)</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: academic ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'admission')): ?>
        <!-- Admission Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#admissionModuleSubmenu" aria-expanded="false" title="Admission Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-user-graduate menu-icon"></i> 
                    <span class="menu-text">Admission Module</span>
                </span> 
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="admissionModuleSubmenu">
                <?php if (sb_page_ok($pdo, 'student_admission')): ?><li><a href="index.php?page=student_admission">Student Admission</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'print_admission_form')): ?><li><a href="index.php?page=print_admission_form">Print Admission Form</a></li><?php endif; ?>
                <?php if (sb_any_ok($pdo, ['admission_settings', 'admission_applicants', 'admission_mark_entry', 'admission_publish', 'admission_seat_plan'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#admissionTestSubmenu" aria-expanded="false" title="Admission Test / Lottery">
                        <span>Admission Test / Lottery</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="admissionTestSubmenu">
                        <?php if (sb_page_ok($pdo, 'admission_settings')): ?><li><a href="index.php?page=admission_settings">Settings</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'admission_applicants')): ?><li><a href="index.php?page=admission_applicants">Applied Student List</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'admission_mark_entry')): ?><li><a href="index.php?page=admission_mark_entry">Mark Entry</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'admission_publish')): ?><li><a href="index.php?page=admission_publish">Result / Publish</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'admission_seat_plan')): ?><li><a href="index.php?page=admission_seat_plan">Seat Plan</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if (sb_page_ok($pdo, 'admission_fee_claims')): ?><li><a href="index.php?page=admission_fee_claims">Fee Claims / Payments</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: admission ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'student')): ?>
        <!-- Student Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#studentModuleSubmenu" aria-expanded="false" title="Student Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-users menu-icon"></i> 
                    <span class="menu-text">Student Module</span>
                </span> 
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="studentModuleSubmenu">
                <?php if (sb_page_ok($pdo, 'current_student_list')): ?><li><a href="index.php?page=current_student_list">Current Student List</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'student_book_distribution')): ?><li><a href="index.php?page=student_book_distribution">Book Distribution Sheet</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'archive_student_list')): ?><li><a href="index.php?page=archive_student_list">Archive Student List</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'current_student_search')): ?><li><a href="index.php?page=current_student_search">Current Student Search</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'archive_student_search')): ?><li><a href="index.php?page=archive_student_search">Archive Student Search</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'student_import')): ?><li><a href="index.php?page=student_import">Import Students (Excel/CSV/TXT)</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'student_bulk_edit')): ?><li><a href="index.php?page=student_bulk_edit">Bulk Quick Edit (Spreadsheet)</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'student_switch')): ?><li><a href="index.php?page=student_switch">Student Switch Process</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'student_branch_transfer')): ?><li><a href="index.php?page=student_branch_transfer">Student Branch Transfer</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'print_student_id_card')): ?><li><a href="index.php?page=print_student_id_card">Print Students ID Card</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'student_biometric_export')): ?><li><a href="index.php?page=student_biometric_export">Student Biometric Export</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'student_migration')): ?><li><a href="index.php?page=student_migration">Student Migration Process</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'print_student_testimonial')): ?><li><a href="index.php?page=print_student_testimonial">Print Student Testimonial</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'print_transfer_certificate')): ?><li><a href="index.php?page=print_transfer_certificate">Print Student Transfer Certificate</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'print_certificate')): ?><li><a href="index.php?page=print_certificate">Print Certificate(প্রত্যয়নপত্র)</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: student ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'routine')): ?>
        <!-- Routine Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#routineModuleSubmenu" aria-expanded="false" title="Routine Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-calendar-days menu-icon"></i> 
                    <span class="menu-text">Routine Module</span>
                </span> 
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="routineModuleSubmenu">
                <?php if (sb_page_ok($pdo, 'routine_general')): ?><li><a href="index.php?page=routine_general">General Routine</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'routine_dynamic')): ?><li><a href="index.php?page=routine_dynamic">Dynamic Routine</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'routine_auto_generate')): ?><li><a href="index.php?page=routine_auto_generate">Smart Routine Creator</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'routine_view')): ?><li><a href="index.php?page=routine_view">View / Print Routine</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: routine ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'attendance')): ?>
        <!-- Attendance Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#attendanceModuleSubmenu" aria-expanded="false" title="Attendance Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-clipboard-user menu-icon"></i> 
                    <span class="menu-text">Attendance Module</span>
                </span> 
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="attendanceModuleSubmenu">
                <?php if (sb_any_ok($pdo, ['attendance_today', 'attendance_manual', 'attendance_rfid_kiosk', 'attendance_absent_list', 'attendance_details', 'attendance_daily_summary', 'attendance_monthly_summary'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#studentAttendanceSubmenu" aria-expanded="false" title="Student Attendance">
                        <span>Student Attendance</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="studentAttendanceSubmenu">
                        <?php if (sb_page_ok($pdo, 'attendance_today')): ?><li><a href="index.php?page=attendance_today">Todays Attendance</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'attendance_manual')): ?><li><a href="index.php?page=attendance_manual">Manual Attendance</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'attendance_rfid_kiosk')): ?><li><a href="index.php?page=attendance_rfid_kiosk">RFID / Card Live Kiosk</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'attendance_absent_list')): ?><li><a href="index.php?page=attendance_absent_list">Absent Student List</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'attendance_details')): ?><li><a href="index.php?page=attendance_details">Attendance Details</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'attendance_daily_summary')): ?><li><a href="index.php?page=attendance_daily_summary">Daily Attendance Summary</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'attendance_monthly_summary')): ?><li><a href="index.php?page=attendance_monthly_summary">Monthly Attendance Summary</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if (sb_any_ok($pdo, ['employee_attendance_today', 'employee_attendance_manual', 'employee_attendance_details', 'employee_attendance_daily_summary', 'employee_attendance_monthly_summary'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#employeeAttendanceSubmenu" aria-expanded="false" title="Employee Attendance">
                        <span>Employee Attendance</span>
                        <i class="fa-solid fa-angles-right small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="employeeAttendanceSubmenu">
                        <?php if (sb_page_ok($pdo, 'employee_attendance_today')): ?><li><a href="index.php?page=employee_attendance_today">Todays Attendance</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'employee_attendance_manual')): ?><li><a href="index.php?page=employee_attendance_manual">Manual Attendance</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'employee_attendance_details')): ?><li><a href="index.php?page=employee_attendance_details">Attendance Details</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'employee_attendance_daily_summary')): ?><li><a href="index.php?page=employee_attendance_daily_summary">Daily Attendance Summary</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'employee_attendance_monthly_summary')): ?><li><a href="index.php?page=employee_attendance_monthly_summary">Monthly Attendance Summary</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: attendance ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'hr')): ?>
        <!-- Human Resource -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#humanResourceSubmenu" aria-expanded="false" title="Human Resource">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-user-tie menu-icon"></i> 
                    <span class="menu-text">Human Resource</span>
                </span> 
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="humanResourceSubmenu">
                <?php if (sb_any_ok($pdo, ['hr_employee_type', 'hr_designation', 'hr_working_shift', 'hr_employee_add', 'hr_employee_import', 'hr_employee_list', 'hr_employee_search', 'hr_employee_id_card', 'hr_employee_export'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#hrModuleSubmenu" aria-expanded="false" title="HR Module">
                        <span>HR Module</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="hrModuleSubmenu">
                        <?php if (sb_page_ok($pdo, 'hr_employee_type')): ?><li><a href="index.php?page=hr_employee_type">Employee Type</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'hr_designation')): ?><li><a href="index.php?page=hr_designation">All Designation</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'hr_working_shift')): ?><li><a href="index.php?page=hr_working_shift">Working Shift</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'hr_employee_add')): ?><li><a href="index.php?page=hr_employee_add">Add Employee</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'hr_employee_import')): ?><li><a href="index.php?page=hr_employee_import">Import Employees (Excel/CSV/TXT)</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'hr_employee_list')): ?><li><a href="index.php?page=hr_employee_list">All Employee List</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'hr_employee_search')): ?><li><a href="index.php?page=hr_employee_search">Employees Search</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'hr_employee_id_card')): ?><li><a href="index.php?page=hr_employee_id_card">Employees ID Card</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'hr_employee_export')): ?><li><a href="index.php?page=hr_employee_export">Employees Export (Att.)</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if (sb_any_ok($pdo, ['leave_types', 'leave_entry', 'leave_manage'])):
                    $sb_pending_leaves = 0;
                    try {
                        if ($pdo->query("SHOW TABLES LIKE 'leave_registers'")->fetch() && $pdo->query("SHOW COLUMNS FROM leave_registers LIKE 'approval_status'")->fetch()) {
                            $sb_lw = ["approval_status = 'Pending'"];
                            $sb_lp = [];
                            branch_apply_filter($sb_lw, $sb_lp, 'branch_id');
                            $sb_lst = $pdo->prepare("SELECT COUNT(*) FROM leave_registers WHERE " . implode(' AND ', $sb_lw));
                            $sb_lst->execute($sb_lp);
                            $sb_pending_leaves = (int) $sb_lst->fetchColumn();
                        }
                    } catch (Throwable $e) {}
                ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#leaveModuleSubmenu" aria-expanded="false" title="Leave Module">
                        <span>Leave Module<?php if ($sb_pending_leaves > 0): ?> <span class="badge bg-warning text-dark ms-1"><?php echo $sb_pending_leaves; ?></span><?php endif; ?></span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="leaveModuleSubmenu">
                        <?php if (sb_page_ok($pdo, 'leave_types')): ?><li><a href="index.php?page=leave_types">Leave Types</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'leave_entry')): ?><li><a href="index.php?page=leave_entry">Leave Entry</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'leave_manage')): ?><li><a href="index.php?page=leave_manage">Manage Leaves<?php if ($sb_pending_leaves > 0): ?> <span class="badge bg-warning text-dark ms-1"><?php echo $sb_pending_leaves; ?></span><?php endif; ?></a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if (sb_any_ok($pdo, ['payroll_head', 'payroll_employee_payscale', 'payroll_salary_chart', 'payroll_generate_salary_sheet', 'payroll_salary_payment', 'payroll_salary_report', 'payroll_payslip_print'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#payrollModuleSubmenu" aria-expanded="false" title="Payroll Module">
                        <span>Payroll Module</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="payrollModuleSubmenu">
                        <?php if (sb_page_ok($pdo, 'payroll_head')): ?><li><a href="index.php?page=payroll_head">Payroll Head</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'payroll_employee_payscale')): ?><li><a href="index.php?page=payroll_employee_payscale">Employee Payscale</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'payroll_salary_chart')): ?><li><a href="index.php?page=payroll_salary_chart">Employee Salary Chart</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'payroll_generate_salary_sheet')): ?><li><a href="index.php?page=payroll_generate_salary_sheet">Generate Salary Sheet</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'payroll_salary_payment')): ?><li><a href="index.php?page=payroll_salary_payment">Employee Salary Payment</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'payroll_salary_report')): ?><li><a href="index.php?page=payroll_salary_report">Employee Salary Report</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'payroll_payslip_print')): ?><li><a href="index.php?page=payroll_payslip_print">Employee Pay Slip Print</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: hr ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'exam')): ?>
        <!-- Exam Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#examModuleSubmenu" aria-expanded="false" title="Exam Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-file-pen menu-icon"></i>
                    <span class="menu-text">Exam Module</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="examModuleSubmenu">
                <?php if (sb_any_ok($pdo, ['exam_master_settings', 'exam_models', 'result_exam_terms', 'result_exam_parts', 'result_assign_exams', 'result_assign_subject_teacher', 'result_working_days'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#examSettingsSubmenu" aria-expanded="false" title="Exam Settings">
                        <span>Exam Settings</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="examSettingsSubmenu">
                        <?php if (sb_page_ok($pdo, 'exam_master_settings')): ?><li><a href="index.php?page=exam_master_settings">Exam Master Settings</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'exam_models')): ?><li><a href="index.php?page=exam_models">Exam Models</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_exam_terms')): ?><li><a href="index.php?page=result_exam_terms">Exam Terms</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_exam_parts')): ?><li><a href="index.php?page=result_exam_parts">Exam Parts</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_assign_exams')): ?><li><a href="index.php?page=result_assign_exams">Assign Exams</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_assign_subject_teacher')): ?><li><a href="index.php?page=result_assign_subject_teacher">Assign Subject to Teacher</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_working_days')): ?><li><a href="index.php?page=result_working_days">Working Days</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if (sb_any_ok($pdo, ['result_exam_routine', 'exam_duty_plan', 'result_exam_eligibility', 'result_exam_seat_plan', 'result_attendance_subject', 'result_attendance_exam', 'result_exam_fee_settings', 'result_exam_fee_collection'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#examProcedureSubmenu" aria-expanded="false" title="Exam Operations &amp; Fees">
                        <span>Exam Operations &amp; Fees</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="examProcedureSubmenu">
                        <?php if (sb_page_ok($pdo, 'result_exam_routine')): ?><li><a href="index.php?page=result_exam_routine">Exam Routine (Student)</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'exam_duty_plan')): ?><li><a href="index.php?page=exam_duty_plan">Teacher Routine &amp; Duty Plan</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_exam_eligibility')): ?><li><a href="index.php?page=result_exam_eligibility">Exam Eligibility</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_exam_seat_plan')): ?><li><a href="index.php?page=result_exam_seat_plan">Exam Seat Plan</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_attendance_subject')): ?><li><a href="index.php?page=result_attendance_subject">Attendance (Subject)</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_attendance_exam')): ?><li><a href="index.php?page=result_attendance_exam">Attendance (Exam)</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_exam_fee_settings')): ?><li><a href="index.php?page=result_exam_fee_settings">Exam Fee Gateway Settings</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_exam_fee_collection')): ?><li><a href="index.php?page=result_exam_fee_collection">Exam Fee Online Payments</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if (sb_any_ok($pdo, ['result_admit_card_customize', 'result_download_admit_card', 'result_attendance_blank_sheet', 'result_marks_entry_blank_sheet'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#examDocumentsSubmenu" aria-expanded="false" title="Exam Documents &amp; Blank Sheets">
                        <span>Exam Documents &amp; Blank Sheets</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="examDocumentsSubmenu">
                        <?php if (sb_page_ok($pdo, 'result_admit_card_customize')): ?><li><a href="index.php?page=result_admit_card_customize">Customize Admit Card</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_download_admit_card')): ?><li><a href="index.php?page=result_download_admit_card">Download Admit Card</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_attendance_blank_sheet')): ?><li><a href="index.php?page=result_attendance_blank_sheet">Attendance Blank Sheet</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_marks_entry_blank_sheet')): ?><li><a href="index.php?page=result_marks_entry_blank_sheet">Marks Entry Blank Sheet</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: exam ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'result')): ?>
        <!-- Result Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#resultModuleSubmenu" aria-expanded="false" title="Result Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-award menu-icon"></i>
                    <span class="menu-text">Result Module</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="resultModuleSubmenu">
                <?php if (sb_any_ok($pdo, ['result_settings', 'result_custom_model', 'result_grade_points', 'result_formative_settings', 'result_term_settings', 'result_lock_control'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#resultSettingsSubmenu" aria-expanded="false" title="Result Settings">
                        <span>Result Settings</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="resultSettingsSubmenu">
                        <?php if (sb_page_ok($pdo, 'result_settings')): ?><li><a href="index.php?page=result_settings">Result Master Settings</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_custom_model')): ?><li><a href="index.php?page=result_custom_model">Custom Model Builder</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_grade_points')): ?><li><a href="index.php?page=result_grade_points">Grade Points</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_formative_settings')): ?><li><a href="index.php?page=result_formative_settings">Formative / Class Test</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_term_settings')): ?><li><a href="index.php?page=result_term_settings">Term Publish Settings</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_lock_control')): ?><li><a href="index.php?page=result_lock_control">Result Lock/Unlock</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if (sb_any_ok($pdo, ['result_marks_entry_subject', 'result_marks_entry_exam', 'result_view_marks', 'result_formative_entry', 'result_term_attendance_summary', 'result_formative_report', 'result_marks_pending'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#resultMarksEntrySubmenu" aria-expanded="false" title="Marks Entry">
                        <span>Marks Entry</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="resultMarksEntrySubmenu">
                        <?php if (sb_page_ok($pdo, 'result_marks_entry_subject')): ?><li><a href="index.php?page=result_marks_entry_subject">Marks Entry (Subject)</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_marks_entry_exam')): ?><li><a href="index.php?page=result_marks_entry_exam">Marks Entry (Exam)</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_view_marks')): ?><li><a href="index.php?page=result_view_marks">View Marks</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_formative_entry')): ?><li><a href="index.php?page=result_formative_entry">Formative / Class Test Entry</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_term_attendance_summary')): ?><li><a href="index.php?page=result_term_attendance_summary">Term Attendance Summary</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_formative_report')): ?><li><a href="index.php?page=result_formative_report">Formative / Class Test Report</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_marks_pending')): ?><li><a href="index.php?page=result_marks_pending">Marks Entry Pending Status</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if (sb_any_ok($pdo, ['result_tabulation_sheet', 'result_students_merit_list', 'result_students_report_card', 'result_final_aggregated_result', 'result_bulk_pdf_export', 'result_multiyear_cgpa'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#resultSheetsSubmenu" aria-expanded="false" title="Result Sheets &amp; Print">
                        <span>Result Sheets &amp; Print</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="resultSheetsSubmenu">
                        <?php if (sb_page_ok($pdo, 'result_tabulation_sheet')): ?><li><a href="index.php?page=result_tabulation_sheet">Tabulation Sheet</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_students_merit_list')): ?><li><a href="index.php?page=result_students_merit_list">Students Merit List</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_students_report_card')): ?><li><a href="index.php?page=result_students_report_card">Students Report Card</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_final_aggregated_result')): ?><li><a href="index.php?page=result_final_aggregated_result">Final Aggregated Result</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_bulk_pdf_export')): ?><li><a href="index.php?page=result_bulk_pdf_export">Bulk Result PDF Export</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_multiyear_cgpa')): ?><li><a href="index.php?page=result_multiyear_cgpa">Multi-Year CGPA</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if (sb_any_ok($pdo, ['result_summary_report', 'result_subject_analysis', 'result_student_progress', 'result_section_comparison', 'result_performer_alert'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#resultAnalyticsSubmenu" aria-expanded="false" title="Result Analytics">
                        <span>Result Analytics</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="resultAnalyticsSubmenu">
                        <?php if (sb_page_ok($pdo, 'result_summary_report')): ?><li><a href="index.php?page=result_summary_report">Result Summary (Class &amp; Gender)</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_subject_analysis')): ?><li><a href="index.php?page=result_subject_analysis">Subject-wise Analysis</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_student_progress')): ?><li><a href="index.php?page=result_student_progress">Student Progress Tracking</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_section_comparison')): ?><li><a href="index.php?page=result_section_comparison">Class/Section Comparison</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'result_performer_alert')): ?><li><a href="index.php?page=result_performer_alert">Top/Bottom Performer Alert</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: result ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'finance')): ?>
        <!-- Finance Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#financeModuleSubmenu" aria-expanded="false" title="Finance Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-wallet menu-icon"></i> 
                    <span class="menu-text">Finance Module</span>
                </span> 
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="financeModuleSubmenu">
                <?php if (sb_page_ok($pdo, 'finance_head')): ?><li><a href="index.php?page=finance_head">Accounts Head</a></li><?php endif; ?>
                <?php if (sb_any_ok($pdo, ['finance_admission_fees', 'finance_monthly_fees', 'finance_student_fees', 'finance_student_waiver', 'finance_quick_collection', 'finance_fees_collection', 'finance_online_payments', 'finance_fees_recollection', 'finance_collection_invoice_list', 'finance_money_receipt_settings'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#studentAccountsSubmenu" aria-expanded="false" title="Student Accounts">
                        <span>Student Accounts</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="studentAccountsSubmenu">
                        <?php if (sb_page_ok($pdo, 'finance_admission_fees')): ?><li><a href="index.php?page=finance_admission_fees">Admission Fees</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_monthly_fees')): ?><li><a href="index.php?page=finance_monthly_fees">Monthly Fees</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_student_fees')): ?><li><a href="index.php?page=finance_student_fees">Students Fees Settings</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_student_waiver')): ?><li><a href="index.php?page=finance_student_waiver">Students Wise Waiver</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_quick_collection')): ?><li><a href="index.php?page=finance_quick_collection">Student Fees Collection (Quick)</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_fees_collection')): ?><li><a href="index.php?page=finance_fees_collection">Student Fees Collection</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_online_payments')): ?><li><a href="index.php?page=finance_online_payments">Online Fee Payments</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_fees_recollection')): ?><li><a href="index.php?page=finance_fees_recollection">Fees Re-collection</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_collection_invoice_list')): ?><li><a href="index.php?page=finance_collection_invoice_list">Money Receipt List</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_money_receipt_settings')): ?><li><a href="index.php?page=finance_money_receipt_settings">Money Receipt Settings</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if (sb_any_ok($pdo, ['finance_receive_voucher', 'finance_payment_voucher', 'finance_vouchers_list'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#accountsVoucherSubmenu" aria-expanded="false" title="Accounts Voucher">
                        <span>Accounts Voucher</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="accountsVoucherSubmenu">
                        <?php if (sb_page_ok($pdo, 'finance_receive_voucher')): ?><li><a href="index.php?page=finance_receive_voucher">Receive Voucher (+)</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_payment_voucher')): ?><li><a href="index.php?page=finance_payment_voucher">Payment Voucher (-)</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_vouchers_list')): ?><li><a href="index.php?page=finance_vouchers_list">Vouchers List (+/-)</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if (sb_any_ok($pdo, ['finance_daily_collection', 'finance_report_fees_collection', 'finance_income_expense_report', 'finance_students_dues', 'finance_students_ledger', 'finance_report_students_waiver', 'finance_accounts_ledger', 'finance_trial_balance', 'finance_cash_book', 'finance_bank_book', 'finance_balance_sheet', 'finance_payable_receivable'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#financeReportsSubmenu" aria-expanded="false" title="Finance Reports">
                        <span>Finance Reports</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="financeReportsSubmenu">
                        <?php if (sb_page_ok($pdo, 'finance_daily_collection')): ?><li><a href="index.php?page=finance_daily_collection">Daily Collection</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_report_fees_collection')): ?><li><a href="index.php?page=finance_report_fees_collection">Fees Collection</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_income_expense_report')): ?><li><a href="index.php?page=finance_income_expense_report">Income &amp; Expense (Annual)</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_students_dues')): ?><li><a href="index.php?page=finance_students_dues">Students Dues</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_students_ledger')): ?><li><a href="index.php?page=finance_students_ledger">Students Ledger</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_report_students_waiver')): ?><li><a href="index.php?page=finance_report_students_waiver">Students Waiver</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_accounts_ledger')): ?><li><a href="index.php?page=finance_accounts_ledger">Accounts Ledger</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_trial_balance')): ?><li><a href="index.php?page=finance_trial_balance">Trial Balance</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_cash_book')): ?><li><a href="index.php?page=finance_cash_book">Cash Book</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_bank_book')): ?><li><a href="index.php?page=finance_bank_book">Bank Book</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_balance_sheet')): ?><li><a href="index.php?page=finance_balance_sheet">Balance Sheet</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'finance_payable_receivable')): ?><li><a href="index.php?page=finance_payable_receivable">Payable / Receivable</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if (sb_any_ok($pdo, ['scholarship_applications', 'scholarship_types', 'scholarship_award', 'scholarship_disbursement', 'scholarship_report', 'poor_fund_aid'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#scholarshipWelfareSubmenu" aria-expanded="false" title="Scholarship &amp; Welfare">
                        <span>Scholarship &amp; Welfare</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="scholarshipWelfareSubmenu">
                        <?php if (sb_page_ok($pdo, 'scholarship_applications')): ?><li><a href="index.php?page=scholarship_applications">Scholarship Applications</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'scholarship_types')): ?><li><a href="index.php?page=scholarship_types">Scholarship Types</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'scholarship_award')): ?><li><a href="index.php?page=scholarship_award">Assign Scholarship</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'scholarship_disbursement')): ?><li><a href="index.php?page=scholarship_disbursement">Process Disbursement</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'scholarship_report')): ?><li><a href="index.php?page=scholarship_report">Scholarship Report</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'poor_fund_aid')): ?><li><a href="index.php?page=poor_fund_aid">Poor Fund / Charity Aid</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: finance ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'question_management')): ?>
        <!-- Question Management -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#questionManagementSubmenu" aria-expanded="false" title="Question Management">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-list-check menu-icon"></i>
                    <span class="menu-text">Question Management</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="questionManagementSubmenu">
                <?php if (sb_page_ok($pdo, 'result_question_create')): ?><li><a href="index.php?page=result_question_create">Create Question</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'result_question_list')): ?><li><a href="index.php?page=result_question_list">Question List</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'teacher_questions')): ?><li><a href="index.php?page=teacher_questions">Teacher Questions</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: question_management ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'elearning')): ?>
        <!-- E-Learning Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#elearningModuleSubmenu" aria-expanded="false" title="E-Learning Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-laptop menu-icon"></i>
                    <span class="menu-text">E-Learning Module</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="elearningModuleSubmenu">
                <?php if (sb_page_ok($pdo, 'homework')): ?><li><a href="index.php?page=homework">Homework</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'lesson_plan')): ?><li><a href="index.php?page=lesson_plan">Lesson Plan</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'live_class')): ?><li><a href="index.php?page=live_class">Live Class</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'live_class_settings')): ?><li><a href="index.php?page=live_class_settings">Live Class Setting</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'recorded_class')): ?><li><a href="index.php?page=recorded_class">Recorded Class</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: elearning ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'website')): ?>
        <!-- Website Module (Template-Aware Streamlined Hubs) -->
        <?php
        $sb_active_theme = 'E-Learning';
        $sb_is_govt_theme = false;
        try {
            require_once __DIR__ . '/../config/website_templates.php';
            $sb_active_theme = wt_resolve_state($pdo)['active_theme'];
            $sb_is_govt_theme = ($sb_active_theme === 'Govt Theme-1');
        } catch (Throwable $e) {
            $sb_active_theme = 'E-Learning';
            $sb_is_govt_theme = false;
        }
        $sb_pick_first = function (array $candidates) use ($pdo, $sb_active_theme): ?string {
            foreach ($candidates as $pg => $feat) {
                if (($feat === null || wt_template_has($sb_active_theme, $feat)) && sb_page_ok($pdo, $pg)) {
                    return $pg;
                }
            }
            foreach ($candidates as $pg => $feat) {
                if (sb_page_ok($pdo, $pg)) {
                    return $pg;
                }
            }
            return null;
        };
        $sb_has_feat = function (array $feats) use ($sb_active_theme): bool {
            foreach ($feats as $f) {
                if (wt_template_has($sb_active_theme, $f)) return true;
            }
            return false;
        };
        $sb_notice_hub  = $sb_pick_first(['website_notice' => 'notices', 'website_slider' => 'sliders', 'website_gallery' => 'gallery']);
        $sb_pages_hub   = $sb_has_feat(['about', 'why_choose', 'messages', 'menus', 'breaking_news'])
            ? $sb_pick_first(['website_content' => 'about', 'website_message' => 'messages', 'website_menu' => 'menus', 'website_why_choose' => 'why_choose', 'website_breaking_news' => 'ticker'])
            : null;
        $sb_media_hub   = $sb_has_feat(['news', 'events', 'albums', 'facilities'])
            ? $sb_pick_first(['website_events' => 'events', 'website_news' => 'news', 'website_album' => 'albums', 'website_facilities' => 'facilities'])
            : null;
        $sb_misc_hub    = $sb_has_feat(['downloads', 'board_results', 'careers', 'useful_links', 'social'])
            ? $sb_pick_first(['website_downloads' => 'downloads', 'website_board_result' => 'board_results', 'website_career' => 'careers', 'website_useful_links' => 'useful_links', 'website_social' => 'social'])
            : null;
        $sb_unread_inq = 0;
        try {
            if ($pdo->query("SHOW TABLES LIKE 'website_inquiries'")->fetch()) {
                $sb_unread_inq = (int) $pdo->query("SELECT COUNT(*) FROM website_inquiries WHERE is_read = 0")->fetchColumn();
            }
        } catch (Throwable $e) {}
        ?>
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#websiteModuleSubmenu" aria-expanded="false" title="Website Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-globe menu-icon"></i>
                    <span class="menu-text">Website Module</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="websiteModuleSubmenu">
                <li class="px-3 py-1 text-white-50" style="font-size:10.5px;letter-spacing:.4px;">Template: <strong><?php echo htmlspecialchars($sb_active_theme, ENT_QUOTES, 'UTF-8'); ?></strong></li>
                <?php if (sb_page_ok($pdo, 'website_settings')): ?>
                    <li><a href="index.php?page=website_settings">Template, Theme Baker &amp; Avatars</a></li>
                    <li><a href="index.php?page=website_directory">Teachers &amp; Staff Categories</a></li>
                <?php endif; ?>
                <?php if ($sb_notice_hub): ?>
                    <li><a href="index.php?page=<?php echo $sb_notice_hub; ?>">Notices<?php echo wt_template_has($sb_active_theme, 'sliders') ? ', Sliders' : ''; ?><?php echo wt_template_has($sb_active_theme, 'gallery') ? ' &amp; Gallery' : ''; ?></a></li>
                <?php endif; ?>
                <?php if ($sb_pages_hub): ?>
                    <li><a href="index.php?page=<?php echo $sb_pages_hub; ?>">Pages, Menus &amp; Messages</a></li>
                <?php endif; ?>
                <?php if ($sb_media_hub): ?>
                    <li><a href="index.php?page=<?php echo $sb_media_hub; ?>">News, Events &amp; Facilities</a></li>
                <?php endif; ?>
                <?php if ($sb_misc_hub): ?>
                    <li><a href="index.php?page=<?php echo $sb_misc_hub; ?>">Downloads, Links &amp; Results</a></li>
                <?php endif; ?>
                <?php if (sb_page_ok($pdo, 'website_inquiries')): ?>
                    <li><a href="index.php?page=website_inquiries">Contact Inquiries<?php echo $sb_unread_inq > 0 ? ' <span class="badge bg-warning text-dark ms-1">' . $sb_unread_inq . '</span>' : ''; ?></a></li>
                <?php endif; ?>
                <?php if ($sb_is_govt_theme && sb_any_ok($pdo, ['website_govt_apa', 'website_govt_suddhachar'])): ?>
                    <li><a href="index.php?page=<?php echo sb_page_ok($pdo, 'website_govt_apa') ? 'website_govt_apa' : 'website_govt_suddhachar'; ?>"><i class="fa-solid fa-landmark me-1"></i> Govt Portal (APA / শুদ্ধাচার)</a></li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: website ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'promotional')): ?>
        <!-- Promotional Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#promotionalModuleSubmenu" aria-expanded="false" title="Promotional Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-bullhorn menu-icon"></i> 
                    <span class="menu-text">Promotional Module</span>
                </span> 
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="promotionalModuleSubmenu">
                <?php if (sb_page_ok($pdo, 'promo_bulk_sms')): ?><li><a href="index.php?page=promo_bulk_sms">Bulk SMS (All / Class-wise)</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'promo_send_sms')): ?><li><a href="index.php?page=promo_send_sms">Send Custom SMS</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'promo_groups')): ?><li><a href="index.php?page=promo_groups">My Groups</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'promo_contacts')): ?><li><a href="index.php?page=promo_contacts">My Contacts</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'promo_import_contacts')): ?><li><a href="index.php?page=promo_import_contacts">Import Contacts</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'promo_sms_report')): ?><li><a href="index.php?page=promo_sms_report">SMS Details Report</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: promotional ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'accounts')): ?>
        <!-- Accounts Module (Double-Entry Accounting — Finance Module থেকে আলাদা) -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#accountsModuleSubmenu" aria-expanded="false" title="Accounts Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-calculator menu-icon"></i>
                    <span class="menu-text">Accounts Module</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="accountsModuleSubmenu">
                <?php if (sb_page_ok($pdo, 'accounts_chart')): ?><li><a href="index.php?page=accounts_chart">Chart of Accounts</a></li><?php endif; ?>
                <?php if (sb_any_ok($pdo, ['accounts_journal_voucher', 'accounts_receipt_voucher', 'accounts_payment_voucher', 'accounts_contra_voucher'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#accountsVouchersSubmenu" aria-expanded="false" title="Vouchers">
                        <span>Vouchers</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="accountsVouchersSubmenu">
                        <?php if (sb_page_ok($pdo, 'accounts_journal_voucher')): ?><li><a href="index.php?page=accounts_journal_voucher">Journal Voucher</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'accounts_receipt_voucher')): ?><li><a href="index.php?page=accounts_receipt_voucher">Receipt Voucher</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'accounts_payment_voucher')): ?><li><a href="index.php?page=accounts_payment_voucher">Payment Voucher</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'accounts_contra_voucher')): ?><li><a href="index.php?page=accounts_contra_voucher">Contra Voucher</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if (sb_any_ok($pdo, ['accounts_ledger', 'accounts_trial_balance', 'accounts_profit_loss', 'accounts_balance_sheet'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#accountsReportsSubmenu" aria-expanded="false" title="Reports">
                        <span>Reports</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="accountsReportsSubmenu">
                        <?php if (sb_page_ok($pdo, 'accounts_ledger')): ?><li><a href="index.php?page=accounts_ledger">General Ledger</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'accounts_trial_balance')): ?><li><a href="index.php?page=accounts_trial_balance">Trial Balance</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'accounts_profit_loss')): ?><li><a href="index.php?page=accounts_profit_loss">Profit &amp; Loss</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'accounts_balance_sheet')): ?><li><a href="index.php?page=accounts_balance_sheet">Balance Sheet</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if (sb_any_ok($pdo, ['accounts_vendors', 'accounts_vendor_bills'])): ?>
                <li class="has-submenu">
                    <a href="#" data-bs-toggle="collapse" data-bs-target="#accountsPayableSubmenu" aria-expanded="false" title="Accounts Payable">
                        <span>Accounts Payable</span>
                        <i class="fa-solid fa-angles-down small"></i>
                    </a>
                    <ul class="collapse submenu submenu-nested" id="accountsPayableSubmenu">
                        <?php if (sb_page_ok($pdo, 'accounts_vendors')): ?><li><a href="index.php?page=accounts_vendors">Vendors</a></li><?php endif; ?>
                        <?php if (sb_page_ok($pdo, 'accounts_vendor_bills')): ?><li><a href="index.php?page=accounts_vendor_bills">Vendor Bills</a></li><?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: accounts ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'library')): ?>
        <!-- Library Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#libraryModuleSubmenu" aria-expanded="false" title="Library Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-book-bookmark menu-icon"></i>
                    <span class="menu-text">Library Module</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="libraryModuleSubmenu">
                <?php if (sb_page_ok($pdo, 'library_books')): ?><li><a href="index.php?page=library_books">Book Management</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'library_categories')): ?><li><a href="index.php?page=library_categories">Book Categories</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'library_issue')): ?><li><a href="index.php?page=library_issue">Issue Book</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'library_return')): ?><li><a href="index.php?page=library_return">Return Book & Fine</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'library_reports')): ?><li><a href="index.php?page=library_reports">Reports</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'library_settings')): ?><li><a href="index.php?page=library_settings">Library Settings</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: library ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'transport')): ?>
        <!-- Transport Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#transportModuleSubmenu" aria-expanded="false" title="Transport Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-bus menu-icon"></i>
                    <span class="menu-text">Transport Module</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="transportModuleSubmenu">
                <?php if (sb_page_ok($pdo, 'transport_vehicles')): ?><li><a href="index.php?page=transport_vehicles">Vehicle Management</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'transport_drivers')): ?><li><a href="index.php?page=transport_drivers&tab=transport">Driver & Helper</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'transport_routes')): ?><li><a href="index.php?page=transport_routes">Route Management</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'transport_assign_student')): ?><li><a href="index.php?page=transport_assign_student">Assign Student</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'transport_assign_staff')): ?><li><a href="index.php?page=transport_assign_staff">Assign Staff</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'transport_fees')): ?><li><a href="index.php?page=transport_fees">Fee Collection</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'transport_live_map')): ?><li><a href="index.php?page=transport_live_map"><i class="fa-solid fa-satellite-dish"></i> Live GPS Map</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'transport_gps_settings')): ?><li><a href="index.php?page=transport_gps_settings">GPS Settings (Traccar)</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: transport ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'inventory')): ?>
        <!-- Inventory & Sales -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#inventoryModuleSubmenu" aria-expanded="false" title="Inventory & Sales">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-shop menu-icon"></i> 
                    <span class="menu-text">Inventory & Sales</span>
                </span> 
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="inventoryModuleSubmenu">
                <?php if (sb_page_ok($pdo, 'inventory_items')): ?><li><a href="index.php?page=inventory_items">Items</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'inventory_purchase')): ?><li><a href="index.php?page=inventory_purchase">Purchase</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'inventory_sales')): ?><li><a href="index.php?page=inventory_sales">Sales (POS)</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'inventory_sales_return')): ?><li><a href="index.php?page=inventory_sales_return">Sales Return</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'inventory_due')): ?><li><a href="index.php?page=inventory_due">Due Collection</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'inventory_supplier')): ?><li><a href="index.php?page=inventory_supplier">Supplier Payment</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'inventory_adjustment')): ?><li><a href="index.php?page=inventory_adjustment">Stock Adjustment</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'inventory_reports')): ?><li><a href="index.php?page=inventory_reports">Reports</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'inventory_settings')): ?><li><a href="index.php?page=inventory_settings">Settings</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: inventory ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'canteen')): ?>
        <!-- Canteen Module -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#canteenModuleSubmenu" aria-expanded="false" title="Canteen Module">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-utensils menu-icon"></i>
                    <span class="menu-text">Canteen Module</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="canteenModuleSubmenu">
                <?php if (sb_page_ok($pdo, 'canteen_pos')): ?><li><a href="index.php?page=canteen_pos">Sales (POS)</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'canteen_due')): ?><li><a href="index.php?page=canteen_due">Due Collection</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'canteen_menu')): ?><li><a href="index.php?page=canteen_menu">Items</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'canteen_raw_materials')): ?><li><a href="index.php?page=canteen_raw_materials">Raw Materials</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'canteen_purchase')): ?><li><a href="index.php?page=canteen_purchase">Purchase</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'canteen_supplier')): ?><li><a href="index.php?page=canteen_supplier">Supplier Payment</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'canteen_stock_adjustment')): ?><li><a href="index.php?page=canteen_stock_adjustment">Stock Adjustment</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'canteen_reports')): ?><li><a href="index.php?page=canteen_reports">Reports</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'canteen_settings')): ?><li><a href="index.php?page=canteen_settings">Settings</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: canteen ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'assets')): ?>
        <!-- Asset Management -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#assetManagementSubmenu" aria-expanded="false" title="Asset Management">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-boxes-stacked menu-icon"></i>
                    <span class="menu-text">Asset Management</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="assetManagementSubmenu">
                <?php if (sb_page_ok($pdo, 'asset_dashboard')): ?><li><a href="index.php?page=asset_dashboard">Overview &amp; Analytics</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'asset_campus')): ?><li><a href="index.php?page=asset_campus">Campus, Land &amp; Rent</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'asset_rooms')): ?><li><a href="index.php?page=asset_rooms">Classrooms &amp; Rooms</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'asset_items')): ?><li><a href="index.php?page=asset_items">Asset Register</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'asset_transfers')): ?><li><a href="index.php?page=asset_transfers">Custody &amp; Transfers</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'asset_maintenance')): ?><li><a href="index.php?page=asset_maintenance">Maintenance &amp; Disposal</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'asset_audit')): ?><li><a href="index.php?page=asset_audit">Audit &amp; QR Tags</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'asset_categories')): ?><li><a href="index.php?page=asset_categories">Asset Categories</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: assets ?>

        <?php if (sb_mod_ok($pdo, $__perm_tree, 'hostel')): ?>
        <!-- Hostel Management -->
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#hostelManagementSubmenu" aria-expanded="false" title="Hostel Management">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-bed menu-icon"></i>
                    <span class="menu-text">Hostel Management</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="hostelManagementSubmenu">
                <?php if (sb_page_ok($pdo, 'hostel_dashboard')): ?><li><a href="index.php?page=hostel_dashboard">Overview &amp; Occupancy</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'hostel_rooms')): ?><li><a href="index.php?page=hostel_rooms">Buildings &amp; Rooms</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'hostel_allocations')): ?><li><a href="index.php?page=hostel_allocations">Resident Allocation</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'hostel_staff')): ?><li><a href="index.php?page=hostel_staff">Staff &amp; Wardens</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'hostel_mess')): ?><li><a href="index.php?page=hostel_mess">Mess &amp; Meal Plans</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'hostel_gatepass')): ?><li><a href="index.php?page=hostel_gatepass">Gate Pass &amp; Visitors</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'hostel_attendance')): ?><li><a href="index.php?page=hostel_attendance">Night Roll Call</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'hostel_fees')): ?><li><a href="index.php?page=hostel_fees">Hostel Fees &amp; Billing</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'hostel_accounts')): ?><li><a href="index.php?page=hostel_accounts">Expenses &amp; Accounts</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; // perm: hostel ?>

        <!-- User Management -->
        <?php
            $um_is_super  = !empty($_SESSION['is_super_admin']);
            $um_is_admin  = ($_SESSION['user_role'] ?? '') === 'Admin'; // system_users এর মধ্যে 'Admin' টাইপ (Super Admin না)
            $um_can_view  = ($um_is_super || $um_is_admin) && sb_any_ok($pdo, ['users_list', 'sms_users_students', 'sms_users_employees', 'user_permissions']);
        ?>
        <?php if ($um_can_view): ?>
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#userManagementSubmenu" aria-expanded="false" title="User Management">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-user-shield menu-icon"></i> 
                    <span class="menu-text">User Management</span>
                </span> 
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="userManagementSubmenu">
                <!-- Super Admin এবং 'Admin' টাইপ system_user — দুজনেই এই ডিফল্ট অপশন দেখবে -->
                <?php if (sb_page_ok($pdo, 'users_list')): ?><li><a href="index.php?page=users_list">User List</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'sms_users_students')): ?><li><a href="index.php?page=sms_users_students">SMS User (Students)</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'sms_users_employees')): ?><li><a href="index.php?page=sms_users_employees">SMS User (Employees)</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'user_permissions')): ?>
                <li><a href="index.php?page=user_permissions">User Permission</a></li>
                <?php endif; ?>
                <?php if ($um_is_super && sb_page_ok($pdo, 'user_permissions')): ?>
                <li><a href="index.php?page=user_permissions&mode=role">Role Permission</a></li>
                <?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <!-- System & Security — শুধু Super Admin: লগইন/সেশন লগ, এই মুহূর্তে কে Active আছে
             (Force Logout করার অপশন সহ), Session Timeout সেটিংস, আর সবার Activity Log -->
        <?php if ($um_is_super && sb_any_ok($pdo, ['login_logs', 'security_active_sessions', 'security_settings', 'security_activity_log'])): ?>
        <li class="has-submenu">
            <a href="#" data-bs-toggle="collapse" data-bs-target="#systemSecuritySubmenu" aria-expanded="false" title="System &amp; Security">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-shield-halved menu-icon"></i>
                    <span class="menu-text">System &amp; Security</span>
                </span>
                <i class="fa-solid fa-chevron-down small menu-text"></i>
            </a>
            <ul class="collapse submenu" id="systemSecuritySubmenu">
                <?php if (sb_page_ok($pdo, 'login_logs')): ?><li><a href="index.php?page=login_logs">Login / Session Log</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'security_active_sessions')): ?><li><a href="index.php?page=security_active_sessions">Active Sessions</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'security_settings')): ?><li><a href="index.php?page=security_settings">Session Timeout Settings</a></li><?php endif; ?>
                <?php if (sb_page_ok($pdo, 'security_activity_log')): ?><li><a href="index.php?page=security_activity_log">Activity Log</a></li><?php endif; ?>
            </ul>
        </li>
        <?php endif; ?>

        <!-- Database Reset -->
        <?php if ($um_is_super && sb_page_ok($pdo, 'database_reset')): ?>
        <li>
            <a href="index.php?page=database_reset" class="<?php echo (($_GET['page'] ?? '') === 'database_reset') ? 'active' : ''; ?>" title="Database Reset">
                <span class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-triangle-exclamation menu-icon text-danger"></i>
                    <span class="menu-text text-danger">Database Reset</span>
                </span>
            </a>
        </li>
        <?php endif; ?>
    </ul>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var sidebarMenu = document.querySelector('.sidebar-menu');
    if (!sidebarMenu) return;

    // ---------- 1) Bortoman page onujayi active link + submenu open kora ----------
    var currentUrl  = new URL(window.location.href);
    var currentPage = currentUrl.searchParams.get('page') || 'dashboard';
    var currentTab  = currentUrl.searchParams.get('tab');

    var matchedLink = null;
    sidebarMenu.querySelectorAll('a[href]').forEach(function (link) {
        var href = link.getAttribute('href');
        if (!href || href.charAt(0) === '#') return;

        var linkUrl;
        try { linkUrl = new URL(href, window.location.href); } catch (e) { return; }

        var linkPage = linkUrl.searchParams.get('page');
        var linkTab  = linkUrl.searchParams.get('tab');
        if (!linkPage) return;

        if (linkPage === currentPage && (linkTab || null) === (currentTab || null)) {
            matchedLink = link;
        }
    });

    if (matchedLink) {
        matchedLink.classList.add('active');

        // Upore uthe protita parent submenu open rakha o toggle button "expanded" dekhano
        var li = matchedLink.closest('li');
        while (li) {
            var parentUl = li.parentElement && li.parentElement.closest('ul.collapse.submenu');
            if (!parentUl) break;

            parentUl.classList.add('show');

            var parentLi = parentUl.closest('li.has-submenu');
            if (parentLi) {
                var toggleLink = parentLi.querySelector(':scope > a[data-bs-toggle="collapse"]');
                if (toggleLink) {
                    toggleLink.setAttribute('aria-expanded', 'true');
                    toggleLink.classList.add('active-parent');
                }
            }
            li = parentLi;
        }
    }

    // ---------- 2) Ekta module/submenu open korle, sei level er onno gula close hoye jabe ----------
    sidebarMenu.querySelectorAll('ul.collapse.submenu').forEach(function (submenu) {
        submenu.addEventListener('show.bs.collapse', function (evt) {
            if (evt.target !== submenu) return; // nested submenu er bubbling ignore

            var siblingContainer = submenu.parentElement.parentElement; // li -> ul (same level er sob li dhore)
            if (!siblingContainer) return;

            siblingContainer.querySelectorAll(':scope > li.has-submenu > ul.collapse.submenu.show').forEach(function (openSubmenu) {
                if (openSubmenu === submenu) return;
                var instance = bootstrap.Collapse.getOrCreateInstance(openSubmenu, { toggle: false });
                instance.hide();
            });
        });
    });
});
</script>