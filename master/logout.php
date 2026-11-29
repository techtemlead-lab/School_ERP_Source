<?php
require_once __DIR__ . '/../config/runtime.php';
erp_session_start();
unset($_SESSION['master_user_id'], $_SESSION['master_name'], $_SESSION['master_role'], $_SESSION['master_last_activity']);
if (empty($_SESSION['admin_logged']) && empty($_SESSION['teacher_logged']) && empty($_SESSION['student_logged'])) {
    $_SESSION = [];
    session_destroy();
} else {
    session_regenerate_id(true);
}
$idle = (($_GET['idle'] ?? '') === '1') ? '?idle=1' : '';
header('Location: login.php' . $idle);
exit();
