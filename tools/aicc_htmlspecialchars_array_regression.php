<?php
/**
 * BUG-001 regression: Moodle 3.10 html_writer::script second argument is a URL.
 *
 * Passing ['src' => $url] makes html_writer::attribute() call s() on an array,
 * which calls htmlspecialchars() and prints the weblib.php warning on Dashboard.
 *
 * No Moodle install required. Does not claim a live site test.
 *
 * Usage: php tools/aicc_htmlspecialchars_array_regression.php
 *
 * @package    local_tm_certification
 */

define('MOODLE_INTERNAL', true);

$results = [];
$fail = 0;

/**
 * @param string $id
 * @param bool $ok
 * @param string $detail
 */
function aicc_check($id, $ok, $detail) {
    global $results, $fail;
    $results[] = [
        'id' => $id,
        'result' => $ok ? 'PASS' : 'FAIL',
        'detail' => $detail,
    ];
    if (!$ok) {
        $fail++;
    }
}

/**
 * Moodle 3.10.4 s() → htmlspecialchars(). PHP 7.2 warns; PHP 8+ throws.
 *
 * @param mixed $var
 * @return string
 */
function aicc_moodle310_s($var) {
    if ($var === false) {
        return '0';
    }
    return preg_replace(
        '/&#(\d+|x[0-9a-f]+);/i',
        '&#$1;',
        htmlspecialchars($var, ENT_QUOTES | ENT_HTML401 | ENT_SUBSTITUTE)
    );
}

/**
 * Moodle 3.10.4 html_writer::attribute() (non-moodle_url branch).
 *
 * @param string $name
 * @param mixed $value
 * @return string
 */
function aicc_moodle310_attribute($name, $value) {
    if ($value === null) {
        return '';
    }
    return ' ' . $name . '="' . aicc_moodle310_s($value) . '"';
}

/**
 * Moodle 3.10.4 html_writer::script($jscode, $url).
 *
 * @param string $jscode
 * @param mixed $url
 * @return string
 */
function aicc_moodle310_script($jscode, $url = null) {
    if ($jscode) {
        return '<script>' . $jscode . '</script>';
    } else if ($url) {
        return '<script' . aicc_moodle310_attribute('src', $url) . '></script>';
    }
    return '';
}

/**
 * @param callable $fn
 * @return int Count of htmlspecialchars-array failures (warning or TypeError)
 */
function aicc_count_htmlspecialchars_array_failures($fn) {
    $hits = 0;
    set_error_handler(function ($errno, $errstr) use (&$hits) {
        if (stripos($errstr, 'htmlspecialchars') !== false
            && (stripos($errstr, 'array') !== false || stripos($errstr, 'string') !== false)) {
            $hits++;
        }
        return true;
    });
    try {
        $fn();
    } catch (\TypeError $e) {
        if (stripos($e->getMessage(), 'htmlspecialchars') !== false) {
            $hits++;
        }
    } catch (\ValueError $e) {
        if (stripos($e->getMessage(), 'htmlspecialchars') !== false) {
            $hits++;
        }
    }
    restore_error_handler();
    return $hits;
}

$jsurl = '/local/tm_certification/javascript/dashboard_shell.js';

$badhits = aicc_count_htmlspecialchars_array_failures(function () use ($jsurl) {
    aicc_moodle310_script('', ['src' => $jsurl]);
});
aicc_check(
    'BUG001-REPRO',
    $badhits > 0,
    'Moodle 3.10 script("", ["src"=>url]) must surface htmlspecialchars array failure (hits=' . $badhits . ')'
);

$goodhtml = '';
$goodhits = aicc_count_htmlspecialchars_array_failures(function () use ($jsurl, &$goodhtml) {
    $goodhtml = aicc_moodle310_script('', $jsurl);
});
aicc_check(
    'BUG001-FIX-API',
    $goodhits === 0 && strpos($goodhtml, 'src="' . $jsurl . '"') !== false,
    'script("", $url) emits src without htmlspecialchars array failure'
);

$pluginroot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'local_tm_certification';
$antipattern = [];
$libcallok = false;
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pluginroot));
foreach ($iterator as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
    }
    $src = file_get_contents($file->getPathname());
    if ($src === false) {
        continue;
    }
    $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($pluginroot) + 1));
    if (preg_match('/html_writer::script\s*\(\s*[\'"][\'"]\s*,\s*\[/', $src)) {
        $antipattern[] = $rel;
    }
    if ($rel === 'lib.php'
        && preg_match('/html_writer::script\s*\(\s*[\'"][\'"]\s*,\s*\$jsurl\s*\)/', $src)) {
        $libcallok = true;
    }
}

aicc_check(
    'BUG001-SCAN',
    empty($antipattern),
    empty($antipattern)
        ? 'no html_writer::script("", [attributes]) in plugin PHP'
        : 'anti-pattern still present: ' . implode(', ', $antipattern)
);
aicc_check(
    'BUG001-LIB',
    $libcallok,
    'lib.php dashboard inject uses html_writer::script("", $jsurl)'
);

$dash = file_get_contents($pluginroot . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'dashboard_helper.php');
aicc_check(
    'BUG001-LANG-ATTR',
    is_string($dash)
        && strpos($dash, "'aria-label' => get_string('aicc_lang_switch'") !== false
        && strpos($dash, "html_writer::link(\$url, \$label, [") !== false
        && strpos($dash, "'class' => \$current === \$code ? 'is-active' : ''") !== false,
    'language switch attributes are strings (get_string / class), not nested arrays'
);
aicc_check(
    'BUG001-NAV-ONCLICK',
    is_string($dash) && strpos($dash, "s.classList.remove('is-nav-open')") !== false,
    'nav onclick is a string, not an array'
);

$lines = [];
foreach ($results as $row) {
    $lines[] = $row['id'] . ' ' . $row['result'] . ' ' . $row['detail'];
    echo $lines[count($lines) - 1] . PHP_EOL;
}

$summary = ($fail === 0) ? 'PASS' : 'FAIL';
echo $summary . ' ' . (count($results) - $fail) . '/' . count($results) . PHP_EOL;

$evidenceDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'docs' . DIRECTORY_SEPARATOR . 'aicc'
    . DIRECTORY_SEPARATOR . 'material-center' . DIRECTORY_SEPARATOR . 'evidence';
if (!is_dir($evidenceDir)) {
    mkdir($evidenceDir, 0777, true);
}
file_put_contents(
    $evidenceDir . DIRECTORY_SEPARATOR . 'htmlspecialchars_array_test.json',
    json_encode(
        [
            'summary' => $summary,
            'pass' => count($results) - $fail,
            'fail' => $fail,
            'php' => PHP_VERSION,
            'results' => $results,
        ],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    )
);

exit($fail === 0 ? 0 : 1);
