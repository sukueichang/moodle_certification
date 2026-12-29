<?php
/**
 * Local QA checks for 0.33.0-AICC venue categories and the public venue API.
 * Writes temporary rows and removes them. Refuses to run outside a loopback site.
 *
 * Run: php tools/aicc_0330_venue_api_cli.php [moodle-root] [report.json]
 */

define('CLI_SCRIPT', true);
$root = $argv[1] ?? 'D:/aicc-moodle-qa/moodle';
require($root . '/config.php');
if (!in_array(parse_url($CFG->wwwroot, PHP_URL_HOST), ['127.0.0.1', 'localhost'], true)) {
    exit("Local QA only.\n");
}
foreach (['permissions_manager', 'venue_public_api', 'r02_admin_stats', 'application_manager',
        'assessment_manager', 'instructor_certificate_engine'] as $class) {
    require_once($CFG->dirroot . '/local/tm_certification/classes/' . $class . '.php');
}
\core\session\manager::set_user(get_admin());

use local_tm_certification\catalog_manager as cat;
use local_tm_certification\r02_admin_stats as stats;
use local_tm_certification\session_manager as sm;
use local_tm_certification\venue_directory as dir;
use local_tm_certification\venue_public_api as api;

$checks = [];
function check($id, $ok, $detail = '') {
    global $checks;
    $checks[] = ['id' => $id, 'ok' => (bool)$ok, 'detail' => $detail];
    echo ($ok ? 'PASS ' : 'FAIL ') . $id . ($detail !== '' ? ' — ' . $detail : '') . "\n";
}
function rejected(callable $fn) {
    try {
        $fn();
    } catch (moodle_exception $e) {
        return $e->errorcode;
    }
    return '';
}
function feed() {
    return array_column(api::venues(), null, 'code');
}
function levels_of($feed, $code) {
    return isset($feed[$code]) ? array_column($feed[$code]['levels'], 'code') : [];
}
function view($from = null, $to = null) {
    return json_encode(stats::summary($from, $to));
}

$cleanup = function () use ($DB) {
    $ids = $DB->get_fieldset_select('local_tm_cert_venues', 'id',
        $DB->sql_like('venuecode', ':p', false) . ' OR name = :n', ['p' => 'ZZ0330%', 'n' => 'ZZ nocode']);
    foreach ($ids as $id) {
        $DB->delete_records('local_tm_cert_sessions', ['venueid' => $id]);
        $DB->delete_records('local_tm_cert_venues', ['id' => $id]);
    }
};
$cleanup();

$exam = ['basic', 'intermediate', 'advanced'];
$all = array_merge($exam, ['institution']);
check('T01-global-levels', array_keys(sm::level_options()) === $exam);
check('T02-venue-levels', array_keys(cat::venue_level_options()) === $all);

$base = ['venuecode' => 'zz0330a', 'name' => '測試考場甲', 'active' => 1, 'listed' => 1, 'country' => '台灣',
    'city' => '臺中市', 'address' => '台中市西區SECRETADDR', 'latitude' => '24.14', 'longitude' => '120.67',
    'website' => 'https://secret.example.org', 'contact' => 'SECRETCONTACT'];

try {
    $ids = [];
    foreach (array_reverse($all) as $level) {
        $ids[$level] = cat::save_venue($base + ['certlevel' => $level]);
        cat::save_venue(['name' => '測試考場甲改', 'certlevel' => $level] + $base, $ids[$level]);
        $row = cat::get_venue($ids[$level]);
        check('T03-crud-' . $level, $row->name === '測試考場甲改' && $row->certlevel === $level);
    }
    check('T04-duplicate', rejected(function () use ($base) {
        cat::save_venue($base + ['certlevel' => 'institution']);
    }) === 'error_venue_code_duplicated');
    check('T05-invalid-level', rejected(function () use ($base) {
        cat::save_venue($base + ['certlevel' => 'master']);
    }) === 'error_session_level_invalid');

    $f = feed();
    $v = $f['ZZ0330A'];
    check('T06-merge-order', levels_of($f, 'ZZ0330A') === $all
        && array_column($v['levels'], 'label') === ['初級', '中級', '高級', '機構版']);
    check('T07-fields', array_keys($v) === ['code', 'name', 'country', 'city', 'region', 'regionCode', 'levels']
        && $v['country'] === '台灣' && $v['city'] === '臺中市' && $v['region'] === '中部' && $v['regionCode'] === 'central');
    check('T08-no-leak', stripos(json_encode($f), 'secret') === false);

    cat::save_venue(['name' => 'HIDDENNAME', 'city' => '高雄市', 'listed' => 0, 'certlevel' => 'basic'] + $base, $ids['basic']);
    $f = feed();
    check('T09-hide-one-level', levels_of($f, 'ZZ0330A') === ['intermediate', 'advanced', 'institution']
        && $f['ZZ0330A']['name'] === '測試考場甲改');
    cat::save_venue(['name' => '更新後名稱', 'certlevel' => 'intermediate', 'active' => 0] + $base, $ids['intermediate']);
    $f = feed();
    check('T10-edit-and-active-ignored', $f['ZZ0330A']['name'] === '更新後名稱');
    $DB->set_field('local_tm_cert_venues', 'listed', 0, ['venuecode' => 'ZZ0330A']);
    check('T11-hide-all', !isset(feed()['ZZ0330A']));
    $DB->set_field('local_tm_cert_venues', 'listed', 1, ['venuecode' => 'ZZ0330A']);
    cat::save_venue($base + ['certlevel' => 'basic'], $ids['basic']);

    $hidden = cat::save_venue(['venuecode' => 'ZZ0330H', 'certlevel' => 'institution', 'listed' => 0] + $base);
    check('T12-hidden-institution', !isset(feed()['ZZ0330H']));
    cat::delete_venue($hidden);

    $search = dir::search(['q' => 'ZZ0330A', 'level' => 'institution']);
    check('T13-directory', count($search['venues']) === 1 && end($search['levels']) === 'institution'
        && $search['venues'][0]['levellabel'] === cat::venue_level_options()['institution']);

    // Statistics isolation.
    $from = time() - 86400;
    $to = time() + 86400;
    $before = [view(), view($from, $to)];
    $only = cat::save_venue(['venuecode' => 'ZZ0330I', 'name' => '機構專用', 'city' => '花蓮縣',
        'certlevel' => 'institution'] + $base);
    $existing = $DB->get_records_select('local_tm_cert_venues', "venuecode IS NOT NULL AND venuecode NOT LIKE 'ZZ0330%'",
        [], 'id', '*', 0, 1);
    $existing = reset($existing);
    $shared = cat::save_venue(['venuecode' => $existing->venuecode, 'name' => 'X', 'city' => '南投縣',
        'passedat' => 86400, 'certlevel' => 'institution'] + $base);
    check('T14-stats-unchanged', [view(), view($from, $to)] === $before);
    $rowsof = function ($rows, $code) {
        $rows = array_column($rows, null, 'code');
        return $rows[$code] ?? null;
    };
    $list = stats::venue_rows('', null, null, '', '', '', false, false, true);
    $a = $rowsof($list, 'ZZ0330A');
    $i = $rowsof($list, 'ZZ0330I');
    check('T15-admin-list', in_array($ids['institution'], $a['rowids'], true) && !$a['institutiononly']
        && $i['institutiononly']);
    check('T16-drilldown-scope',
        count(stats::venue_rows('', null, null, '', '', '', false, true, true)) === json_decode($before[0], true)['venues']
        && count(stats::venue_rows('', $from, $to, '', 'inactive', '', false, false, true))
            === json_decode($before[1], true)['venues_inactive']
        && count(stats::venue_rows('', $from, $to, '', '', '', true, false, true))
            === json_decode($before[1], true)['venues_new']);
    cat::delete_venue($shared);

    // Session isolation and regression.
    $inst = $ids['institution'];
    check('T17-session-options', !isset(cat::venue_options_all_active()[$inst])
        && isset(cat::venue_options_all_active()[$ids['basic']])
        && cat::venue_options('institution') === []
        && array_keys(cat::venue_options_by_level()) === $exam
        && !cat::venue_matches_level($inst, 'institution') && !cat::venue_matches_level($inst, 'basic'));

    $start = time() + 7200;
    $sess = ['starttime' => $start, 'endtime' => $start + 3600, 'sessionkind' => 'exam'];
    check('T18-session-rejects', rejected(function () use ($sess, $inst) {
        sm::create_session($sess + ['certlevel' => 'institution', 'venueid' => $inst, 'instructorid' => 1]);
    }) === 'error_session_level_invalid' && rejected(function () use ($sess, $inst) {
        sm::create_session($sess + ['certlevel' => 'basic', 'venueid' => $inst, 'instructorid' => 1]);
    }) === 'error_session_venue_level_mismatch' && rejected(function () use ($sess, $inst) {
        sm::create_session(['sessionkind' => 'instructor'] + $sess + ['certlevel' => 'institution', 'venueid' => $inst]);
    }) === 'error_session_level_invalid');
    $app = '\local_tm_certification\application_manager';
    check('T19-app-rejects', rejected(function () use ($app, $sess, $inst) {
        $app::submit($sess + ['certlevel' => 'institution', 'venueid' => $inst]);
    }) === 'error_session_level_invalid' && rejected(function () use ($app, $sess, $inst) {
        $app::submit($sess + ['certlevel' => 'basic', 'venueid' => $inst]);
    }) === 'error_app_venue_invalid');

    $sid = 0;
    $teacher = 0;
    foreach (array_keys(cat::instructor_options('basic')) as $uid) {
        try {
            $sid = sm::create_session($sess + ['certlevel' => 'basic', 'venueid' => $ids['basic'], 'instructorid' => $uid]);
            $teacher = $uid;
            break;
        } catch (moodle_exception $e) {
            continue;
        }
    }
    check('T20-session-create', $sid > 0 && sm::get_session($sid)->name === sm::build_session_name('basic'));
    check('T21-in-use-guard', rejected(function () use ($base, $ids) {
        cat::save_venue(['venuecode' => 'ZZ0330Z', 'certlevel' => 'institution'] + $base, $ids['basic']);
    }) === 'error_venue_institution_in_use');
    check('T22-business-rejects', rejected(function () use ($teacher) {
        cat::set_instructor_qualification($teacher, 'institution', true);
    }) !== '' && rejected(function () {
        \local_tm_certification\assessment_manager::save_component(['certlevel' => 'institution']);
    }) !== '' && rejected(function () {
        \local_tm_certification\instructor_certificate_engine::save_template('institution', [], null, 2);
    }) !== '' && array_keys(cat::get_course_mapping_all_levels()) === $exam);

    // Empty list and errors.
    $tx = $DB->start_delegated_transaction();
    $listed = $DB->get_fieldset_select('local_tm_cert_venues', 'id', 'listed = 1');
    $DB->set_field_select('local_tm_cert_venues', 'listed', 0, 'listed = 1');
    list($status, $body) = api::handle('GET');
    if ($listed) {
        list($in, $p) = $DB->get_in_or_equal($listed);
        $DB->set_field_select('local_tm_cert_venues', 'listed', 1, 'id ' . $in, $p);
    }
    $tx->allow_commit();
    check('T23-empty', $status === 200 && $body['ok'] === true && $body['resultCount'] === 0 && $body['results'] === []);
    list($status, $body) = api::handle('GET', function () {
        throw new dml_read_exception('SECRET SQL');
    });
    check('T24-server-error', $status === 500 && $body['ok'] === false && $body['code'] === 'server_error'
        && stripos(json_encode($body), 'secret') === false);
    list($status) = api::handle('POST');
    check('T25-method', $status === 405);
    $CFG->maintenance_enabled = 1;
    list($status, $body) = api::handle('GET');
    $CFG->maintenance_enabled = 0;
    check('T28-maintenance', $status === 503 && $body['ok'] === false && $body['code'] === 'maintenance');

    // Region mapping and merge edge cases.
    $cases = [
        ['台灣', '台北市', 'north'], ['', '臺北市', 'north'], ['Taiwan', 'New Taipei City', 'north'],
        ['', '新北市', 'north'], ['', '宜蘭縣', 'north'], ['台灣', '苗栗縣', 'central'], ['', '雲林', 'central'],
        ['TW', '屏東縣', 'south'], ['', 'Kaohsiung', 'south'], ['', '臺東縣', 'east_islands'],
        ['', '澎湖縣', 'east_islands'], ['日本', '台北市', ''], ['台灣', '未知', ''], ['', '', ''],
        ['台灣', '', 'south', '802 高雄市苓雅區'],
    ];
    foreach (['基隆市' => 'north', '臺北市' => 'north', '新北市' => 'north', '桃園市' => 'north', '新竹市' => 'north',
            '新竹縣' => 'north', '宜蘭縣' => 'north', '苗栗縣' => 'central', '臺中市' => 'central',
            '彰化縣' => 'central', '南投縣' => 'central', '雲林縣' => 'central', '嘉義市' => 'south',
            '嘉義縣' => 'south', '臺南市' => 'south', '高雄市' => 'south', '屏東縣' => 'south',
            '花蓮縣' => 'east_islands', '臺東縣' => 'east_islands', '澎湖縣' => 'east_islands',
            '金門縣' => 'east_islands', '連江縣' => 'east_islands'] as $city => $expected) {
        $cases[] = ['臺灣', $city, $expected];
    }
    $bad = [];
    foreach ($cases as $c) {
        $r = api::locate($c[0], $c[1], $c[3] ?? '');
        if (($r ? $r['region'] : '') !== $c[2]) {
            $bad[] = implode('/', $c);
        }
    }
    check('T26-regions', !$bad, implode('; ', $bad));
    $built = api::build([
        ['id' => 1, 'code' => '', 'name' => 'Same', 'level' => 'basic'],
        ['id' => 2, 'code' => '', 'name' => 'Same', 'level' => 'advanced'],
        ['id' => 3, 'code' => 'b1', 'name' => 'B', 'level' => 'advanced', 'city' => '高雄市'],
        ['id' => 4, 'code' => ' B1 ', 'name' => 'B', 'level' => 'basic'],
        ['id' => 5, 'code' => 'C1', 'name' => 'C', 'level' => 'basic', 'city' => '台北市'],
        ['id' => 6, 'code' => 'D1', 'name' => 'D', 'level' => 'unknown'],
    ]);
    check('T27-merge-edges', array_column($built, 'code') === ['C1', 'B1', '', '']
        && $built[1]['city'] === '高雄市' && count($built[1]['levels']) === 2);
} catch (Throwable $e) {
    check('unexpected', false, $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
}
$cleanup();

$failed = count(array_filter($checks, function ($c) {
    return !$c['ok'];
}));
echo (count($checks) - $failed) . ' passed, ' . $failed . " failed\n";
if (!empty($argv[2])) {
    file_put_contents($argv[2], json_encode($checks, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}
exit($failed ? 1 : 0);
