<?php
/**
 * config/tenant.php
 * -----------------------------------------------------------
 * এই request টা কোন school-এর — সেটা বের করে master DB থেকে
 * সেই school-এর db_host/db_name/db_user/db_pass রিটার্ন করে।
 *
 * চেনার নিয়ম (দুইভাবে চিনবে, যেটা মিলে):
 *   1) Custom domain    -> tenants.custom_domain (client নিজের ডোমেইন)
 *   2) Subdomain         -> tenants.subdomain (school1.yourdomain.com)
 *
 * Local/dev testing এর জন্য ?school=CODE query param ও সাপোর্ট করে।
 */

require_once __DIR__ . '/master_db.php'; // $pdo_master

function resolve_tenant(PDO $pdo_master): array
{
    $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
    $host = preg_replace('/:\d+$/', '', $host); // remove port if any

    // ডেভ/টেস্টিং override — লাইভে থাকলে সমস্যা নাই, শুধু ?school= দিলে কাজ করবে
    $override_code = erp_env('APP_ENV') === 'local' && erp_env('ALLOW_TENANT_OVERRIDE') === '1' ? ($_GET['school'] ?? null) : null;

    $tenant = null;

    if ($override_code) {
        $stmt = $pdo_master->prepare('SELECT * FROM tenants WHERE school_code = ? LIMIT 1');
        $stmt->execute([$override_code]);
        $tenant = $stmt->fetch();
    }

    if (!$tenant && $host) {
        $hostNoWww = str_starts_with($host, 'www.') ? substr($host, 4) : $host;
        // ১) কাস্টম ডোমেইন দিয়ে মেলানো (www সহ/ছাড়া)
        $stmt = $pdo_master->prepare('SELECT * FROM tenants WHERE custom_domain IN (?, ?) LIMIT 1');
        $stmt->execute([$host, $hostNoWww]);
        $tenant = $stmt->fetch();

        // ২) না মিললে সাবডোমেইন দিয়ে মেলানো (প্রথম অংশটা; www প্রিফিক্স থাকলে বাদ)
        if (!$tenant) {
            $suffix = '.' . erp_primary_host();
            $sub = str_ends_with($hostNoWww, $suffix) ? substr($hostNoWww, 0, -strlen($suffix)) : '';
            if (str_contains($sub, '.')) $sub = '';
            if ($sub && $sub !== 'www') {
                $stmt = $pdo_master->prepare('SELECT * FROM tenants WHERE subdomain = ? LIMIT 1');
                $stmt->execute([$sub]);
                $tenant = $stmt->fetch();
            }
        }
    }

    if (!$tenant || !empty($tenant['deleted_at'])) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        die('এই ঠিকানায় কোনো স্কুল খুঁজে পাওয়া যায়নি। ঠিকানাটি আবার চেক করুন।');
    }

    if ($tenant['status'] === 'Suspended') {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        die('এই স্কুলের সার্ভিসটি সাময়িকভাবে বন্ধ আছে। বিস্তারিত জানতে অ্যাডমিনের সাথে যোগাযোগ করুন।');
    }
    if ($tenant['status'] === 'Blocked') {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        die('এই স্কুলের অ্যাকাউন্টটি ব্লক করা হয়েছে। বিস্তারিত জানতে অ্যাডমিনের সাথে যোগাযোগ করুন।');
    }
    if ($tenant['status'] === 'Cancelled') {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        die('এই স্কুলের সাবস্ক্রিপশনটি বাতিল হয়ে গেছে।');
    }
    if ($tenant['status'] !== 'Active') {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        die('এই স্কুলের অ্যাকাউন্টটি সক্রিয় নয়।');
    }

    return $tenant;
}
