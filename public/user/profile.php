<?php

use core\user;
use core_user\output\myprofile\manager;

// This file is part of Moodle - http://moodle.org/
// Place inside: /var/www/html/learn.uhs-edu.cloud/moodle/public/user/profile.php

require_once __DIR__.'/../config.php';

// =========================================================================
// التوجيه الفوري في أول سطر (بدون require_login حتى لا يُعترض الطالب بصفحة كلمة المرور)
// =========================================================================
global $USER, $DB, $CFG;

// إذا لم يكن المستخدم مسجلاً دخوله، لا نعرض الملف الشخصي بل نوجهه لتسجيل الدخول
if (empty($USER) || empty($USER->id) || (int) $USER->id <= 1) {
    header('Location: https://uhs-edu.cloud/login');
    exit;
}

$target_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$is_admin = function_exists('is_siteadmin') ? is_siteadmin($USER->id) : (! empty($USER->username) && $USER->username === 'admin');

// المستخدمون غير الإداريين (مساعدو التدريس، المعلمون، الطلاب) يُوجَّهون إلى ملفاتهم في البوابات الخاصة بهم
if (! $is_admin) {
    $is_teacher = false;

    // 1. فحص التفضيل المخزن في جلسة المستخدم من بوابة الدخول الموحد SSO
    $uhs_type = function_exists('get_user_preferences') ? get_user_preferences('uhs_user_type', null, $USER->id) : null;
    if ($uhs_type === 'teacher' || ! empty($SESSION->is_teaching_assistant)) {
        $is_teacher = true;
    }

    if (! $is_teacher && $uhs_type !== 'student' && ! empty($DB)) {
        try {
            $is_teacher = (bool) $DB->record_exists_sql("
                SELECT 1
                FROM {role_assignments} ra
                JOIN {role} r ON ra.roleid = r.id
                WHERE ra.userid = ?
                  AND r.shortname IN ('teacher', 'editingteacher', 'coursecreator', 'manager', 'assistant', 'ta')
            ", [$USER->id]);
        } catch (Throwable $e) {
        }
    }

    if (! $is_teacher && $uhs_type !== 'student' && ! empty($USER->department) && stripos($USER->department, 'Faculty') !== false) {
        $is_teacher = true;
    }

    if (! $is_teacher && $uhs_type !== 'student' && ! empty($USER->email)) {
        try {
            $api_url = 'https://uhs-edu.cloud/api/moodle/check-user-type?email='.urlencode(trim($USER->email));
            $ctx = stream_context_create([
                'http' => ['timeout' => 2, 'ignore_errors' => true],
                'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
            ]);
            $resp = @file_get_contents($api_url, false, $ctx);
            if ($resp) {
                $json = json_decode($resp, true);
                if (! empty($json['type']) && $json['type'] === 'teacher') {
                    $is_teacher = true;
                }
            }
        } catch (Throwable $e) {
        }
    }

    // إذا كان معلماً أو مساعد تدريس:
    if ($is_teacher) {
        header('Location: https://uhs-edu.cloud/admin/profile');
        exit;
    }

    // إذا كان طالباً: توجيهه مباشرة إلى صفحة تعديل بروفايله في بوابة الطالب باستخدام student_id
    // المسار في بوابة الطالب هو: /student/university/student-profiles/{record}/edit
    if ($target_id === 0 || $target_id === (int) $USER->id) {
        $uhs_portal_url = ! empty($SESSION->uhs_student_portal_url)
            ? (string) $SESSION->uhs_student_portal_url
            : (string) (function_exists('get_user_preferences') ? get_user_preferences('uhs_student_portal_url', '', $USER->id) : '');

        $portal_host = $uhs_portal_url !== '' ? parse_url($uhs_portal_url, PHP_URL_HOST) : null;
        $allowed_portal_hosts = ['reg.uhs-edu.cloud', 'uhs-edu.cloud', 'uhs-sys.test', 'localhost', '127.0.0.1'];
        if (! $portal_host || ! in_array(strtolower($portal_host), $allowed_portal_hosts, true)) {
            $uhs_portal_url = 'https://reg.uhs-edu.cloud';
        }
        $uhs_portal_url = rtrim($uhs_portal_url, '/');

        $uhs_student_id = ! empty($SESSION->uhs_student_id)
            ? (int) $SESSION->uhs_student_id
            : (int) (function_exists('get_user_preferences') ? get_user_preferences('uhs_student_id', 0, $USER->id) : 0);

        if ($uhs_student_id > 0) {
            header('Location: '.$uhs_portal_url.'/student/university/student-profiles/'.$uhs_student_id.'/edit');
        } else {
            // في حال عدم توفر المعرف بعد، يوجّه لقائمة البروفايل التي تحول تلقائياً لـ edit الخاص بالطالب
            header('Location: '.$uhs_portal_url.'/student/university/student-profiles');
        }
    } else {
        header('Location: '.$CFG->wwwroot.'/my/');
    }
    exit;
}
// =========================================================================

require_once $CFG->dirroot.'/my/lib.php';
require_once $CFG->dirroot.'/user/profile/lib.php';
require_once $CFG->dirroot.'/user/lib.php';
require_once $CFG->libdir.'/filelib.php';

$userid = optional_param('id', 0, PARAM_INT);
if (empty($userid) && ! empty($USER->id)) {
    $userid = (int) $USER->id;
}
$_GET['id'] = $userid;

$edit = optional_param('edit', null, PARAM_BOOL);
$reset = optional_param('reset', null, PARAM_BOOL);

if (! empty($CFG->forceloginforprofiles)) {
    require_login();
    if (isguestuser()) {
        $PAGE->set_context(context_system::instance());
        $PAGE->set_title(get_string('loginrequired'));
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('guestcantaccessprofiles', 'error'),
            get_login_url(),
            $CFG->wwwroot,
            [
                'headinglevel' => 1,
                'confirmtitle' => get_string('loginrequired'),
            ],
        );
        echo $OUTPUT->footer();
        exit;
    }
} elseif (! empty($CFG->forcelogin)) {
    require_login();
}

if ((! $user = $DB->get_record('user', ['id' => $userid])) || ($user->deleted)) {
    $PAGE->set_context(context_system::instance());
    $PAGE->set_title(get_string('user'));
    echo $OUTPUT->header();
    if (! $user) {
        echo $OUTPUT->notification(get_string('invaliduser', 'error'));
    } else {
        echo $OUTPUT->notification(get_string('userdeleted'));
    }
    echo $OUTPUT->footer();
    exit;
}

$currentuser = ($user->id == $USER->id);
$context = $usercontext = context_user::instance($userid, MUST_EXIST);

if (! user::can_view_profile($user, null, $context)) {
    $struser = get_string('user');
    $PAGE->set_context(context_system::instance());
    $PAGE->set_title($struser);
    $PAGE->set_heading($struser);
    $PAGE->set_pagelayout('mypublic');
    $PAGE->add_body_class('limitedwidth');
    $PAGE->set_url('/user/profile.php', ['id' => $userid]);
    $PAGE->navbar->add($struser);
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('usernotavailable', 'error'));
    echo $OUTPUT->footer();
    exit;
}

if (! $currentpage = my_get_page($userid, MY_PAGE_PUBLIC)) {
    throw new moodle_exception('mymoodlesetup');
}

$PAGE->set_context($context);
$PAGE->set_pagelayout('mypublic');
$PAGE->add_body_class('limitedwidth');
$PAGE->set_pagetype('user-profile');

if (isguestuser()) {
    $USER->editing = $edit = 0;
    $PAGE->set_blocks_editing_capability('moodle/my:configsyspages');
} else {
    if ($currentuser) {
        $PAGE->set_blocks_editing_capability('moodle/user:manageownblocks');
    } else {
        $PAGE->set_blocks_editing_capability('moodle/user:manageblocks');
    }
}

$strpublicprofile = get_string('publicprofile');
$PAGE->blocks->add_region('content');
$PAGE->set_subpage($currentpage->id);
$PAGE->set_title(fullname($user).": $strpublicprofile");
$PAGE->set_heading(fullname($user));

if (! $currentuser) {
    $PAGE->navigation->extend_for_user($user);
    if ($node = $PAGE->settingsnav->get('userviewingsettings'.$user->id)) {
        $node->forceopen = true;
    }
} elseif ($node = $PAGE->settingsnav->get('dashboard', navigation_node::TYPE_CONTAINER)) {
    $node->forceopen = true;
}
if ($node = $PAGE->settingsnav->get('root')) {
    $node->forceopen = false;
}

profile_view($user, $usercontext);

echo $OUTPUT->header();
echo '<div class="userprofile">';
$renderer = $PAGE->get_renderer('core_user', 'myprofile');
$tree = manager::build_tree($user, $currentuser);
echo $renderer->render($tree);
echo '</div>';
echo '<script>
(function() {
    function onSessionChange() {
        window.location.reload();
    }
    window.addEventListener("storage", function(e) {
        if (e.key === "uhs_moodle_active_user" || e.key === "uhs_moodle_login_time") {
            onSessionChange();
        }
    });
    if ("BroadcastChannel" in window) {
        try {
            var bc = new BroadcastChannel("uhs_moodle_auth");
            bc.onmessage = function(ev) {
                if (ev.data && (ev.data.action === "user_changed" || ev.data.action === "user_logged_out")) {
                    onSessionChange();
                }
            };
        } catch(e) {}
    }
})();
</script>';
echo $OUTPUT->footer();
