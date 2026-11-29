<?php
/**
 * config/default_password.php
 * Student/Teacher পোর্টালের র‍্যান্ডম অস্থায়ী পাসওয়ার্ড জেনারেটর।
 * নিরাপত্তা: সবার জন্য একই হার্ডকোডেড '123456' ব্যবহার বন্ধ করা হয়েছে —
 * প্রতিটি রিসেট বা প্রোভিশনিং-এ আলাদা CSPRNG অস্থায়ী পাসওয়ার্ড তৈরি হয়।
 */
if (!function_exists('erp_generate_temp_password')) {
    function erp_generate_temp_password(int $length = 10): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        $max = strlen($alphabet) - 1;
        $out = '';
        $length = max(8, $length);
        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }
        return $out;
    }
}

if (!function_exists('erp_default_password')) {
    function erp_default_password(int $length = 10): string
    {
        return erp_generate_temp_password($length);
    }
}
