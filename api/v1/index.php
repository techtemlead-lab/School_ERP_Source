<?php
declare(strict_types=1);

/**
 * api/v1/index.php - Front Controller for School ERP Mobile REST API v1
 */

require_once __DIR__ . '/../../config/runtime.php';
erp_session_start();
require_once __DIR__ . '/_response.php';
require_once __DIR__ . '/../../config/app_release.php';

api_send_cors_headers();
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit();
}

$uriPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
$route = '';
if (preg_match('#/api/v1/(.*)$#i', $uriPath, $m)) {
    $route = trim($m[1], '/');
}
if ($route === '') {
    $route = trim((string) ($_GET['_route'] ?? ''), '/');
}

// Public release manifest — works on both primary domain (www.schoolmng.com) and every tenant domain with zero DB overhead
if ($method === 'GET' && strcasecmp($route, 'app-version') === 0) {
    api_ok(erp_app_release_info());
}

// Never fall through to tenant DB or routes on the primary platform domain
if (erp_host() === erp_primary_host()) {
    api_err(
        'এটি মূল ERP ডোমেইন। অনুগ্রহ করে আপনার স্কুলের নিজস্ব ওয়েবসাইট ঠিকানা (URL) দিন।',
        404,
        'PRIMARY_HOST_NOT_TENANT'
    );
}

require_once __DIR__ . '/_tenant_db.php';
require_once __DIR__ . '/_schema.php';
require_once __DIR__ . '/_jwt.php';

require_once __DIR__ . '/controllers/PublicController.php';
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/StudentController.php';
require_once __DIR__ . '/controllers/TeacherController.php';
require_once __DIR__ . '/controllers/AdminController.php';
require_once __DIR__ . '/controllers/AdminAcademicOpsController.php';
require_once __DIR__ . '/controllers/AdminFinanceAccountsController.php';
require_once __DIR__ . '/controllers/AdminCampusModulesController.php';
require_once __DIR__ . '/controllers/AdminCmsSecurityController.php';
require_once __DIR__ . '/controllers/CommunicationController.php';

set_exception_handler(static function (Throwable $e): never {
    error_log('[api/v1] Uncaught ' . get_class($e) . ': ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
    $msg = erp_env('APP_ENV', 'production') === 'local'
        ? ($e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')')
        : 'সার্ভারে একটি অপ্রত্যাশিত ত্রুটি হয়েছে।';
    api_err($msg, 500, 'SERVER_ERROR');
});

$pdo = api_resolve_tenant_pdo();
api_ensure_tables($pdo);

$key = $method . ' ' . $route;

// Enforce mandatory minimum app version on all API routes except public discovery
if ($key !== 'GET school-info') {
    erp_enforce_app_version_headers();
}

switch ($key) {
    // Public school discovery
    case 'GET school-info':
        PublicController::schoolInfo($pdo);

    // Authentication & bootstrap
    case 'POST auth/login':
        AuthController::login($pdo);
    case 'POST auth/refresh':
        AuthController::refresh($pdo);
    case 'POST auth/logout':
        AuthController::logout($pdo);
    case 'POST auth/session-bridge':
        AuthController::sessionBridge($pdo);
    case 'POST auth/change-password':
        AuthController::changePassword($pdo);
    case 'POST device/fcm-token':
        AuthController::registerFcmToken($pdo);
    case 'GET notifications/feed':
        AuthController::notificationFeed($pdo);
    case 'GET bootstrap':
        AuthController::bootstrap($pdo);

    // Student & Guardian portal
    case 'POST student/switch-child':
        StudentController::switchChild($pdo);
    case 'GET student/dashboard':
        StudentController::dashboard($pdo);
    case 'GET student/profile':
    case 'POST student/profile':
        StudentController::profile($pdo);
    case 'POST student/profile/photo':
        StudentController::profilePhoto($pdo);
    case 'GET student/attendance':
        StudentController::attendance($pdo);
    case 'GET student/routine':
        StudentController::routine($pdo);
    case 'GET student/exam-routine':
        StudentController::examRoutine($pdo);
    case 'GET student/calendar':
        StudentController::calendar($pdo);
    case 'GET student/syllabus':
        StudentController::syllabus($pdo);
    case 'GET student/teachers':
        StudentController::teachers($pdo);
    case 'GET student/homework':
        StudentController::homework($pdo);
    case 'POST student/homework/submit':
        StudentController::submitHomework($pdo);
    case 'GET student/lesson-plans':
        StudentController::lessonPlans($pdo);
    case 'GET student/live-classes':
        StudentController::liveClasses($pdo);
    case 'GET student/recorded-classes':
        StudentController::recordedClasses($pdo);
    case 'GET student/results':
        StudentController::results($pdo);
    case 'GET student/dues':
        StudentController::dues($pdo);
    case 'POST student/fees/pay-init':
        StudentController::payInit($pdo);
    case 'POST student/fees/manual-claim':
        StudentController::manualFeeClaim($pdo);
    case 'POST student/exam-fee/pay-init':
        StudentController::examFeePayInit($pdo);
    case 'POST student/exam-fee/manual-claim':
        StudentController::examFeeManualClaim($pdo);
    case 'GET student/documents/url':
        StudentController::documentUrl($pdo);
    case 'GET student/transport':
        StudentController::transport($pdo);
    case 'GET student/notices':
        StudentController::notices($pdo);
    case 'GET student/admit-card':
        StudentController::admitCard($pdo);
    case 'GET student/seat-plan':
        StudentController::seatPlan($pdo);
    case 'GET student/receipt':
        StudentController::receipt($pdo);
    case 'GET student/hostel':
    case 'POST student/hostel':
        StudentController::hostel($pdo);
    case 'GET student/scholarships':
    case 'POST student/scholarships':
        StudentController::scholarships($pdo);

    // Teacher portal
    case 'GET teacher/dashboard':
        TeacherController::dashboard($pdo);
    case 'GET teacher/profile':
    case 'POST teacher/profile':
        TeacherController::profile($pdo);
    case 'POST teacher/profile/photo':
        TeacherController::profilePhoto($pdo);
    case 'GET teacher/routine':
        TeacherController::routine($pdo);
    case 'GET teacher/exam-routine':
        TeacherController::examRoutine($pdo);
    case 'GET teacher/meta':
        TeacherController::meta($pdo);
    case 'GET teacher/attendance/students':
        TeacherController::attendanceStudents($pdo);
    case 'POST teacher/attendance/sync':
        TeacherController::attendanceSync($pdo);
    case 'GET teacher/homework':
    case 'POST teacher/homework':
        TeacherController::homework($pdo);
    case 'GET teacher/lesson-plans':
    case 'POST teacher/lesson-plans':
        TeacherController::lessonPlans($pdo);
    case 'GET teacher/marks/subject':
    case 'POST teacher/marks/subject':
        TeacherController::marksSubject($pdo);
    case 'GET teacher/marks/formative':
    case 'POST teacher/marks/formative':
        TeacherController::marksFormative($pdo);
    case 'GET teacher/leaves':
    case 'POST teacher/leaves':
        TeacherController::leaves($pdo);
    case 'GET teacher/questions':
    case 'POST teacher/questions':
        TeacherController::questions($pdo);
    case 'GET teacher/live-classes':
    case 'POST teacher/live-classes':
        TeacherController::liveClasses($pdo);
    case 'GET teacher/recorded-classes':
    case 'POST teacher/recorded-classes':
        TeacherController::recordedClasses($pdo);
    case 'GET teacher/exam-duty-plan':
        TeacherController::examDutyPlan($pdo);
    case 'GET teacher/marks/formative-report':
        TeacherController::formativeReport($pdo);
    case 'GET teacher/marks/blank-sheet':
        TeacherController::blankSheet($pdo);

    // Admin portal (Mobile & Desktop Standalone App)
    case 'GET admin/dashboard':
        AdminController::dashboard($pdo);
    case 'GET admin/students':
        AdminController::students($pdo);
    case 'GET admin/employees':
        AdminController::employees($pdo);
    case 'GET admin/attendance':
        AdminController::attendance($pdo);
    case 'GET admin/leaves':
    case 'POST admin/leaves':
        AdminController::leaves($pdo);
    case 'GET admin/finance':
        AdminController::finance($pdo);
    case 'GET admin/notices':
    case 'POST admin/notices':
        AdminController::notices($pdo);
    case 'GET admin/exams':
    case 'POST admin/exams':
        AdminController::exams($pdo);
    case 'GET admin/users':
    case 'POST admin/users':
        AdminController::users($pdo);
    case 'GET admin/settings':
    case 'POST admin/settings':
        AdminController::settings($pdo);
    case 'GET admin/web-ticket':
        AdminController::webTicket($pdo);

    // Admin Full Parity — Academic & Operations
    case 'POST admin/students':
        AdminAcademicOpsController::studentsSave($pdo);
    case 'GET admin/admissions':
    case 'POST admin/admissions':
        AdminAcademicOpsController::admissions($pdo);
    case 'POST admin/employees':
        AdminAcademicOpsController::employeesSave($pdo);
    case 'GET admin/attendance/mark':
    case 'POST admin/attendance/mark':
        AdminAcademicOpsController::attendanceMark($pdo);
    case 'GET admin/attendance/absent':
        AdminAcademicOpsController::attendanceAbsent($pdo);
    case 'GET admin/employee-attendance':
    case 'POST admin/employee-attendance':
        AdminAcademicOpsController::employeeAttendance($pdo);
    case 'GET admin/results/view-marks':
        AdminAcademicOpsController::resultsViewMarks($pdo);
    case 'GET admin/results/report-card':
        AdminAcademicOpsController::resultsReportCard($pdo);
    case 'GET admin/results/merit-list':
        AdminAcademicOpsController::resultsMeritList($pdo);
    case 'GET admin/exam-duty-plan':
    case 'POST admin/exam-duty-plan':
        AdminAcademicOpsController::examDutyPlan($pdo);
    case 'POST admin/exam-terms/publish':
        AdminAcademicOpsController::examTermPublish($pdo);
    case 'GET admin/academic':
    case 'POST admin/academic':
        AdminAcademicOpsController::academic($pdo);
    case 'GET admin/routine':
    case 'POST admin/routine':
        AdminAcademicOpsController::routine($pdo);
    case 'GET admin/marks-entry':
    case 'POST admin/marks-entry':
        AdminAcademicOpsController::marksEntry($pdo);
    case 'GET admin/elearning':
    case 'POST admin/elearning':
        AdminAcademicOpsController::elearning($pdo);
    case 'GET admin/questions':
    case 'POST admin/questions':
        AdminAcademicOpsController::questions($pdo);

    // Admin Full Parity — Finance, Payroll, Accounts & Scholarships
    case 'POST admin/finance/collect':
        AdminFinanceAccountsController::financeCollect($pdo);
    case 'GET admin/finance/dues':
        AdminFinanceAccountsController::financeDues($pdo);
    case 'GET admin/finance/online-payments':
    case 'POST admin/finance/online-payments':
        AdminFinanceAccountsController::financeOnlinePayments($pdo);
    case 'GET admin/payroll':
    case 'POST admin/payroll':
        AdminFinanceAccountsController::payroll($pdo);
    case 'GET admin/accounts':
    case 'POST admin/accounts':
        AdminFinanceAccountsController::accounts($pdo);
    case 'GET admin/scholarships':
    case 'POST admin/scholarships':
        AdminFinanceAccountsController::scholarships($pdo);

    // Admin Full Parity — Campus Modules
    case 'GET admin/hostel':
    case 'POST admin/hostel':
        AdminCampusModulesController::hostel($pdo);
    case 'GET admin/transport':
    case 'POST admin/transport':
        AdminCampusModulesController::transport($pdo);
    case 'GET admin/library':
    case 'POST admin/library':
        AdminCampusModulesController::library($pdo);
    case 'GET admin/inventory':
    case 'POST admin/inventory':
        AdminCampusModulesController::inventory($pdo);
    case 'GET admin/canteen':
    case 'POST admin/canteen':
        AdminCampusModulesController::canteen($pdo);
    case 'GET admin/assets':
    case 'POST admin/assets':
        AdminCampusModulesController::assets($pdo);

    // Admin Full Parity — CMS, Print Studio, SMS & Security
    case 'GET admin/sms':
    case 'POST admin/sms':
        AdminCmsSecurityController::sms($pdo);
    case 'GET admin/print-studio':
    case 'POST admin/print-studio':
        AdminCmsSecurityController::printStudio($pdo);
    case 'GET admin/transfer-certificates':
    case 'POST admin/transfer-certificates':
        AdminCmsSecurityController::transferCertificates($pdo);
    case 'GET admin/website':
    case 'POST admin/website':
        AdminCmsSecurityController::website($pdo);
    case 'GET admin/security':
    case 'POST admin/security':
        AdminCmsSecurityController::security($pdo);

    // App-only Communication module (Android + PC Desktop apps)
    case 'GET comm/settings':
        CommunicationController::getSettings($pdo);
    case 'POST comm/settings':
        CommunicationController::updateSettings($pdo);
    case 'GET comm/directory':
        CommunicationController::directory($pdo);
    case 'GET comm/threads':
        CommunicationController::listThreads($pdo);
    case 'GET comm/unread-count':
        CommunicationController::unreadCount($pdo);
    case 'POST comm/threads':
        CommunicationController::createThread($pdo);
    case 'GET comm/messages':
        CommunicationController::listMessages($pdo);
    case 'POST comm/messages':
        CommunicationController::sendMessage($pdo);
    case 'POST comm/assign-teacher':
        CommunicationController::assignTeacher($pdo);
    case 'POST comm/groups':
        CommunicationController::createGroup($pdo);
    case 'POST comm/react':
        CommunicationController::toggleReaction($pdo);
    case 'POST comm/delete-message':
        CommunicationController::deleteMessage($pdo);
    case 'POST comm/read':
        CommunicationController::markRead($pdo);
    case 'POST comm/pin':
        CommunicationController::pinMessage($pdo);
    case 'POST comm/star':
        CommunicationController::toggleStar($pdo);
    case 'POST comm/forward':
        CommunicationController::forwardMessage($pdo);
    case 'POST comm/edit-message':
        CommunicationController::editMessage($pdo);
    case 'POST comm/polls':
        CommunicationController::createPoll($pdo);
    case 'POST comm/polls/vote':
        CommunicationController::votePoll($pdo);
    case 'POST comm/typing':
        CommunicationController::setTyping($pdo);
    case 'GET comm/stream':
        CommunicationController::streamThread($pdo);
    case 'POST comm/auto-expire':
        CommunicationController::setAutoExpire($pdo);
    case 'POST comm/polls/close':
        CommunicationController::closePoll($pdo);

    default:
        api_err('API endpoint খুঁজে পাওয়া যায়নি।', 404, 'ENDPOINT_NOT_FOUND');
}
