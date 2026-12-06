<?php

use core\session\manager;

/**
 * UHS University - Moodle Single Sign-On (SSO), Logout & Sync Bridge
 * ===================================================================
 * Place inside: /var/www/html/learn.uhs-edu.cloud/moodle/public/sso.php
 * (and optionally also at /var/www/html/learn.uhs-edu.cloud/moodle/sso.php)
 */
if (file_exists(__DIR__.'/config.php')) {
    require_once __DIR__.'/config.php';
} elseif (file_exists(dirname(__DIR__).'/config.php')) {
    require_once dirname(__DIR__).'/config.php';
} else {
    http_response_code(500);
    exit('Moodle config.php not found.');
}

require_once $CFG->libdir.'/authlib.php';
require_once $CFG->dirroot.'/user/lib.php';

// Shared Secret Key (MUST match MOODLE_SSO_SECRET in Laravel .env)
$shared_secret = 'uhs_secret_moodle_sso_key_2026_xyz!';

/**
 * Clean error handler without Moodle's removed print_error()
 */
function sso_fail(string $code, string $message, int $http_code = 400): never
{
    $is_api = ($_SERVER['REQUEST_METHOD'] === 'POST')
        || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));

    http_response_code($http_code);

    if ($is_api) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => 'error',
            'code' => $code,
            'message' => $message,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="utf-8">';
    echo '<title>بوابة جامعة العلوم الصحية - خطأ في الدخول</title>';
    echo '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#f8fafc;color:#1e293b;padding:40px 20px;text-align:center;}';
    echo '.box{max-width:480px;margin:40px auto;background:#fff;border-radius:12px;padding:32px;box-shadow:0 4px 6px -1px rgba(0,0,0,0.1);}';
    echo 'h2{color:#dc2626;margin-top:0;font-size:20px;}p{color:#64748b;font-size:15px;line-height:1.6;}';
    echo '.btn{display:inline-block;margin-top:16px;padding:10px 24px;background:#0284c7;color:#fff;text-decoration:none;border-radius:8px;font-weight:600;}';
    echo '</style></head><body><div class="box"><h2>تعذر إتمام الدخول الموحد</h2>';
    echo '<p>'.htmlspecialchars($message, ENT_QUOTES, 'UTF-8').'</p>';
    echo '<a class="btn" href="https://reg.uhs-edu.cloud/student">العودة إلى بوابة الطالب</a>';
    echo '</div></body></html>';
    exit;
}

// 1. Retrieve data and signature from GET or POST
$data_encoded = isset($_REQUEST['data']) ? trim($_REQUEST['data']) : '';
$signature = isset($_REQUEST['sig']) ? trim($_REQUEST['sig']) : '';

if (empty($data_encoded) || empty($signature)) {
    sso_fail('missing_parameters', 'المعاملات المطلوبة غير مكتملة.');
}

// 2. Validate HMAC-SHA256 signature
$expected_signature = hash_hmac('sha256', $data_encoded, $shared_secret);
if (! hash_equals($expected_signature, $signature)) {
    sso_fail('invalid_signature', 'رمز التوقيع الرقمي غير متطابق أو غير صالح.', 403);
}

// 3. Decode JSON payload
$payload_json = base64_decode($data_encoded, true);
if (! $payload_json) {
    sso_fail('invalid_base64', 'بيانات الدخول مشفرة بشكل غير صحيح.');
}

$payload = json_decode($payload_json, true);
$action = (string) ($payload['action'] ?? '');

if (! $payload || empty($payload['timestamp']) || ($action !== 'logout' && empty($payload['email']))) {
    sso_fail('invalid_payload', 'هيكل البيانات غير صالح.');
}

// 4. Validate timestamp (allow up to 5 minutes drift between servers)
if (abs(time() - (int) $payload['timestamp']) > 300) {
    sso_fail('token_expired', 'انتهت صلاحية رمز الدخول. يرجى المحاولة من جديد من لوحة الجامعة.', 403);
}

// -----------------------------------------------------------------------------
// ACTION 0: Single Sign-Out (Logout from Moodle when user logs out of portal)
// -----------------------------------------------------------------------------
if ($action === 'logout') {
    $default_redirect = 'https://reg.uhs-edu.cloud/student/login';
    $redirect_to = ! empty($payload['redirect_to']) ? (string) $payload['redirect_to'] : $default_redirect;
    $redirect_host = parse_url($redirect_to, PHP_URL_HOST);
    $allowed_hosts = ['reg.uhs-edu.cloud', 'uhs-edu.cloud', 'uhs-sys.test', 'localhost', '127.0.0.1'];

    if (! $redirect_host || ! in_array(strtolower($redirect_host), $allowed_hosts, true)) {
        $redirect_to = $default_redirect;
    }

    if (isloggedin() && ! isguestuser()) {
        if (class_exists('\core\session\manager')) {
            manager::terminate_current_session();
        }
        if (function_exists('require_logout')) {
            require_logout();
        }
    }
    ?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>UHS Moodle Logout</title>
    <meta http-equiv="refresh" content="0;url=<?php echo htmlspecialchars($redirect_to, ENT_QUOTES, 'UTF-8'); ?>">
    <script>
        try {
            localStorage.removeItem('uhs_moodle_active_user');
            localStorage.setItem('uhs_moodle_login_time', String(Date.now()));
            if ('BroadcastChannel' in window) {
                var bc = new BroadcastChannel('uhs_moodle_auth');
                bc.postMessage({ action: 'user_logged_out' });
            }
        } catch(e) {}
        window.location.replace(<?php echo json_encode($redirect_to, JSON_UNESCAPED_SLASHES); ?>);
    </script>
</head>
<body style="font-family:sans-serif; text-align:center; padding-top:60px; color:#64748b;">
    <p>جاري تسجيل الخروج من نظام التعليم الإلكتروني...</p>
</body>
</html>
    <?php
    exit;
}

$email = core_text::strtolower(trim((string) $payload['email']));

// -----------------------------------------------------------------------------
// ACTION 1: Password Synchronization (called via POST or action=update_password)
// -----------------------------------------------------------------------------
if ($action === 'update_password') {
    $new_password = (string) ($payload['password'] ?? '');
    if (empty($new_password)) {
        sso_fail('empty_password', 'Password cannot be empty', 422);
    }

    // Try finding user by email first
    $user = $DB->get_record('user', ['email' => $email, 'deleted' => 0]);

    // Try finding user by clean username
    if (! $user) {
        $username = clean_param($email, PARAM_USERNAME);
        $user = $DB->get_record('user', ['username' => $username, 'deleted' => 0]);
    }

    // Try finding user by short username (before @)
    if (! $user) {
        $short_username = strstr($email, '@', true);
        if ($short_username) {
            $user = $DB->get_record('user', ['username' => $short_username, 'deleted' => 0]);
        }
    }

    // If user does not exist in Moodle yet, create the account with this password!
    if (! $user) {
        $username = clean_param($email, PARAM_USERNAME);
        if (empty($username)) {
            $username = strstr($email, '@', true) ?: 'user_'.substr(md5($email), 0, 8);
        }

        $firstname = ! empty($payload['firstname']) ? trim($payload['firstname']) : 'UHS';
        $lastname = ! empty($payload['lastname']) ? trim($payload['lastname']) : 'Student';

        $new_user = new stdClass;
        $new_user->auth = 'manual';
        $new_user->confirmed = 1;
        $new_user->mnethostid = $CFG->mnet_localhost_id;
        $new_user->username = $username;
        $new_user->password = function_exists('hash_internal_user_password')
            ? hash_internal_user_password($new_password)
            : password_hash($new_password, PASSWORD_DEFAULT);
        $new_user->firstname = $firstname;
        $new_user->lastname = $lastname;
        $new_user->email = $email;
        $new_user->lang = 'ar';
        $new_user->city = 'Khartoum';
        $new_user->country = 'SD';
        $new_user->timecreated = time();
        $new_user->timemodified = time();

        $new_user->id = user_create_user($new_user, false, false);

        if (! empty($payload['student_id'])) {
            set_user_preference('uhs_student_id', (int) $payload['student_id'], $new_user->id);
        }

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => 'success',
            'message' => 'User created and password set in Moodle successfully',
            'user_id' => $new_user->id,
            'username' => $username,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // User exists -> update password
    if ($user->auth !== 'manual') {
        $DB->set_field('user', 'auth', 'manual', ['id' => $user->id]);
        $user->auth = 'manual';
    }

    $updated = false;
    if (function_exists('update_internal_user_password')) {
        $updated = update_internal_user_password($user, $new_password);
    }

    if (! $updated) {
        $hashed = function_exists('hash_internal_user_password')
            ? hash_internal_user_password($new_password)
            : password_hash($new_password, PASSWORD_DEFAULT);

        $DB->set_field('user', 'password', $hashed, ['id' => $user->id]);
        $DB->set_field('user', 'timemodified', time(), ['id' => $user->id]);
    }

    if (! empty($payload['student_id'])) {
        set_user_preference('uhs_student_id', (int) $payload['student_id'], $user->id);
    }

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status' => 'success',
        'message' => 'Password updated in Moodle successfully',
        'user_id' => $user->id,
        'username' => $user->username,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// -----------------------------------------------------------------------------
// ACTION 2: Single Sign-On (SSO) User Login & Language Sync
// -----------------------------------------------------------------------------
$firstname = ! empty($payload['firstname']) ? trim($payload['firstname']) : 'UHS';
$lastname = ! empty($payload['lastname']) ? trim($payload['lastname']) : 'Faculty';
$lang = (! empty($payload['lang']) && in_array($payload['lang'], ['ar', 'en'], true)) ? $payload['lang'] : 'ar';

// Username generation
$username = clean_param($email, PARAM_USERNAME);
if (empty($username)) {
    $username = strstr($email, '@', true) ?: 'user_'.substr(md5($email), 0, 8);
}

// Find existing user
$user = $DB->get_record('user', ['email' => $email, 'deleted' => 0]);
if (! $user) {
    $user = $DB->get_record('user', ['username' => $username, 'deleted' => 0]);
}

// Create if user doesn't exist
if (! $user) {
    $user = new stdClass;
    $user->auth = 'manual';
    $user->confirmed = 1;
    $user->mnethostid = $CFG->mnet_localhost_id;
    $user->username = $username;
    $user->password = function_exists('hash_internal_user_password')
        ? hash_internal_user_password(complex_random_string(16))
        : password_hash(bin2hex(random_bytes(10)), PASSWORD_DEFAULT);
    $user->firstname = $firstname;
    $user->lastname = $lastname;
    $user->email = $email;
    $user->lang = $lang;
    $user->city = 'Khartoum';
    $user->country = 'SD';
    $user->timecreated = time();
    $user->timemodified = time();

    $user->id = user_create_user($user, false, false);
    $user = $DB->get_record('user', ['id' => $user->id]);
} else {
    // Sync language preference in database
    $DB->set_field('user', 'lang', $lang, ['id' => $user->id]);
    $user->lang = $lang;
}

// Terminate any existing Moodle session if another user is currently logged in
if (isloggedin()) {
    global $USER;
    if (! empty($USER->id) && (int) $USER->id !== (int) $user->id) {
        if (class_exists('\core\session\manager')) {
            manager::terminate_current_session();
        } elseif (function_exists('require_logout')) {
            require_logout();
        }
    }
}

// Set session language and cookie
$SESSION->lang = $lang;
$cookie_path = ! empty($CFG->sessioncookiepath) ? $CFG->sessioncookiepath : '/';
$cookie_domain = ! empty($CFG->sessioncookiedomain) ? $CFG->sessioncookiedomain : '';
setcookie('moodlelang', $lang, time() + 365 * 24 * 3600, $cookie_path, $cookie_domain, ! empty($CFG->cookiesecure), ! empty($CFG->cookiehttponly));

// Complete login in Moodle session for target user
complete_user_login($user);

// Explicitly assign clean session state and user preferences based on incoming role
if (! empty($payload['is_teacher']) || ! empty($payload['is_admin'])) {
    $SESSION->is_teaching_assistant = true;
    unset($SESSION->is_student);
    set_user_preference('uhs_user_type', 'teacher', $user->id);
    $DB->set_field('user', 'department', 'Faculty', ['id' => $user->id]);
    $user->department = 'Faculty';
} elseif (! empty($payload['is_student'])) {
    $SESSION->is_student = true;
    unset($SESSION->is_teaching_assistant);
    set_user_preference('uhs_user_type', 'student', $user->id);

    $laravel_student_id = (int) ($payload['student_id'] ?? 0);
    if ($laravel_student_id > 0) {
        $SESSION->uhs_student_id = $laravel_student_id;
        set_user_preference('uhs_student_id', $laravel_student_id, $user->id);
    }

    if (! empty($payload['portal_url']) && is_string($payload['portal_url'])) {
        $portal_host = parse_url($payload['portal_url'], PHP_URL_HOST);
        $allowed_portal_hosts = ['reg.uhs-edu.cloud', 'uhs-edu.cloud', 'uhs-sys.test', 'localhost', '127.0.0.1'];
        if ($portal_host && in_array(strtolower($portal_host), $allowed_portal_hosts, true)) {
            $clean_portal_url = rtrim($payload['portal_url'], '/');
            $SESSION->uhs_student_portal_url = $clean_portal_url;
            set_user_preference('uhs_student_portal_url', $clean_portal_url, $user->id);
        }
    }
} else {
    unset($SESSION->is_student);
    unset($SESSION->is_teaching_assistant);
}

// Redirect directly to requested course/path or user's courses dashboard in chosen language
$wantsurl = ! empty($payload['wantsurl']) && is_string($payload['wantsurl']) ? $payload['wantsurl'] : '';
if ($wantsurl !== '' && str_starts_with($wantsurl, '/') && ! str_starts_with($wantsurl, '//')) {
    $target_url = (new moodle_url($wantsurl, ['lang' => $lang]))->out(false);
} else {
    $target_url = (new moodle_url('/my/', ['lang' => $lang]))->out(false);
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>UHS Moodle SSO</title>
    <meta http-equiv="refresh" content="0;url=<?php echo htmlspecialchars($target_url, ENT_QUOTES, 'UTF-8'); ?>">
    <script>
        try {
            localStorage.setItem('uhs_moodle_active_user', '<?php echo (int) $user->id; ?>');
            localStorage.setItem('uhs_moodle_login_time', String(Date.now()));
            if ('BroadcastChannel' in window) {
                var bc = new BroadcastChannel('uhs_moodle_auth');
                bc.postMessage({ action: 'user_changed', userId: <?php echo (int) $user->id; ?> });
            }
        } catch(e) {}
        window.location.replace(<?php echo json_encode($target_url, JSON_UNESCAPED_SLASHES); ?>);
    </script>
</head>
<body style="font-family:sans-serif; text-align:center; padding-top:60px; color:#64748b;">
    <p>جاري الانتقال إلى لوحة المقررات...</p>
</body>
</html>
<?php
exit;
