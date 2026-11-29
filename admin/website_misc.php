<?php
// admin/website_misc.php - Website Module (Career List / Board Result / Useful Links / Social Media)
// একটাই ফাইলে চারটা সাব-মডিউল, sidebar এ website_career / website_board_result /
// website_useful_links / website_social — চারটা slug-ই এই ফাইলে আসে (admin/index.php এ ম্যাপ করা)।
// List view + Add/Edit view আলাদা — academic_session.php এর প্যাটার্ন অনুসরণ করে।

$wms_msg = $_SESSION['wms_msg'] ?? '';
$wms_err = $_SESSION['wms_err'] ?? '';
unset($_SESSION['wms_msg'], $_SESSION['wms_err']);

$active_tab = 'career';
if ($page === 'website_board_result') $active_tab = 'board_result';
if ($page === 'website_useful_links') $active_tab = 'useful_links';
if ($page === 'website_social') $active_tab = 'social';
if ($page === 'website_downloads') $active_tab = 'downloads';
if ($page === 'website_inquiries') $active_tab = 'inquiries';

$view = $_GET['view'] ?? 'list';

require_once __DIR__ . '/../config/website_downloads.php';
wd_ensure_schema($pdo);

// -----------------------------------------------------------
// টেবিল না থাকলে অটো তৈরি
// -----------------------------------------------------------
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS website_careers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        position_title VARCHAR(150) NOT NULL,
        department VARCHAR(150) NULL,
        deadline_date DATE NULL,
        description TEXT NULL,
        apply_link VARCHAR(255) NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS website_board_results (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(200) NOT NULL,
        exam_year VARCHAR(20) NOT NULL,
        result_link VARCHAR(255) NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS website_useful_links (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(150) NOT NULL,
        url VARCHAR(255) NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS website_social_media (
        id INT AUTO_INCREMENT PRIMARY KEY,
        platform VARCHAR(50) NOT NULL,
        url VARCHAR(255) NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

$social_platforms = ['Facebook', 'YouTube', 'Twitter / X', 'Instagram', 'LinkedIn', 'WhatsApp', 'TikTok', 'Other'];
$download_categories = wd_download_categories();

function wms_handle_download_upload(string $field): array
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null, 'name' => null, 'error' => null];
    }
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'name' => null, 'error' => 'ফাইল আপলোডে সমস্যা হয়েছে।'];
    }
    if ($file['size'] > 10 * 1024 * 1024) {
        return ['ok' => false, 'path' => null, 'name' => null, 'error' => 'ফাইলের সাইজ 10MB এর বেশি হওয়া যাবে না।'];
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed_mimes = [
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'webp' => ['image/webp'],
    ];
    if (!isset($allowed_mimes[$ext])) {
        return ['ok' => false, 'path' => null, 'name' => null, 'error' => 'শুধু PDF, DOC, DOCX, JPG, PNG বা WEBP ফাইল আপলোড করা যাবে।'];
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if (!in_array($mime, $allowed_mimes[$ext], true)) {
        return ['ok' => false, 'path' => null, 'name' => null, 'error' => 'ফাইলের প্রকৃত ফরম্যাট এক্সটেনশনের সাথে মিলছে না।'];
    }
    $upload_dir = tenant_upload_abs(__DIR__ . '/..', 'website/downloads');
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    $random_name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $upload_dir . $random_name)) {
        return ['ok' => false, 'path' => null, 'name' => null, 'error' => 'ফাইল সেভ করা যায়নি।'];
    }
    return [
        'ok'    => true,
        'path'  => tenant_upload_rel('website/downloads') . '/' . $random_name,
        'name'  => basename($file['name']),
        'error' => null,
    ];
}

function wms_delete_file(?string $relPath): void
{
    if (!$relPath || str_contains($relPath, '..')) {
        return;
    }
    $abs = __DIR__ . '/../' . ltrim($relPath, '/');
    if (is_file($abs)) {
        @unlink($abs);
    }
}

// -----------------------------------------------------------
// POST Handlers
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['wms_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=' . $page);
        exit();
    }

    // ---------- CAREER ----------
    if (isset($_POST['save_career'])) {
        $id       = (int) ($_POST['id'] ?? 0);
        $title    = trim($_POST['position_title'] ?? '');
        $dept     = trim($_POST['department'] ?? '');
        $deadline = trim($_POST['deadline_date'] ?? '');
        $desc     = trim($_POST['description'] ?? '');
        require_once __DIR__ . '/../config/html_security.php';
        $raw_link = trim($_POST['apply_link'] ?? '');
        $link     = $raw_link !== '' ? erp_safe_url($raw_link, true) : '';

        if ($raw_link !== '' && $link === '') {
            $_SESSION['wms_err'] = 'বৈধ http/https বা relative Apply লিংক দিন।';
            header('Location: index.php?page=website_career&view=' . ($id ? "edit&id=$id" : 'add'));
            exit();
        }
        if ($title === '') {
            $_SESSION['wms_err'] = 'পদের নাম আবশ্যক।';
            header('Location: index.php?page=website_career&view=' . ($id ? "edit&id=$id" : 'add'));
            exit();
        }
        if ($id > 0) {
            $pdo->prepare("UPDATE website_careers SET position_title=?, department=?, deadline_date=?, description=?, apply_link=? WHERE id=?")
                ->execute([$title, $dept ?: null, $deadline ?: null, $desc ?: null, $link ?: null, $id]);
            $_SESSION['wms_msg'] = 'নিয়োগ বিজ্ঞপ্তি আপডেট করা হয়েছে।';
            sec_log_activity($pdo, 'Website', 'Update', "ওয়েবসাইট Career বিজ্ঞপ্তি আপডেট করা হয়েছে: {$title}");
        } else {
            $pdo->prepare("INSERT INTO website_careers (position_title, department, deadline_date, description, apply_link) VALUES (?, ?, ?, ?, ?)")
                ->execute([$title, $dept ?: null, $deadline ?: null, $desc ?: null, $link ?: null]);
            $_SESSION['wms_msg'] = 'নিয়োগ বিজ্ঞপ্তি যোগ করা হয়েছে।';
            sec_log_activity($pdo, 'Website', 'Create', "ওয়েবসাইট Career বিজ্ঞপ্তি যুক্ত করা হয়েছে: {$title}");
        }
        header('Location: index.php?page=website_career');
        exit();
    } elseif (isset($_POST['toggle_career'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE website_careers SET is_active = NOT is_active WHERE id = ?")->execute([$id]);
        $_SESSION['wms_msg'] = 'স্ট্যাটাস বদলানো হয়েছে।';
    } elseif (isset($_POST['delete_career'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $del_career = $pdo->prepare("SELECT position_title FROM website_careers WHERE id = ?");
        $del_career->execute([$id]);
        $del_career_title = $del_career->fetchColumn();
        $pdo->prepare("DELETE FROM website_careers WHERE id = ?")->execute([$id]);
        $_SESSION['wms_msg'] = 'নিয়োগ বিজ্ঞপ্তি মুছে ফেলা হয়েছে।';
        sec_log_activity($pdo, 'Website', 'Delete', "ওয়েবসাইট Career বিজ্ঞপ্তি ডিলিট করা হয়েছে: " . ($del_career_title ?: "#$id"));
    }

    // ---------- BOARD RESULT ----------
    elseif (isset($_POST['save_board_result'])) {
        $id    = (int) ($_POST['id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $year  = trim($_POST['exam_year'] ?? '');
        require_once __DIR__ . '/../config/html_security.php';
        $link  = erp_safe_url(trim($_POST['result_link'] ?? ''), true);
        $sort  = (int) ($_POST['sort_order'] ?? 0);

        if ($title === '' || $year === '' || $link === '') {
            $_SESSION['wms_err'] = 'শিরোনাম, সাল ও লিংক আবশ্যক।';
            header('Location: index.php?page=website_board_result&view=' . ($id ? "edit&id=$id" : 'add'));
            exit();
        }
        if ($id > 0) {
            $pdo->prepare("UPDATE website_board_results SET title=?, exam_year=?, result_link=?, sort_order=? WHERE id=?")
                ->execute([$title, $year, $link, $sort, $id]);
            $_SESSION['wms_msg'] = 'বোর্ড রেজাল্ট আপডেট করা হয়েছে।';
            sec_log_activity($pdo, 'Website', 'Update', "ওয়েবসাইট Board Result আপডেট করা হয়েছে: {$title} ({$year})");
        } else {
            $pdo->prepare("INSERT INTO website_board_results (title, exam_year, result_link, sort_order) VALUES (?, ?, ?, ?)")
                ->execute([$title, $year, $link, $sort]);
            $_SESSION['wms_msg'] = 'বোর্ড রেজাল্ট যোগ করা হয়েছে।';
            sec_log_activity($pdo, 'Website', 'Create', "ওয়েবসাইট Board Result যুক্ত করা হয়েছে: {$title} ({$year})");
        }
        header('Location: index.php?page=website_board_result');
        exit();
    } elseif (isset($_POST['toggle_board_result'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE website_board_results SET is_active = NOT is_active WHERE id = ?")->execute([$id]);
        $_SESSION['wms_msg'] = 'স্ট্যাটাস বদলানো হয়েছে।';
    } elseif (isset($_POST['delete_board_result'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $del_board = $pdo->prepare("SELECT title FROM website_board_results WHERE id = ?");
        $del_board->execute([$id]);
        $del_board_title = $del_board->fetchColumn();
        $pdo->prepare("DELETE FROM website_board_results WHERE id = ?")->execute([$id]);
        $_SESSION['wms_msg'] = 'বোর্ড রেজাল্ট মুছে ফেলা হয়েছে।';
        sec_log_activity($pdo, 'Website', 'Delete', "ওয়েবসাইট Board Result ডিলিট করা হয়েছে: " . ($del_board_title ?: "#$id"));
    }

    // ---------- USEFUL LINKS ----------
    elseif (isset($_POST['save_useful_link'])) {
        $id    = (int) ($_POST['id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        require_once __DIR__ . '/../config/html_security.php';
        $url   = erp_safe_url(trim($_POST['url'] ?? ''), true);
        $sort  = (int) ($_POST['sort_order'] ?? 0);

        if ($title === '' || $url === '') {
            $_SESSION['wms_err'] = 'শিরোনাম ও লিংক আবশ্যক।';
            header('Location: index.php?page=website_useful_links&view=' . ($id ? "edit&id=$id" : 'add'));
            exit();
        }
        if ($id > 0) {
            $pdo->prepare("UPDATE website_useful_links SET title=?, url=?, sort_order=? WHERE id=?")
                ->execute([$title, $url, $sort, $id]);
            $_SESSION['wms_msg'] = 'লিংক আপডেট করা হয়েছে।';
            sec_log_activity($pdo, 'Website', 'Update', "ওয়েবসাইট Useful Link আপডেট করা হয়েছে: {$title}");
        } else {
            $pdo->prepare("INSERT INTO website_useful_links (title, url, sort_order) VALUES (?, ?, ?)")
                ->execute([$title, $url, $sort]);
            $_SESSION['wms_msg'] = 'লিংক যোগ করা হয়েছে।';
            sec_log_activity($pdo, 'Website', 'Create', "ওয়েবসাইট Useful Link যুক্ত করা হয়েছে: {$title}");
        }
        header('Location: index.php?page=website_useful_links');
        exit();
    } elseif (isset($_POST['toggle_useful_link'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE website_useful_links SET is_active = NOT is_active WHERE id = ?")->execute([$id]);
        $_SESSION['wms_msg'] = 'স্ট্যাটাস বদলানো হয়েছে।';
    } elseif (isset($_POST['delete_useful_link'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $del_link = $pdo->prepare("SELECT title FROM website_useful_links WHERE id = ?");
        $del_link->execute([$id]);
        $del_link_title = $del_link->fetchColumn();
        $pdo->prepare("DELETE FROM website_useful_links WHERE id = ?")->execute([$id]);
        $_SESSION['wms_msg'] = 'লিংক মুছে ফেলা হয়েছে।';
        sec_log_activity($pdo, 'Website', 'Delete', "ওয়েবসাইট Useful Link ডিলিট করা হয়েছে: " . ($del_link_title ?: "#$id"));
    }

    // ---------- SOCIAL MEDIA ----------
    elseif (isset($_POST['save_social'])) {
        $id       = (int) ($_POST['id'] ?? 0);
        $platform = trim($_POST['platform'] ?? '');
        require_once __DIR__ . '/../config/html_security.php';
        $url      = erp_safe_url(trim($_POST['url'] ?? ''), false);
        $sort     = (int) ($_POST['sort_order'] ?? 0);

        if ($platform === '' || $url === '') {
            $_SESSION['wms_err'] = 'প্ল্যাটফর্ম ও লিংক আবশ্যক।';
            header('Location: index.php?page=website_social&view=' . ($id ? "edit&id=$id" : 'add'));
            exit();
        }
        if ($id > 0) {
            $pdo->prepare("UPDATE website_social_media SET platform=?, url=?, sort_order=? WHERE id=?")
                ->execute([$platform, $url, $sort, $id]);
            $_SESSION['wms_msg'] = 'সোশ্যাল মিডিয়া লিংক আপডেট করা হয়েছে।';
            sec_log_activity($pdo, 'Website', 'Update', "ওয়েবসাইট Social Media লিংক আপডেট করা হয়েছে: {$platform}");
        } else {
            $pdo->prepare("INSERT INTO website_social_media (platform, url, sort_order) VALUES (?, ?, ?)")
                ->execute([$platform, $url, $sort]);
            $_SESSION['wms_msg'] = 'সোশ্যাল মিডিয়া লিংক যোগ করা হয়েছে।';
            sec_log_activity($pdo, 'Website', 'Create', "ওয়েবসাইট Social Media লিংক যুক্ত করা হয়েছে: {$platform}");
        }
        header('Location: index.php?page=website_social');
        exit();
    } elseif (isset($_POST['toggle_social'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE website_social_media SET is_active = NOT is_active WHERE id = ?")->execute([$id]);
        $_SESSION['wms_msg'] = 'স্ট্যাটাস বদলানো হয়েছে।';
    } elseif (isset($_POST['delete_social'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $del_social = $pdo->prepare("SELECT platform FROM website_social_media WHERE id = ?");
        $del_social->execute([$id]);
        $del_social_platform = $del_social->fetchColumn();
        $pdo->prepare("DELETE FROM website_social_media WHERE id = ?")->execute([$id]);
        $_SESSION['wms_msg'] = 'সোশ্যাল মিডিয়া লিংক মুছে ফেলা হয়েছে।';
        sec_log_activity($pdo, 'Website', 'Delete', "ওয়েবসাইট Social Media লিংক ডিলিট করা হয়েছে: " . ($del_social_platform ?: "#$id"));
    }

    // ---------- DOWNLOADS / SYLLABUS ----------
    elseif (isset($_POST['save_download'])) {
        $id       = (int) ($_POST['id'] ?? 0);
        $category = $_POST['category'] ?? 'Syllabus';
        if (!isset($download_categories[$category])) {
            $category = 'Other';
        }
        $class_id = (int) ($_POST['class_id'] ?? 0);
        $class_id = $class_id > 0 ? $class_id : null;
        $title    = trim($_POST['title'] ?? '');
        $desc     = trim($_POST['description'] ?? '');
        $pub_date = trim($_POST['publish_date'] ?? '') ?: date('Y-m-d');
        $sort     = (int) ($_POST['sort_order'] ?? 0);
        require_once __DIR__ . '/../config/html_security.php';
        $raw_ext  = trim($_POST['external_url'] ?? '');
        $ext_url  = $raw_ext !== '' ? erp_safe_url($raw_ext, true) : '';

        if ($raw_ext !== '' && $ext_url === '') {
            $_SESSION['wms_err'] = 'বৈধ http/https বা relative URL দিন।';
            header('Location: index.php?page=website_downloads&view=' . ($id ? "edit&id=$id" : 'add'));
            exit();
        }
        if ($title === '') {
            $_SESSION['wms_err'] = 'ডকুমেন্টের শিরোনাম আবশ্যক।';
            header('Location: index.php?page=website_downloads&view=' . ($id ? "edit&id=$id" : 'add'));
            exit();
        }
        $up = wms_handle_download_upload('download_file');
        if (!$up['ok']) {
            $_SESSION['wms_err'] = $up['error'];
            header('Location: index.php?page=website_downloads&view=' . ($id ? "edit&id=$id" : 'add'));
            exit();
        }

        if ($id > 0) {
            if ($up['path']) {
                $oldStmt = $pdo->prepare("SELECT file_path FROM website_downloads WHERE id = ?");
                $oldStmt->execute([$id]);
                $oldPath = $oldStmt->fetchColumn();
                $pdo->prepare("UPDATE website_downloads SET category=?, class_id=?, title=?, description=?, file_path=?, file_name=?, external_url=?, publish_date=?, sort_order=? WHERE id=?")
                    ->execute([$category, $class_id, $title, $desc ?: null, $up['path'], $up['name'], $ext_url ?: null, $pub_date, $sort, $id]);
                if ($oldPath) wms_delete_file($oldPath);
            } else {
                $pdo->prepare("UPDATE website_downloads SET category=?, class_id=?, title=?, description=?, external_url=?, publish_date=?, sort_order=? WHERE id=?")
                    ->execute([$category, $class_id, $title, $desc ?: null, $ext_url ?: null, $pub_date, $sort, $id]);
            }
            $_SESSION['wms_msg'] = 'ডকুমেন্ট আপডেট করা হয়েছে।';
            sec_log_activity($pdo, 'Website', 'Update', "ওয়েবসাইট Download আপডেট করা হয়েছে: {$title}");
        } else {
            if (!$up['path'] && $ext_url === '') {
                $_SESSION['wms_err'] = 'ফাইল আপলোড করুন অথবা এক্সটার্নাল URL দিন।';
                header('Location: index.php?page=website_downloads&view=add');
                exit();
            }
            $pdo->prepare("INSERT INTO website_downloads (category, class_id, title, description, file_path, file_name, external_url, publish_date, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$category, $class_id, $title, $desc ?: null, $up['path'], $up['name'], $ext_url ?: null, $pub_date, $sort]);
            $_SESSION['wms_msg'] = 'ডকুমেন্ট যোগ করা হয়েছে।';
            sec_log_activity($pdo, 'Website', 'Create', "ওয়েবসাইট Download যুক্ত করা হয়েছে: {$title}");
        }
        header('Location: index.php?page=website_downloads');
        exit();
    } elseif (isset($_POST['toggle_download'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE website_downloads SET is_active = NOT is_active WHERE id = ?")->execute([$id]);
        $_SESSION['wms_msg'] = 'ডকুমেন্টের স্ট্যাটাস বদলানো হয়েছে।';
    } elseif (isset($_POST['delete_download'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $oldStmt = $pdo->prepare("SELECT title, file_path FROM website_downloads WHERE id = ?");
        $oldStmt->execute([$id]);
        $oldRow = $oldStmt->fetch();
        $pdo->prepare("DELETE FROM website_downloads WHERE id = ?")->execute([$id]);
        if ($oldRow && !empty($oldRow['file_path'])) wms_delete_file($oldRow['file_path']);
        $_SESSION['wms_msg'] = 'ডকুমেন্ট মুছে ফেলা হয়েছে।';
        sec_log_activity($pdo, 'Website', 'Delete', "ওয়েবসাইট Download ডিলিট করা হয়েছে: " . ($oldRow['title'] ?? "#$id"));
    }

    // ---------- CONTACT INQUIRIES ----------
    elseif (isset($_POST['toggle_inquiry_read'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE website_inquiries SET is_read = NOT is_read WHERE id = ?")->execute([$id]);
        $_SESSION['wms_msg'] = 'বার্তার স্ট্যাটাস আপডেট করা হয়েছে।';
    } elseif (isset($_POST['delete_inquiry'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM website_inquiries WHERE id = ?")->execute([$id]);
        $_SESSION['wms_msg'] = 'বার্তা মুছে ফেলা হয়েছে।';
        sec_log_activity($pdo, 'Website', 'Delete', "ওয়েবসাইট Contact Inquiry ডিলিট করা হয়েছে: #$id");
    }

    header('Location: index.php?page=' . $page);
    exit();
}

function wmsv($val): string { return htmlspecialchars((string)($val ?? ''), ENT_QUOTES, 'UTF-8'); }
?>

<div class="card-custom">
    <h4 class="fw-bold mb-4 text-dark"><i class="fa-solid fa-globe"></i> Website Module</h4>


    <!-- সারিওয়ারি Delete বাটন আগে প্রতিটা নিজের ছোট্ট &lt;form&gt;-এ মোড়ানো ছিল, আর সেই ফর্মগুলো
         থাকত নিচের টেবিলটা মোড়ানো GET ফিল্টার ফর্মের ভেতরে — অর্থাৎ ফর্মের ভেতরে ফর্ম। HTML-এ
         নেস্টেড &lt;form&gt; বৈধ না, তাই ব্রাউজার ভেতরের ফর্মটাকে বাতিল করে তার ইনপুট/বাটনগুলো
         বাইরের GET ফিল্টার ফর্মেই বসিয়ে দিত। ফলে Delete-এ ক্লিক করলে আসল POST ডিলিট রিকোয়েস্টের
         বদলে ফিল্টার ফর্মটাই (GET, action=index.php) সাবমিট হয়ে যেত — কিছুই ডিলিট হতো না।
         সমাধানঃ একটামাত্র শেয়ার্ড হিডেন ফর্ম, GET ফিল্টার ফর্মের বাইরে রাখা — প্রতিটা Delete
         বাটন এখন আলাদা ফর্ম না বানিয়ে শুধু এটাকেই JS দিয়ে সাবমিট করে। -->
    <form method="POST" id="wcRowActionForm" style="display:none">
        <input type="hidden" name="csrf_token" id="wcRowActionCsrf" value="<?php echo htmlspecialchars(csrf_token()); ?>">
        <input type="hidden" name="id" id="wcRowActionId" value="">
    </form>
    <script>
    function wcRowAction(url, field, id, confirmMsg) {
        if (confirmMsg && !window.confirm(confirmMsg)) return false;
        var f = document.getElementById('wcRowActionForm');
        f.setAttribute('action', url);
        document.getElementById('wcRowActionId').value = id;
        var old = f.querySelector('input[data-dyn-field]');
        if (old) old.parentNode.removeChild(old);
        var fld = document.createElement('input');
        fld.type = 'hidden'; fld.name = field; fld.value = '1'; fld.setAttribute('data-dyn-field', '1');
        f.appendChild(fld);
        f.submit();
        return false;
    }
    </script>
    <?php if ($wms_msg): ?>
        <div class="alert alert-success py-2"><?php echo htmlspecialchars($wms_msg); ?></div>
    <?php endif; ?>
    <?php if ($wms_err): ?>
        <div class="alert alert-danger py-2"><?php echo htmlspecialchars($wms_err); ?></div>
    <?php endif; ?>

    <?php
    require_once __DIR__ . '/../config/website_templates.php';
    $wmsc_theme = wt_resolve_state($pdo)['active_theme'];
    $wmsc_tab_feat = [
        'downloads'    => 'downloads',
        'board_result' => 'board_results',
        'career'       => 'careers',
        'useful_links' => 'useful_links',
        'social'       => 'social',
    ];
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($wmsc_tab_feat[$active_tab]) && !wt_template_has($wmsc_theme, $wmsc_tab_feat[$active_tab])) {
        $active_tab = 'inquiries';
        foreach ($wmsc_tab_feat as $tk => $fk) {
            if (wt_template_has($wmsc_theme, $fk)) {
                $active_tab = $tk;
                break;
            }
        }
    }
    ?>
    <ul class="nav nav-tabs mb-4">
        <?php if (wt_template_has($wmsc_theme, 'downloads')): ?>
        <li class="nav-item"><a class="nav-link <?php echo $active_tab === 'downloads' ? 'active fw-bold' : ''; ?>" href="index.php?page=website_downloads">Downloads &amp; Syllabus</a></li>
        <?php endif; ?>
        <?php if (wt_template_has($wmsc_theme, 'board_results')): ?>
        <li class="nav-item"><a class="nav-link <?php echo $active_tab === 'board_result' ? 'active fw-bold' : ''; ?>" href="index.php?page=website_board_result">Board Result</a></li>
        <?php endif; ?>
        <?php if (wt_template_has($wmsc_theme, 'careers')): ?>
        <li class="nav-item"><a class="nav-link <?php echo $active_tab === 'career' ? 'active fw-bold' : ''; ?>" href="index.php?page=website_career">Career List</a></li>
        <?php endif; ?>
        <?php if (wt_template_has($wmsc_theme, 'useful_links')): ?>
        <li class="nav-item"><a class="nav-link <?php echo $active_tab === 'useful_links' ? 'active fw-bold' : ''; ?>" href="index.php?page=website_useful_links">Useful Links</a></li>
        <?php endif; ?>
        <?php if (wt_template_has($wmsc_theme, 'social')): ?>
        <li class="nav-item"><a class="nav-link <?php echo $active_tab === 'social' ? 'active fw-bold' : ''; ?>" href="index.php?page=website_social">Social Media</a></li>
        <?php endif; ?>
        <li class="nav-item"><a class="nav-link <?php echo $active_tab === 'inquiries' ? 'active fw-bold' : ''; ?>" href="index.php?page=website_inquiries">Contact Inquiries</a></li>
    </ul>

    <?php // ============================== CAREER ============================== ?>
    <?php if ($active_tab === 'career'): ?>
        <?php if ($view === 'add' || $view === 'edit'):
            $d = ['id' => 0, 'position_title' => '', 'department' => '', 'deadline_date' => '', 'description' => '', 'apply_link' => ''];
            if ($view === 'edit') {
                $stmt = $pdo->prepare("SELECT * FROM website_careers WHERE id = ?");
                $stmt->execute([(int) ($_GET['id'] ?? 0)]);
                $row = $stmt->fetch();
                if ($row) $d = $row;
            }
        ?>
            <div class="bg-warning bg-opacity-75 p-2 mb-4" style="width:40px;border-radius:4px;"><i class="fa-solid fa-briefcase text-white"></i></div>
            <form method="POST" action="index.php?page=website_career">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Position Title <span class="text-danger">*</span></label>
                    <div class="col-sm-6"><input type="text" name="position_title" class="form-control" value="<?php echo wmsv($d['position_title']); ?>" required></div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Department</label>
                    <div class="col-sm-6"><input type="text" name="department" class="form-control" value="<?php echo wmsv($d['department']); ?>"></div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Application Deadline</label>
                    <div class="col-sm-6"><input type="date" name="deadline_date" class="form-control" value="<?php echo wmsv($d['deadline_date']); ?>"></div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Description</label>
                    <div class="col-sm-6"><textarea name="description" class="form-control" rows="3"><?php echo wmsv($d['description']); ?></textarea></div>
                </div>
                <div class="row mb-4 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Apply Link (ঐচ্ছিক)</label>
                    <div class="col-sm-6"><input type="text" name="apply_link" class="form-control" placeholder="mailto: অথবা ফর্ম লিংক" value="<?php echo wmsv($d['apply_link']); ?>"></div>
                </div>
                <hr>
                <div class="row">
                    <div class="col-sm-6 offset-sm-3">
                        <?php if (perm_action_allowed($pdo, 'website_career', $view === 'edit' ? 'edit' : 'add')): ?>
                        <button type="submit" name="save_career" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;"><?php echo $view === 'edit' ? 'Update' : 'Create'; ?></button>
                        <?php endif; ?>
                        <a href="index.php?page=website_career" class="btn btn-danger px-4 fw-bold ms-2">Cancel</a>
                    </div>
                </div>
            </form>
        <?php else:
            $f_title  = trim($_GET['f_title'] ?? '');
            $f_status = $_GET['f_status'] ?? 'All';
            $where = []; $params = [];
            if ($f_title !== '') { $where[] = 'position_title LIKE ?'; $params[] = "%$f_title%"; }
            if ($f_status !== 'All') { $where[] = 'is_active = ?'; $params[] = $f_status === 'Active' ? 1 : 0; }
            $sql = "SELECT * FROM website_careers"; if ($where) $sql .= " WHERE " . implode(' AND ', $where);
            $sql .= " ORDER BY id DESC";
            $stmt = $pdo->prepare($sql); $stmt->execute($params);
            $careers = $stmt->fetchAll();
        ?>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <?php if (perm_can_add($pdo, 'website_career')): ?>
                <a href="index.php?page=website_career&view=add" class="btn btn-success"><i class="fa-solid fa-plus"></i></a>
                <?php else: ?><span></span><?php endif; ?>
                <span class="text-muted small">Showing 1-<?php echo count($careers); ?> of <?php echo count($careers); ?> item.</span>
            </div>
            <form method="GET" action="index.php">
                <input type="hidden" name="page" value="website_career">
                <div class="table-responsive">
                    <table class="table table-bordered align-middle">
                        <thead class="table-light">
                            <tr><th>Srl.</th><th>Position</th><th>Department</th><th>Deadline</th><th>Status</th><th>Actions</th></tr>
                            <tr>
                                <th></th>
                                <th><input type="text" name="f_title" class="form-control form-control-sm" value="<?php echo wmsv($f_title); ?>"></th>
                                <th></th><th></th>
                                <th>
                                    <select name="f_status" class="form-select form-select-sm" onchange="this.form.submit()">
                                        <option value="All" <?php echo $f_status === 'All' ? 'selected' : ''; ?>>All</option>
                                        <option value="Active" <?php echo $f_status === 'Active' ? 'selected' : ''; ?>>Active</option>
                                        <option value="Hidden" <?php echo $f_status === 'Hidden' ? 'selected' : ''; ?>>Hidden</option>
                                    </select>
                                </th>
                                <th><button type="submit" class="btn btn-sm btn-outline-primary">Filter</button></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($careers): $srl = 1; foreach ($careers as $c): $csrf = htmlspecialchars(csrf_token()); ?>
                                <tr>
                                    <td><?php echo $srl++; ?></td>
                                    <td class="fw-bold"><?php echo wmsv($c['position_title']); ?></td>
                                    <td class="small text-muted"><?php echo wmsv($c['department']); ?></td>
                                    <td class="small text-muted"><?php echo wmsv($c['deadline_date']); ?></td>
                                    <td><?php echo $c['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Hidden</span>'; ?></td>
                                    <td class="text-nowrap">
                                        <?php if (perm_can_edit($pdo, 'website_career')): ?>
                                        <button type="button" class="btn btn-sm <?php echo $c['is_active'] ? 'btn-outline-warning' : 'btn-outline-success'; ?>" title="<?php echo $c['is_active'] ? 'Hide' : 'Show'; ?>" onclick="return wcRowAction('index.php?page=website_career', 'toggle_career', <?php echo (int) $c['id']; ?>, '');"><i class="fa-solid <?php echo $c['is_active'] ? 'fa-eye-slash' : 'fa-eye'; ?>"></i></button>
                                        <a href="index.php?page=website_career&view=edit&id=<?php echo (int) $c['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                        <?php endif; ?>
                                        <?php if (perm_can_delete($pdo, 'website_career')): ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return wcRowAction('index.php?page=website_career', 'delete_career', <?php echo (int) $c['id']; ?>, 'মুছে ফেলবেন?');"><i class="fa-solid fa-trash"></i></button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="6" class="text-center text-muted py-3">No job posts found</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </form>
        <?php endif; ?>
    <?php endif; ?>

    <?php // ============================== BOARD RESULT ============================== ?>
    <?php if ($active_tab === 'board_result'): ?>
        <?php if ($view === 'add' || $view === 'edit'):
            $d = ['id' => 0, 'title' => '', 'exam_year' => '', 'result_link' => '', 'sort_order' => 0];
            if ($view === 'edit') {
                $stmt = $pdo->prepare("SELECT * FROM website_board_results WHERE id = ?");
                $stmt->execute([(int) ($_GET['id'] ?? 0)]);
                $row = $stmt->fetch();
                if ($row) $d = $row;
            }
        ?>
            <div class="bg-warning bg-opacity-75 p-2 mb-4" style="width:40px;border-radius:4px;"><i class="fa-solid fa-award text-white"></i></div>
            <form method="POST" action="index.php?page=website_board_result">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Title <span class="text-danger">*</span></label>
                    <div class="col-sm-6"><input type="text" name="title" class="form-control" placeholder="যেমন: SSC Result 2026" value="<?php echo wmsv($d['title']); ?>" required></div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Exam Year <span class="text-danger">*</span></label>
                    <div class="col-sm-6"><input type="text" name="exam_year" class="form-control" placeholder="2026" value="<?php echo wmsv($d['exam_year']); ?>" required></div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Result Link <span class="text-danger">*</span></label>
                    <div class="col-sm-6"><input type="text" name="result_link" class="form-control" placeholder="https://eboardresults.com/..." value="<?php echo wmsv($d['result_link']); ?>" required></div>
                </div>
                <div class="row mb-4 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Sort Order</label>
                    <div class="col-sm-6"><input type="number" name="sort_order" class="form-control" value="<?php echo (int) $d['sort_order']; ?>"></div>
                </div>
                <hr>
                <div class="row">
                    <div class="col-sm-6 offset-sm-3">
                        <?php if (perm_action_allowed($pdo, 'website_board_result', $view === 'edit' ? 'edit' : 'add')): ?>
                        <button type="submit" name="save_board_result" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;"><?php echo $view === 'edit' ? 'Update' : 'Create'; ?></button>
                        <?php endif; ?>
                        <a href="index.php?page=website_board_result" class="btn btn-danger px-4 fw-bold ms-2">Cancel</a>
                    </div>
                </div>
            </form>
        <?php else:
            $f_title  = trim($_GET['f_title'] ?? '');
            $f_status = $_GET['f_status'] ?? 'All';
            $where = []; $params = [];
            if ($f_title !== '') { $where[] = 'title LIKE ?'; $params[] = "%$f_title%"; }
            if ($f_status !== 'All') { $where[] = 'is_active = ?'; $params[] = $f_status === 'Active' ? 1 : 0; }
            $sql = "SELECT * FROM website_board_results"; if ($where) $sql .= " WHERE " . implode(' AND ', $where);
            $sql .= " ORDER BY sort_order ASC, id DESC";
            $stmt = $pdo->prepare($sql); $stmt->execute($params);
            $board_results = $stmt->fetchAll();
        ?>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <?php if (perm_can_add($pdo, 'website_board_result')): ?>
                <a href="index.php?page=website_board_result&view=add" class="btn btn-success"><i class="fa-solid fa-plus"></i></a>
                <?php else: ?><span></span><?php endif; ?>
                <span class="text-muted small">Showing 1-<?php echo count($board_results); ?> of <?php echo count($board_results); ?> item.</span>
            </div>
            <form method="GET" action="index.php">
                <input type="hidden" name="page" value="website_board_result">
                <div class="table-responsive">
                    <table class="table table-bordered align-middle">
                        <thead class="table-light">
                            <tr><th>Srl.</th><th>Title</th><th>Year</th><th>Link</th><th>Status</th><th>Actions</th></tr>
                            <tr>
                                <th></th>
                                <th><input type="text" name="f_title" class="form-control form-control-sm" value="<?php echo wmsv($f_title); ?>"></th>
                                <th></th><th></th>
                                <th>
                                    <select name="f_status" class="form-select form-select-sm" onchange="this.form.submit()">
                                        <option value="All" <?php echo $f_status === 'All' ? 'selected' : ''; ?>>All</option>
                                        <option value="Active" <?php echo $f_status === 'Active' ? 'selected' : ''; ?>>Active</option>
                                        <option value="Hidden" <?php echo $f_status === 'Hidden' ? 'selected' : ''; ?>>Hidden</option>
                                    </select>
                                </th>
                                <th><button type="submit" class="btn btn-sm btn-outline-primary">Filter</button></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($board_results): $srl = 1; foreach ($board_results as $b): $csrf = htmlspecialchars(csrf_token()); ?>
                                <tr>
                                    <td><?php echo $srl++; ?></td>
                                    <td><?php echo wmsv($b['title']); ?></td>
                                    <td><?php echo wmsv($b['exam_year']); ?></td>
                                    <td class="small text-truncate" style="max-width:200px;"><a href="<?php echo wmsv($b['result_link']); ?>" target="_blank"><?php echo wmsv($b['result_link']); ?></a></td>
                                    <td><?php echo $b['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Hidden</span>'; ?></td>
                                    <td class="text-nowrap">
                                        <?php if (perm_can_edit($pdo, 'website_board_result')): ?>
                                        <button type="button" class="btn btn-sm <?php echo $b['is_active'] ? 'btn-outline-warning' : 'btn-outline-success'; ?>" title="<?php echo $b['is_active'] ? 'Hide' : 'Show'; ?>" onclick="return wcRowAction('index.php?page=website_board_result', 'toggle_board_result', <?php echo (int) $b['id']; ?>, '');"><i class="fa-solid <?php echo $b['is_active'] ? 'fa-eye-slash' : 'fa-eye'; ?>"></i></button>
                                        <a href="index.php?page=website_board_result&view=edit&id=<?php echo (int) $b['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                        <?php endif; ?>
                                        <?php if (perm_can_delete($pdo, 'website_board_result')): ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return wcRowAction('index.php?page=website_board_result', 'delete_board_result', <?php echo (int) $b['id']; ?>, 'মুছে ফেলবেন?');"><i class="fa-solid fa-trash"></i></button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="6" class="text-center text-muted py-3">No board results found</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </form>
        <?php endif; ?>
    <?php endif; ?>

    <?php // ============================== USEFUL LINKS ============================== ?>
    <?php if ($active_tab === 'useful_links'): ?>
        <?php if ($view === 'add' || $view === 'edit'):
            $d = ['id' => 0, 'title' => '', 'url' => '', 'sort_order' => 0];
            if ($view === 'edit') {
                $stmt = $pdo->prepare("SELECT * FROM website_useful_links WHERE id = ?");
                $stmt->execute([(int) ($_GET['id'] ?? 0)]);
                $row = $stmt->fetch();
                if ($row) $d = $row;
            }
        ?>
            <div class="bg-warning bg-opacity-75 p-2 mb-4" style="width:40px;border-radius:4px;"><i class="fa-solid fa-link text-white"></i></div>
            <form method="POST" action="index.php?page=website_useful_links">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Title <span class="text-danger">*</span></label>
                    <div class="col-sm-6"><input type="text" name="title" class="form-control" placeholder="যেমন: Ministry of Education" value="<?php echo wmsv($d['title']); ?>" required></div>
                </div>
                <div class="row mb-4 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">URL <span class="text-danger">*</span></label>
                    <div class="col-sm-6"><input type="text" name="url" class="form-control" placeholder="https://moedu.gov.bd" value="<?php echo wmsv($d['url']); ?>" required></div>
                </div>
                <div class="row mb-4 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Sort Order</label>
                    <div class="col-sm-6"><input type="number" name="sort_order" class="form-control" value="<?php echo (int) $d['sort_order']; ?>"></div>
                </div>
                <hr>
                <div class="row">
                    <div class="col-sm-6 offset-sm-3">
                        <?php if (perm_action_allowed($pdo, 'website_useful_links', $view === 'edit' ? 'edit' : 'add')): ?>
                        <button type="submit" name="save_useful_link" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;"><?php echo $view === 'edit' ? 'Update' : 'Create'; ?></button>
                        <?php endif; ?>
                        <a href="index.php?page=website_useful_links" class="btn btn-danger px-4 fw-bold ms-2">Cancel</a>
                    </div>
                </div>
            </form>
        <?php else:
            $f_title  = trim($_GET['f_title'] ?? '');
            $f_status = $_GET['f_status'] ?? 'All';
            $where = []; $params = [];
            if ($f_title !== '') { $where[] = 'title LIKE ?'; $params[] = "%$f_title%"; }
            if ($f_status !== 'All') { $where[] = 'is_active = ?'; $params[] = $f_status === 'Active' ? 1 : 0; }
            $sql = "SELECT * FROM website_useful_links"; if ($where) $sql .= " WHERE " . implode(' AND ', $where);
            $sql .= " ORDER BY sort_order ASC, id ASC";
            $stmt = $pdo->prepare($sql); $stmt->execute($params);
            $useful_links = $stmt->fetchAll();
        ?>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <?php if (perm_can_add($pdo, 'website_useful_links')): ?>
                <a href="index.php?page=website_useful_links&view=add" class="btn btn-success"><i class="fa-solid fa-plus"></i></a>
                <?php else: ?><span></span><?php endif; ?>
                <span class="text-muted small">Showing 1-<?php echo count($useful_links); ?> of <?php echo count($useful_links); ?> item.</span>
            </div>
            <form method="GET" action="index.php">
                <input type="hidden" name="page" value="website_useful_links">
                <div class="table-responsive">
                    <table class="table table-bordered align-middle">
                        <thead class="table-light">
                            <tr><th>Srl.</th><th>Title</th><th>URL</th><th>Order</th><th>Status</th><th>Actions</th></tr>
                            <tr>
                                <th></th>
                                <th><input type="text" name="f_title" class="form-control form-control-sm" value="<?php echo wmsv($f_title); ?>"></th>
                                <th></th><th></th>
                                <th>
                                    <select name="f_status" class="form-select form-select-sm" onchange="this.form.submit()">
                                        <option value="All" <?php echo $f_status === 'All' ? 'selected' : ''; ?>>All</option>
                                        <option value="Active" <?php echo $f_status === 'Active' ? 'selected' : ''; ?>>Active</option>
                                        <option value="Hidden" <?php echo $f_status === 'Hidden' ? 'selected' : ''; ?>>Hidden</option>
                                    </select>
                                </th>
                                <th><button type="submit" class="btn btn-sm btn-outline-primary">Filter</button></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($useful_links): $srl = 1; foreach ($useful_links as $l): $csrf = htmlspecialchars(csrf_token()); ?>
                                <tr>
                                    <td><?php echo $srl++; ?></td>
                                    <td><?php echo wmsv($l['title']); ?></td>
                                    <td class="small text-truncate" style="max-width:200px;"><a href="<?php echo wmsv($l['url']); ?>" target="_blank"><?php echo wmsv($l['url']); ?></a></td>
                                    <td><?php echo (int)$l['sort_order']; ?></td>
                                    <td><?php echo $l['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Hidden</span>'; ?></td>
                                    <td class="text-nowrap">
                                        <?php if (perm_can_edit($pdo, 'website_useful_links')): ?>
                                        <button type="button" class="btn btn-sm <?php echo $l['is_active'] ? 'btn-outline-warning' : 'btn-outline-success'; ?>" title="<?php echo $l['is_active'] ? 'Hide' : 'Show'; ?>" onclick="return wcRowAction('index.php?page=website_useful_links', 'toggle_useful_link', <?php echo (int) $l['id']; ?>, '');"><i class="fa-solid <?php echo $l['is_active'] ? 'fa-eye-slash' : 'fa-eye'; ?>"></i></button>
                                        <a href="index.php?page=website_useful_links&view=edit&id=<?php echo (int) $l['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                        <?php endif; ?>
                                        <?php if (perm_can_delete($pdo, 'website_useful_links')): ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return wcRowAction('index.php?page=website_useful_links', 'delete_useful_link', <?php echo (int) $l['id']; ?>, 'মুছে ফেলবেন?');"><i class="fa-solid fa-trash"></i></button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="6" class="text-center text-muted py-3">No links found</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </form>
        <?php endif; ?>
    <?php endif; ?>

    <?php // ============================== SOCIAL MEDIA ============================== ?>
    <?php if ($active_tab === 'social'): ?>
        <?php if ($view === 'add' || $view === 'edit'):
            $d = ['id' => 0, 'platform' => '', 'url' => '', 'sort_order' => 0];
            if ($view === 'edit') {
                $stmt = $pdo->prepare("SELECT * FROM website_social_media WHERE id = ?");
                $stmt->execute([(int) ($_GET['id'] ?? 0)]);
                $row = $stmt->fetch();
                if ($row) $d = $row;
            }
        ?>
            <div class="bg-warning bg-opacity-75 p-2 mb-4" style="width:40px;border-radius:4px;"><i class="fa-solid fa-share-nodes text-white"></i></div>
            <form method="POST" action="index.php?page=website_social">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Platform <span class="text-danger">*</span></label>
                    <div class="col-sm-6">
                        <select name="platform" class="form-select" required>
                            <option value="">-- বাছাই করুন --</option>
                            <?php foreach ($social_platforms as $sp): ?>
                                <option value="<?php echo wmsv($sp); ?>" <?php echo $d['platform'] === $sp ? 'selected' : ''; ?>><?php echo wmsv($sp); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row mb-4 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Profile / Page URL <span class="text-danger">*</span></label>
                    <div class="col-sm-6"><input type="text" name="url" class="form-control" placeholder="https://facebook.com/yourschool" value="<?php echo wmsv($d['url']); ?>" required></div>
                </div>
                <div class="row mb-4 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Sort Order</label>
                    <div class="col-sm-6"><input type="number" name="sort_order" class="form-control" value="<?php echo (int) $d['sort_order']; ?>"></div>
                </div>
                <hr>
                <div class="row">
                    <div class="col-sm-6 offset-sm-3">
                        <?php if (perm_action_allowed($pdo, 'website_social', $view === 'edit' ? 'edit' : 'add')): ?>
                        <button type="submit" name="save_social" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;"><?php echo $view === 'edit' ? 'Update' : 'Create'; ?></button>
                        <?php endif; ?>
                        <a href="index.php?page=website_social" class="btn btn-danger px-4 fw-bold ms-2">Cancel</a>
                    </div>
                </div>
            </form>
        <?php else:
            $f_platform = $_GET['f_platform'] ?? 'All';
            $f_status   = $_GET['f_status'] ?? 'All';
            $where = []; $params = [];
            if ($f_platform !== 'All') { $where[] = 'platform = ?'; $params[] = $f_platform; }
            if ($f_status !== 'All') { $where[] = 'is_active = ?'; $params[] = $f_status === 'Active' ? 1 : 0; }
            $sql = "SELECT * FROM website_social_media"; if ($where) $sql .= " WHERE " . implode(' AND ', $where);
            $sql .= " ORDER BY sort_order ASC, id ASC";
            $stmt = $pdo->prepare($sql); $stmt->execute($params);
            $social_media = $stmt->fetchAll();
        ?>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <?php if (perm_can_add($pdo, 'website_social')): ?>
                <a href="index.php?page=website_social&view=add" class="btn btn-success"><i class="fa-solid fa-plus"></i></a>
                <?php else: ?><span></span><?php endif; ?>
                <span class="text-muted small">Showing 1-<?php echo count($social_media); ?> of <?php echo count($social_media); ?> item.</span>
            </div>
            <form method="GET" action="index.php">
                <input type="hidden" name="page" value="website_social">
                <div class="table-responsive">
                    <table class="table table-bordered align-middle">
                        <thead class="table-light">
                            <tr><th>Srl.</th><th>Platform</th><th>URL</th><th>Order</th><th>Status</th><th>Actions</th></tr>
                            <tr>
                                <th></th>
                                <th>
                                    <select name="f_platform" class="form-select form-select-sm" onchange="this.form.submit()">
                                        <option value="All" <?php echo $f_platform === 'All' ? 'selected' : ''; ?>>All</option>
                                        <?php foreach ($social_platforms as $sp): ?>
                                            <option value="<?php echo wmsv($sp); ?>" <?php echo $f_platform === $sp ? 'selected' : ''; ?>><?php echo wmsv($sp); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </th>
                                <th></th><th></th>
                                <th>
                                    <select name="f_status" class="form-select form-select-sm" onchange="this.form.submit()">
                                        <option value="All" <?php echo $f_status === 'All' ? 'selected' : ''; ?>>All</option>
                                        <option value="Active" <?php echo $f_status === 'Active' ? 'selected' : ''; ?>>Active</option>
                                        <option value="Hidden" <?php echo $f_status === 'Hidden' ? 'selected' : ''; ?>>Hidden</option>
                                    </select>
                                </th>
                                <th><button type="submit" class="btn btn-sm btn-outline-primary">Filter</button></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($social_media): $srl = 1; foreach ($social_media as $s): $csrf = htmlspecialchars(csrf_token()); ?>
                                <tr>
                                    <td><?php echo $srl++; ?></td>
                                    <td class="fw-bold"><?php echo wmsv($s['platform']); ?></td>
                                    <td class="small text-truncate" style="max-width:200px;"><a href="<?php echo wmsv($s['url']); ?>" target="_blank"><?php echo wmsv($s['url']); ?></a></td>
                                    <td><?php echo (int)$s['sort_order']; ?></td>
                                    <td><?php echo $s['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Hidden</span>'; ?></td>
                                    <td class="text-nowrap">
                                        <?php if (perm_can_edit($pdo, 'website_social')): ?>
                                        <button type="button" class="btn btn-sm <?php echo $s['is_active'] ? 'btn-outline-warning' : 'btn-outline-success'; ?>" title="<?php echo $s['is_active'] ? 'Hide' : 'Show'; ?>" onclick="return wcRowAction('index.php?page=website_social', 'toggle_social', <?php echo (int) $s['id']; ?>, '');"><i class="fa-solid <?php echo $s['is_active'] ? 'fa-eye-slash' : 'fa-eye'; ?>"></i></button>
                                        <a href="index.php?page=website_social&view=edit&id=<?php echo (int) $s['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                        <?php endif; ?>
                                        <?php if (perm_can_delete($pdo, 'website_social')): ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return wcRowAction('index.php?page=website_social', 'delete_social', <?php echo (int) $s['id']; ?>, 'মুছে ফেলবেন?');"><i class="fa-solid fa-trash"></i></button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="6" class="text-center text-muted py-3">No social links found</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </form>
        <?php endif; ?>
    <?php endif; ?>

    <?php // ============================== DOWNLOADS & SYLLABUS ============================== ?>
    <?php if ($active_tab === 'downloads'):
        $dl_classes = $pdo->query("SELECT id, class_name AS name FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll();
        $dl_class_map = [];
        foreach ($dl_classes as $dlc) {
            $dl_class_map[(int) $dlc['id']] = $dlc['name'];
        }
    ?>
        <?php if ($view === 'add' || $view === 'edit'):
            $d = ['id' => 0, 'category' => 'Syllabus', 'class_id' => 0, 'title' => '', 'description' => '', 'file_path' => '', 'file_name' => '', 'external_url' => '', 'publish_date' => date('Y-m-d'), 'sort_order' => 0];
            if ($view === 'edit') {
                $stmt = $pdo->prepare("SELECT * FROM website_downloads WHERE id = ?");
                $stmt->execute([(int) ($_GET['id'] ?? 0)]);
                $row = $stmt->fetch();
                if ($row) $d = $row;
            }
        ?>
            <div class="bg-warning bg-opacity-75 p-2 mb-4" style="width:40px;border-radius:4px;"><i class="fa-solid fa-file-arrow-down text-white"></i></div>
            <form method="POST" action="index.php?page=website_downloads" enctype="multipart/form-data">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Category <span class="text-danger">*</span></label>
                    <div class="col-sm-6">
                        <select name="category" class="form-select" required>
                            <?php foreach ($download_categories as $catKey => $catLbl): ?>
                                <option value="<?php echo wmsv($catKey); ?>" <?php echo $d['category'] === $catKey ? 'selected' : ''; ?>><?php echo wmsv($catLbl); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Class (ঐচ্ছিক)</label>
                    <div class="col-sm-6">
                        <select name="class_id" class="form-select">
                            <option value="0">— All Classes / General —</option>
                            <?php foreach ($dl_classes as $dlc): ?>
                                <option value="<?php echo (int) $dlc['id']; ?>" <?php echo (int) ($d['class_id'] ?? 0) === (int) $dlc['id'] ? 'selected' : ''; ?>><?php echo wmsv($dlc['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Title <span class="text-danger">*</span></label>
                    <div class="col-sm-6"><input type="text" name="title" class="form-control" value="<?php echo wmsv($d['title']); ?>" required></div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Description</label>
                    <div class="col-sm-6"><input type="text" name="description" class="form-control" maxlength="500" value="<?php echo wmsv($d['description']); ?>"></div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">File (PDF/DOC/IMG)</label>
                    <div class="col-sm-6">
                        <input type="file" name="download_file" class="form-control" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.webp">
                        <?php if (!empty($d['file_path'])): ?>
                            <div class="small mt-1"><i class="fa-solid fa-paperclip"></i> <a href="../<?php echo wmsv($d['file_path']); ?>" target="_blank"><?php echo wmsv($d['file_name'] ?: basename($d['file_path'])); ?></a></div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">External URL (ঐচ্ছিক)</label>
                    <div class="col-sm-6"><input type="text" name="external_url" class="form-control" placeholder="https://... (ফাইল না দিলে দিন)" value="<?php echo wmsv($d['external_url']); ?>"></div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Publish Date</label>
                    <div class="col-sm-3"><input type="date" name="publish_date" class="form-control" value="<?php echo wmsv($d['publish_date'] ?: date('Y-m-d')); ?>"></div>
                </div>
                <div class="row mb-4 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Sort Order</label>
                    <div class="col-sm-3"><input type="number" name="sort_order" class="form-control" value="<?php echo (int) $d['sort_order']; ?>"></div>
                </div>
                <hr>
                <div class="row">
                    <div class="col-sm-6 offset-sm-3">
                        <?php if (perm_action_allowed($pdo, 'website_downloads', $view === 'edit' ? 'edit' : 'add')): ?>
                        <button type="submit" name="save_download" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;"><?php echo $view === 'edit' ? 'Update' : 'Create'; ?></button>
                        <?php endif; ?>
                        <a href="index.php?page=website_downloads" class="btn btn-danger px-4 fw-bold ms-2">Cancel</a>
                    </div>
                </div>
            </form>
        <?php else:
            $f_cat    = $_GET['f_cat'] ?? 'All';
            $f_title  = trim($_GET['f_title'] ?? '');
            $f_status = $_GET['f_status'] ?? 'All';
            $where = []; $params = [];
            if ($f_cat !== 'All' && isset($download_categories[$f_cat])) { $where[] = 'category = ?'; $params[] = $f_cat; }
            if ($f_title !== '') { $where[] = 'title LIKE ?'; $params[] = "%$f_title%"; }
            if ($f_status !== 'All') { $where[] = 'is_active = ?'; $params[] = $f_status === 'Active' ? 1 : 0; }
            $sql = "SELECT * FROM website_downloads";
            if ($where) $sql .= " WHERE " . implode(' AND ', $where);
            $sql .= " ORDER BY sort_order ASC, id DESC";
            $stmt = $pdo->prepare($sql); $stmt->execute($params);
            $downloads = $stmt->fetchAll();
        ?>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <?php if (perm_can_add($pdo, 'website_downloads')): ?>
                <a href="index.php?page=website_downloads&view=add" class="btn btn-success"><i class="fa-solid fa-plus"></i> Add Document</a>
                <?php else: ?><span></span><?php endif; ?>
                <span class="text-muted small">Showing 1-<?php echo count($downloads); ?> of <?php echo count($downloads); ?> item.</span>
            </div>
            <form method="GET" action="index.php">
                <input type="hidden" name="page" value="website_downloads">
                <div class="table-responsive">
                    <table class="table table-bordered align-middle">
                        <thead class="table-light">
                            <tr><th>Srl.</th><th>Category</th><th>Title</th><th>Class</th><th>File / Link</th><th>Status</th><th>Actions</th></tr>
                            <tr>
                                <th></th>
                                <th>
                                    <select name="f_cat" class="form-select form-select-sm" onchange="this.form.submit()">
                                        <option value="All">All</option>
                                        <?php foreach ($download_categories as $catKey => $catLbl): ?>
                                            <option value="<?php echo wmsv($catKey); ?>" <?php echo $f_cat === $catKey ? 'selected' : ''; ?>><?php echo wmsv($catKey); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </th>
                                <th><input type="text" name="f_title" class="form-control form-control-sm" value="<?php echo wmsv($f_title); ?>"></th>
                                <th></th><th></th>
                                <th>
                                    <select name="f_status" class="form-select form-select-sm" onchange="this.form.submit()">
                                        <option value="All" <?php echo $f_status === 'All' ? 'selected' : ''; ?>>All</option>
                                        <option value="Active" <?php echo $f_status === 'Active' ? 'selected' : ''; ?>>Active</option>
                                        <option value="Hidden" <?php echo $f_status === 'Hidden' ? 'selected' : ''; ?>>Hidden</option>
                                    </select>
                                </th>
                                <th><button type="submit" class="btn btn-sm btn-outline-primary">Filter</button></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($downloads): $srl = 1; foreach ($downloads as $dl): ?>
                                <tr>
                                    <td><?php echo $srl++; ?></td>
                                    <td><span class="badge bg-info text-dark"><?php echo wmsv($dl['category']); ?></span></td>
                                    <td class="fw-bold"><?php echo wmsv($dl['title']); ?></td>
                                    <td class="small"><?php $cid = (int) ($dl['class_id'] ?? 0); echo $cid && isset($dl_class_map[$cid]) ? wmsv($dl_class_map[$cid]) : 'All'; ?></td>
                                    <td class="small">
                                        <?php if (!empty($dl['file_path'])): ?>
                                            <a href="../<?php echo wmsv($dl['file_path']); ?>" target="_blank"><i class="fa-solid fa-file-arrow-down"></i> <?php echo wmsv($dl['file_name'] ?: 'Download'); ?></a>
                                        <?php elseif (!empty($dl['external_url'])): ?>
                                            <a href="<?php echo wmsv($dl['external_url']); ?>" target="_blank"><i class="fa-solid fa-link"></i> Link</a>
                                        <?php else: ?>—<?php endif; ?>
                                    </td>
                                    <td><?php echo $dl['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Hidden</span>'; ?></td>
                                    <td class="text-nowrap">
                                        <?php if (perm_can_edit($pdo, 'website_downloads')): ?>
                                        <button type="button" class="btn btn-sm <?php echo $dl['is_active'] ? 'btn-outline-warning' : 'btn-outline-success'; ?>" title="<?php echo $dl['is_active'] ? 'Hide' : 'Show'; ?>" onclick="return wcRowAction('index.php?page=website_downloads', 'toggle_download', <?php echo (int) $dl['id']; ?>, '');"><i class="fa-solid <?php echo $dl['is_active'] ? 'fa-eye-slash' : 'fa-eye'; ?>"></i></button>
                                        <a href="index.php?page=website_downloads&view=edit&id=<?php echo (int) $dl['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                        <?php endif; ?>
                                        <?php if (perm_can_delete($pdo, 'website_downloads')): ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return wcRowAction('index.php?page=website_downloads', 'delete_download', <?php echo (int) $dl['id']; ?>, 'মুছে ফেলবেন?');"><i class="fa-solid fa-trash"></i></button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="7" class="text-center text-muted py-3">No documents found</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </form>
        <?php endif; ?>
    <?php endif; ?>

    <?php // ============================== CONTACT INQUIRIES ============================== ?>
    <?php if ($active_tab === 'inquiries'):
        $f_read = $_GET['f_read'] ?? 'All';
        $f_q    = trim($_GET['f_q'] ?? '');
        $where = []; $params = [];
        if ($f_read === 'Unread') { $where[] = 'is_read = 0'; }
        elseif ($f_read === 'Read') { $where[] = 'is_read = 1'; }
        if ($f_q !== '') {
            $where[] = '(name LIKE ? OR phone LIKE ? OR email LIKE ? OR subject LIKE ? OR message LIKE ?)';
            $params = array_merge($params, array_fill(0, 5, "%$f_q%"));
        }
        $sql = "SELECT * FROM website_inquiries";
        if ($where) $sql .= " WHERE " . implode(' AND ', $where);
        $sql .= " ORDER BY is_read ASC, id DESC LIMIT 200";
        $stmt = $pdo->prepare($sql); $stmt->execute($params);
        $inquiries = $stmt->fetchAll();
    ?>
        <form method="GET" action="index.php" class="row g-2 mb-3 align-items-center">
            <input type="hidden" name="page" value="website_inquiries">
            <div class="col-md-5"><input type="text" name="f_q" class="form-control form-control-sm" placeholder="Search name, phone, subject, message..." value="<?php echo wmsv($f_q); ?>"></div>
            <div class="col-md-3">
                <select name="f_read" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="All" <?php echo $f_read === 'All' ? 'selected' : ''; ?>>All Inquiries</option>
                    <option value="Unread" <?php echo $f_read === 'Unread' ? 'selected' : ''; ?>>Unread Only</option>
                    <option value="Read" <?php echo $f_read === 'Read' ? 'selected' : ''; ?>>Read Only</option>
                </select>
            </div>
            <div class="col-auto"><button type="submit" class="btn btn-sm btn-outline-primary">Filter</button></div>
            <div class="col text-end text-muted small">Showing <?php echo count($inquiries); ?> item(s)</div>
        </form>
        <div class="table-responsive">
            <table class="table table-bordered align-middle">
                <thead class="table-light">
                    <tr><th>Srl.</th><th>Sender</th><th>Contact</th><th>Subject &amp; Message</th><th>Date</th><th>Status</th><th>Actions</th></tr>
                </thead>
                <tbody>
                    <?php if ($inquiries): $srl = 1; foreach ($inquiries as $inq): ?>
                        <tr class="<?php echo empty($inq['is_read']) ? 'table-warning' : ''; ?>">
                            <td><?php echo $srl++; ?></td>
                            <td class="fw-bold"><?php echo wmsv($inq['name']); ?></td>
                            <td class="small">
                                <?php if (!empty($inq['phone'])): ?><div><i class="fa-solid fa-phone me-1"></i><?php echo wmsv($inq['phone']); ?></div><?php endif; ?>
                                <?php if (!empty($inq['email'])): ?><div><i class="fa-solid fa-envelope me-1"></i><?php echo wmsv($inq['email']); ?></div><?php endif; ?>
                            </td>
                            <td class="small">
                                <?php if (!empty($inq['subject'])): ?><div class="fw-semibold"><?php echo wmsv($inq['subject']); ?></div><?php endif; ?>
                                <div class="text-muted" style="white-space:pre-line;"><?php echo wmsv($inq['message']); ?></div>
                            </td>
                            <td class="small text-muted text-nowrap"><?php echo wmsv($inq['created_at']); ?></td>
                            <td><?php echo !empty($inq['is_read']) ? '<span class="badge bg-success">Read</span>' : '<span class="badge bg-warning text-dark">Unread</span>'; ?></td>
                            <td class="text-nowrap">
                                <?php if (perm_can_edit($pdo, 'website_inquiries')): ?>
                                <button type="button" class="btn btn-sm <?php echo !empty($inq['is_read']) ? 'btn-outline-secondary' : 'btn-outline-success'; ?>" title="<?php echo !empty($inq['is_read']) ? 'Mark Unread' : 'Mark Read'; ?>" onclick="return wcRowAction('index.php?page=website_inquiries', 'toggle_inquiry_read', <?php echo (int) $inq['id']; ?>, '');"><i class="fa-solid <?php echo !empty($inq['is_read']) ? 'fa-envelope' : 'fa-envelope-open'; ?>"></i></button>
                                <?php endif; ?>
                                <?php if (perm_can_delete($pdo, 'website_inquiries')): ?>
                                <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return wcRowAction('index.php?page=website_inquiries', 'delete_inquiry', <?php echo (int) $inq['id']; ?>, 'মুছে ফেলবেন?');"><i class="fa-solid fa-trash"></i></button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="7" class="text-center text-muted py-3">No contact inquiries yet</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
