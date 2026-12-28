<?php
/**
 * Static checks for R03 instructor certificate engine.
 *
 * Run: php tools/aicc_p5_instructor_cert_static_check.php
 */

$root = dirname(__DIR__) . '/local_tm_certification';
$fail = 0;
$pass = 0;
function p5_assert($ok, $label) {
    global $fail, $pass;
    if ($ok) {
        $pass++;
        echo "PASS  $label\n";
    } else {
        $fail++;
        echo "FAIL  $label\n";
    }
}

$install = file_get_contents($root . '/db/install.xml');
$upgrade = file_get_contents($root . '/db/upgrade.php');
$engine = file_get_contents($root . '/classes/instructor_certificate_engine.php');
$admin = file_get_contents($root . '/admin/instructor_certs.php');
$editor = file_get_contents($root . '/admin/instructor_cert_editor.php');
$view = file_get_contents($root . '/instructor_cert.php');
$mycert = file_get_contents($root . '/my_certificates.php');
$menu = file_get_contents($root . '/classes/admin_menu.php');
$helper = file_get_contents($root . '/classes/certificate_helper.php');
$version = file_get_contents($root . '/version.php');

p5_assert(strpos($install, 'NAME="local_tm_cert_ictpl"') !== false, 'template table exists');
p5_assert(strpos($install, 'NAME="local_tm_cert_icert"') !== false, 'issued certificate table exists');
p5_assert(strlen('local_tm_cert_ictpl') <= 28 && strlen('local_tm_cert_icert') <= 28, 'table names length <= 28');
p5_assert(strpos($upgrade, '2026122304') !== false, 'upgrade savepoint 2026122304 exists');
p5_assert((int)preg_replace('/\D+/', '', $version) >= 2026122304 || strpos($version, '202612230') !== false,
    'plugin version includes the P5 savepoint or later');
p5_assert(strpos($engine, 'KIND_INSTRUCTOR') !== false, 'engine keeps instructor kind');
p5_assert(strpos($engine, 'student reserved') !== false || strpos($install, 'student reserved') !== false,
    'schema reserves a later student path');
p5_assert(strpos($admin, 'bgfile') !== false, 'admin can upload a background');
p5_assert(strpos($admin, 'instructor_cert_preview') !== false, 'admin can preview a template');
p5_assert(strpos($editor, 'aicc-icert-stage') !== false, 'admin editor page has an on-canvas preview');
p5_assert(strpos($admin, 'instructor_cert_editor.php') !== false, 'template page opens the full-size editor');
p5_assert(strpos($editor, 'visible_') !== false, 'admin can hide instructor certificate fields');
p5_assert(strpos($editor, 'aicc-icert-dock') !== false, 'editor shows field settings in the bottom panel');
p5_assert(strpos($engine, "'visible'") !== false, 'engine stores field visibility');
p5_assert(strpos($engine, 'msjh') !== false && strpos($engine, 'notosanstc') !== false,
    'engine offers Customcert CJK fonts');
p5_assert(is_readable($root . '/javascript/instructor_cert_editor.js'), 'certificate drag editor script exists');
p5_assert(is_readable($root . '/fonts/msjh.php') && is_readable($root . '/fonts/msjh.z'),
    'Microsoft JhengHei TCPDF font is bundled');
p5_assert(strpos($view, 'render_pdf') !== false, 'PDF view/download page exists');
p5_assert(strpos($mycert, 'instructor_certificate_engine') !== false, 'my certificates uses instructor engine');
p5_assert(strpos($mycert, 'certificate_helper') !== false, 'student Customcert list remains');
p5_assert(strpos($menu, 'instructor_certs.php') !== false, 'admin menu has template page');
p5_assert(strpos($engine, 'get_instructor_unified_status') !== false, 'PDF reads current qualification expiry');
p5_assert(strpos($engine, 'instructor_cert_issued_line') === false, 'certificate issue date does not print the issue-date label');
p5_assert(strpos(file_get_contents($root . '/javascript/instructor_cert_editor.js'), 'ArrowLeft') !== false,
    'certificate editor nudges the selected field with arrow keys');
p5_assert(strpos(file_get_contents($root . '/javascript/instructor_cert_editor.js'), 'box.width / pageWidth') !== false,
    'certificate editor scales preview font size to the page width');
p5_assert(is_readable($root . '/fonts/notosanstc.php') && is_readable($root . '/fonts/notosanstc.z'),
    'CJK TCPDF font is bundled');
p5_assert(strpos($helper, 'customcert') !== false, 'student certificates still use Customcert helper');

foreach (['en', 'zh_tw', 'zh_cn'] as $lang) {
    $strings = file_get_contents($root . '/lang/' . $lang . '/local_tm_certification.php');
    p5_assert(strpos($strings, "\$string['nav_instructor_certs']") !== false, "lang $lang has template nav");
    p5_assert(strpos($strings, "\$string['instructor_cert_download']") !== false, "lang $lang has download label");
}

echo "\nPASS=$pass FAIL=$fail\n";
exit($fail > 0 ? 1 : 0);
