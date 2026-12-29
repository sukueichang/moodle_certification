<?php
// Compare lang key sets for 0.32.0 strings.
define('MOODLE_INTERNAL', true);
$base = dirname(__DIR__) . '/local_tm_certification/lang/';
$langs = ['en', 'zh_tw', 'zh_cn'];
$sets = [];
foreach ($langs as $lang) {
    $string = [];
    include $base . $lang . '/local_tm_certification.php';
    $sets[$lang] = array_keys($string);
}
$ok = true;
foreach (['zh_tw', 'zh_cn'] as $lang) {
    $missing = array_diff($sets['en'], $sets[$lang]);
    $extra = array_diff($sets[$lang], $sets['en']);
    echo $lang . ' missing=' . count($missing) . ' extra=' . count($extra) . PHP_EOL;
    if ($missing || $extra) {
        $ok = false;
        echo '  missing: ' . implode(',', $missing) . PHP_EOL;
        echo '  extra: ' . implode(',', $extra) . PHP_EOL;
    }
}
$need = [
    'instructor_qual_banner_met_title',
    'instructor_qual_rule_validity_body',
    'cert_gallery_collection',
    'admin_instr_rule_extend_on_body',
];
$string = [];
include $base . 'zh_tw/local_tm_certification.php';
foreach ($need as $key) {
    echo $key . '=' . (isset($string[$key]) ? 'yes' : 'NO') . PHP_EOL;
    if (!isset($string[$key])) {
        $ok = false;
    }
}
exit($ok ? 0 : 1);
