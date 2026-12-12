<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/_features.php';
require_once __DIR__ . '/../config/provisioning.php';
masterRequireAccess($pdo_master, 'trash', 'edit');
ensureTenantTrashColumns($pdo_master);
erp_provision_schema($pdo_master);

// Trash-এ থাকা তথ্যই শুধু স্থায়ীভাবে ডিলিট করা যাবে (deleted_at IS NOT NULL) —
// এইটা একটা সেফটি চেক, যাতে ভুলে Active কোনো স্কুল সরাসরি এখান দিয়ে মুছে না যায়
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST['csrf_token'] ?? null)) {
    $id = (int) ($_POST['id'] ?? 0);
    $stmt = $pdo_master->prepare("SELECT * FROM tenants WHERE id=? AND deleted_at IS NOT NULL");
    $stmt->execute([$id]);
    $tenant = $stmt->fetch();
    if ($tenant) {
        $pdo_master->beginTransaction();
        try {
            $pdo_master->prepare("DELETE FROM tenants WHERE id=?")->execute([$id]);
            $pdo_master->prepare("DELETE FROM provision_jobs WHERE school_code=? AND status='complete'")->execute([$tenant['school_code']]);
            $dbName = (string) ($tenant['db_name'] ?? '');
            $dbUser = (string) ($tenant['db_user'] ?? '');
            $queuedCleanup = false;
            if (preg_match('/^sc_[a-z][a-z0-9_]{2,29}$/', $dbName) && preg_match('/^su_[A-Za-z0-9_]{3,32}$/', $dbUser)) {
                $pdo_master->prepare("INSERT INTO deprovision_jobs(school_code, db_name, db_user) VALUES(?, ?, ?)")
                    ->execute([$tenant['school_code'], $dbName, $dbUser]);
                $queuedCleanup = true;
            }
            $pdo_master->commit();
        } catch (Throwable $e) {
            if ($pdo_master->inTransaction()) { $pdo_master->rollBack(); }
            throw $e;
        }
        logActivity($pdo_master, null, 'tenant_purged', $tenant['school_name'] . ' (' . $tenant['school_code'] . ')');
        $_SESSION['dash_msg'] = '🗑️ "' . $tenant['school_name'] . '" স্থায়ীভাবে ডিলিট করা হয়েছে। '
            . ($queuedCleanup ? 'এর DB/User, কন্টেইনার ও SSL রাউট ব্যাকগ্রাউন্ডে স্বয়ংক্রিয়ভাবে পরিষ্কার হয়ে যাবে।' : '');
    }
}
header('Location: trash.php');
exit;
