<?php
// contact.php - পাবলিক যোগাযোগ, শাখাসমূহ ও অনুসন্ধান ফর্ম
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/lang.php';
require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/html_security.php';
require_once __DIR__ . '/config/map_embed.php';
require_once __DIR__ . '/config/website_settings.php';
require_once __DIR__ . '/config/website_downloads.php';

ws_ensure_schema($pdo);
wd_ensure_schema($pdo);

$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: ['institute_name' => 'Your School Name', 'favicon_path' => ''];
$branches = [];
try {
    $branches = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC")->fetchAll();
} catch (PDOException $e) {}

$ok_msg = $_SESSION['contact_ok'] ?? '';
$err_msg = $_SESSION['contact_err'] ?? '';
unset($_SESSION['contact_ok'], $_SESSION['contact_err']);

$form_data = [
    'name' => '',
    'phone' => '',
    'email' => '',
    'branch_id' => 0,
    'subject' => trim((string)($_GET['subject'] ?? '')),
    'message' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_inquiry'])) {
    $form_data['name']      = trim((string)($_POST['name'] ?? ''));
    $form_data['phone']     = trim((string)($_POST['phone'] ?? ''));
    $form_data['email']     = trim((string)($_POST['email'] ?? ''));
    $form_data['branch_id'] = (int)($_POST['branch_id'] ?? 0);
    $form_data['subject']   = trim((string)($_POST['subject'] ?? ''));
    $form_data['message']   = trim((string)($_POST['message'] ?? ''));

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $err_msg = 'Security token expired. Please reload and try again.';
    } elseif (!empty($_POST['website_hp'])) {
        // Honeypot check
        $_SESSION['contact_ok'] = t('contact_sent_ok');
        header('Location: contact.php');
        exit();
    } elseif ($form_data['name'] === '' || $form_data['message'] === '') {
        $err_msg = t('contact_err_required');
    } elseif (isset($_SESSION['last_inquiry_ts']) && (time() - (int)$_SESSION['last_inquiry_ts']) < 15) {
        $err_msg = t('contact_err_rate');
    } else {
        $brId = $form_data['branch_id'] > 0 ? $form_data['branch_id'] : null;
        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
        $st = $pdo->prepare(
            "INSERT INTO website_inquiries (name, phone, email, subject, message, branch_id, is_read, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, 0, ?)"
        );
        $st->execute([
            mb_substr($form_data['name'], 0, 150),
            $form_data['phone'] !== '' ? mb_substr($form_data['phone'], 0, 30) : null,
            $form_data['email'] !== '' ? mb_substr($form_data['email'], 0, 150) : null,
            $form_data['subject'] !== '' ? mb_substr($form_data['subject'], 0, 200) : null,
            $form_data['message'],
            $brId,
            $ip,
        ]);
        $_SESSION['last_inquiry_ts'] = time();
        $_SESSION['contact_ok'] = t('contact_sent_ok');
        header('Location: contact.php');
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo t('page_contact_title'); ?> - <?php echo htmlspecialchars($inst['institute_name'] ?? 'Your School Name'); ?></title>
    <?php if (!empty($inst['favicon_path'])): ?>
        <link rel="icon" href="<?php echo htmlspecialchars($inst['favicon_path']); ?>">
    <?php endif; ?>
</head>
<body>
    <?php $current_page = 'contact'; require __DIR__ . '/site_header.php'; ?>

    <section class="pub-page-hero">
        <div class="pub-hero-inner">
            <div class="pub-breadcrumb"><a href="index.php"><?php echo t('nav_home'); ?></a> <span>/</span> <span><?php echo t('page_contact_title'); ?></span></div>
            <h1><?php echo t('page_contact_title'); ?></h1>
            <p><?php echo t('page_contact_sub'); ?></p>
        </div>
    </section>

    <main class="pub-container">
        <div class="pub-grid-2" style="align-items:start;">
            <div class="pub-card">
                <div class="pub-section-head"><h2><?php echo t('send_message_btn'); ?></h2></div>
                <?php if ($ok_msg): ?><div class="pub-alert-ok"><i class="fa-solid fa-circle-check"></i> <?php echo htmlspecialchars($ok_msg); ?></div><?php endif; ?>
                <?php if ($err_msg): ?><div class="pub-alert-err"><i class="fa-solid fa-circle-exclamation"></i> <?php echo htmlspecialchars($err_msg); ?></div><?php endif; ?>
                <form method="POST" action="contact.php" style="display:grid;gap:14px;">
                    <?php echo csrf_field(); ?>
                    <input type="text" name="website_hp" value="" tabindex="-1" autocomplete="off" style="display:none;">
                    <div>
                        <label style="display:block;font-weight:700;font-size:13.5px;margin-bottom:5px;"><?php echo t('your_name'); ?> *</label>
                        <input type="text" name="name" class="pub-input" style="width:100%;" value="<?php echo htmlspecialchars($form_data['name']); ?>" required maxlength="150">
                    </div>
                    <div class="pub-grid-2" style="gap:12px;">
                        <div>
                            <label style="display:block;font-weight:700;font-size:13.5px;margin-bottom:5px;"><?php echo t('your_phone'); ?></label>
                            <input type="text" name="phone" class="pub-input" style="width:100%;" value="<?php echo htmlspecialchars($form_data['phone']); ?>" maxlength="30">
                        </div>
                        <div>
                            <label style="display:block;font-weight:700;font-size:13.5px;margin-bottom:5px;"><?php echo t('your_email'); ?></label>
                            <input type="email" name="email" class="pub-input" style="width:100%;" value="<?php echo htmlspecialchars($form_data['email']); ?>" maxlength="150">
                        </div>
                    </div>
                    <?php if (count($branches) > 1): ?>
                    <div>
                        <label style="display:block;font-weight:700;font-size:13.5px;margin-bottom:5px;"><?php echo t('af_branch'); ?></label>
                        <select name="branch_id" class="pub-select" style="width:100%;">
                            <option value="0"><?php echo t('select_branch_opt'); ?></option>
                            <?php foreach ($branches as $br): ?>
                                <option value="<?php echo (int)$br['id']; ?>" <?php echo $form_data['branch_id'] === (int)$br['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($br['branch_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div>
                        <label style="display:block;font-weight:700;font-size:13.5px;margin-bottom:5px;"><?php echo t('subject_lbl'); ?></label>
                        <input type="text" name="subject" class="pub-input" style="width:100%;" value="<?php echo htmlspecialchars($form_data['subject']); ?>" maxlength="200">
                    </div>
                    <div>
                        <label style="display:block;font-weight:700;font-size:13.5px;margin-bottom:5px;"><?php echo t('your_message'); ?> *</label>
                        <textarea name="message" rows="5" class="pub-textarea" style="width:100%;" required><?php echo htmlspecialchars($form_data['message']); ?></textarea>
                    </div>
                    <button type="submit" name="send_inquiry" class="pub-btn"><i class="fa-solid fa-paper-plane"></i> <?php echo t('send_message_btn'); ?></button>
                </form>
            </div>

            <div style="display:grid;gap:20px;">
                <div class="pub-card">
                    <div class="pub-section-head"><h2><?php echo t('address_heading'); ?></h2></div>
                    <p style="font-size:15px;line-height:1.7;margin:0 0 10px;"><i class="fa-solid fa-location-dot" style="color:var(--pub-accent);margin-right:8px;"></i><?php echo htmlspecialchars($inst['address'] ?? t('default_address')); ?></p>
                    <?php if (!empty($inst['phone_number'])): ?>
                        <p style="font-size:14.5px;margin:0 0 8px;"><i class="fa-solid fa-phone" style="color:var(--pub-accent);margin-right:8px;"></i><a href="tel:<?php echo htmlspecialchars($inst['phone_number']); ?>" style="color:inherit;text-decoration:none;font-weight:600;"><?php echo htmlspecialchars($inst['phone_number']); ?></a></p>
                    <?php endif; ?>
                    <?php if (!empty($inst['email'])): ?>
                        <p style="font-size:14.5px;margin:0 0 8px;"><i class="fa-solid fa-envelope" style="color:var(--pub-accent);margin-right:8px;"></i><a href="mailto:<?php echo htmlspecialchars($inst['email']); ?>" style="color:inherit;text-decoration:none;"><?php echo htmlspecialchars($inst['email']); ?></a></p>
                    <?php endif; ?>
                    <p style="font-size:13.5px;color:var(--pub-muted);margin:10px 0 0;"><?php echo t('eiin_label'); ?>: <strong><?php echo htmlspecialchars(!empty($inst['eiin_no']) ? (string) $inst['eiin_no'] : '123456'); ?></strong><?php if (!empty($inst['emis_no'])): ?> &nbsp;|&nbsp; <?php echo t('emis_label'); ?>: <strong><?php echo htmlspecialchars((string) $inst['emis_no']); ?></strong><?php endif; ?></p>
                    <?php if (count($branches) > 1): ?>
                        <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--pub-border);">
                            <a href="branches.php" class="pub-btn pub-btn-outline" style="padding:8px 14px;font-size:13px;"><i class="fa-solid fa-sitemap"></i> <?php echo t('all_branch_address'); ?></a>
                        </div>
                    <?php endif; ?>
                </div>
                <?php $cMap = !empty($inst['google_map']) ? map_embed_html($inst['google_map'], t('our_location_map')) : ''; if ($cMap !== ''): ?>
                <div class="pub-card" style="padding:0;overflow:hidden;height:280px;">
                    <?php echo $cMap; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <?php require __DIR__ . '/site_footer.php'; ?>
</body>
</html>
