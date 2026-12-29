<?php
/**
 * Offline, read-only comparison of the Google Sheets venue list and AICC venues.
 * No Moodle bootstrap and no network access.
 *
 * php tools/aicc_0330_venue_compare.php <sheet.csv> <aicc_admin_venues.xlsx|csv> <venues_api.json|venue_directory.html> [report.md]
 */

define('MOODLE_INTERNAL', true);
require_once dirname(__DIR__) . '/local_tm_certification/classes/venue_public_api.php';

use local_tm_certification\venue_public_api as api;

function fail($m) {
    fwrite(STDERR, $m . "\n");
    exit(2);
}
if ($argc < 4) {
    fail('Usage: php aicc_0330_venue_compare.php <sheet.csv> <aicc.xlsx|csv> <api.json> [report.md]');
}

// Minimal zip reader so the tool works without the zip extension.
function zip_entry($bin, $name) {
    $eocd = strrpos($bin, "PK\x05\x06");
    if ($eocd === false) {
        fail('Invalid xlsx file');
    }
    $e = unpack('vcount/Vsize/Voff', substr($bin, $eocd + 10, 10));
    $p = $e['off'];
    for ($i = 0; $i < $e['count']; $i++) {
        $c = unpack('vmethod/x8/Vcsize/x4/vnlen/velen/vclen/x8/Vloc', substr($bin, $p + 10, 36));
        if (substr($bin, $p + 46, $c['nlen']) === $name) {
            $l = unpack('vnlen/velen', substr($bin, $c['loc'] + 26, 4));
            $data = substr($bin, $c['loc'] + 30 + $l['nlen'] + $l['elen'], $c['csize']);
            return $c['method'] === 8 ? gzinflate($data) : $data;
        }
        $p += 46 + $c['nlen'] + $c['elen'] + $c['clen'];
    }
    return false;
}

function parse_csv($s) {
    $rows = [];
    $row = [];
    $cell = '';
    $quoted = false;
    $s = rtrim(str_replace("\r\n", "\n", $s), "\n") . "\n";
    $n = strlen($s);
    for ($i = 0; $i < $n; $i++) {
        $ch = $s[$i];
        if ($quoted) {
            if ($ch !== '"') {
                $cell .= $ch;
            } else if ($i + 1 < $n && $s[$i + 1] === '"') {
                $cell .= '"';
                $i++;
            } else {
                $quoted = false;
            }
        } else if ($ch === '"') {
            $quoted = true;
        } else if ($ch === ',' || $ch === "\n") {
            $row[] = $cell;
            $cell = '';
            if ($ch === "\n") {
                if ($row !== ['']) {
                    $rows[] = $row;
                }
                $row = [];
            }
        } else {
            $cell .= $ch;
        }
    }
    return $rows;
}

function read_table($file) {
    if (!is_readable($file)) {
        fail("Cannot read $file");
    }
    if (preg_match('/\.xlsx$/i', $file)) {
        $bin = file_get_contents($file);
        $text = function ($node) {
            $out = '';
            foreach ($node->getElementsByTagName('t') as $t) {
                $out .= $t->textContent;
            }
            return $out;
        };
        $load = function ($xml) {
            $d = new DOMDocument();
            $d->loadXML($xml, LIBXML_NONET);
            return $d;
        };
        $shared = [];
        if (($x = zip_entry($bin, 'xl/sharedStrings.xml')) !== false) {
            foreach ($load($x)->getElementsByTagName('si') as $si) {
                $shared[] = $text($si);
            }
        }
        $rows = [];
        foreach ($load((string)zip_entry($bin, 'xl/worksheets/sheet1.xml'))->getElementsByTagName('row') as $r) {
            $row = array_fill(0, 8, '');
            foreach ($r->getElementsByTagName('c') as $c) {
                $i = ord($c->getAttribute('r')) - 65;
                $v = $c->getElementsByTagName('v')->item(0);
                $type = $c->getAttribute('t');
                $val = $type === 'inlineStr' ? $text($c) : ($v ? $v->textContent : '');
                $row[$i] = $type === 's' ? $shared[(int)$val] : $val;
            }
            $rows[] = $row;
        }
        return $rows;
    }
    return parse_csv(preg_replace('/^\xEF\xBB\xBF/', '', file_get_contents($file)));
}
function norm($s) {
    return str_replace('臺', '台', preg_replace('/\s+/u', '', $s));
}
function truthy($s) {
    return in_array(strtolower(trim($s)), ['true', '1', '是', 'yes', '✓'], true);
}
function region_of($country, $city) {
    $p = api::locate($country, $city);
    return $p ? api::region_labels()[$p['region']] : '';
}
$labels = api::level_labels();
$order = array_keys($labels);
function lv(array $codes) {
    global $labels;
    $out = [];
    foreach ($labels as $c => $l) {
        if (in_array($c, $codes, true)) {
            $out[] = $l;
        }
    }
    return $out ? implode('、', $out) : '無';
}

// Sheet.
$t = read_table($argv[1]);
$head = array_map('trim', array_shift($t));
foreach (array_merge(['編號', '學校名稱', '縣市', '地區', '顯示', '排序'], array_values($labels)) as $need) {
    if (!in_array($need, $head, true)) {
        fail("Sheet column missing: $need");
    }
}
$sheet = [];
foreach ($t as $r) {
    $r = array_combine($head, array_pad(array_slice($r, 0, count($head)), count($head), ''));
    if (trim($r['學校名稱']) === '') {
        continue;
    }
    $codes = [];
    foreach ($labels as $c => $l) {
        if (truthy($r[$l])) {
            $codes[] = $c;
        }
    }
    $sheet[] = ['code' => strtoupper(trim($r['編號'])), 'name' => trim($r['學校名稱']), 'city' => trim($r['縣市']),
        'region' => trim($r['地區']), 'levels' => $codes, 'show' => truthy($r['顯示']),
        'order' => is_numeric($r['排序']) ? (float)$r['排序'] : 9999];
}
usort($sheet, function ($a, $b) {
    return $a['order'] <=> $b['order'];
});

// AICC export (all exam-level rows) plus API (listed rows in API order).
$source = 'API 產生時間 ';
$raw = (string)@file_get_contents($argv[3]);
// Also accept the saved "venue directory" HTML page, available before 0.33.0 is installed.
if (preg_match('#<script(?=[^>]*aicc-venue-directory-data)[^>]*>(.*?)</script>#s', $raw, $m)) {
    $dir = json_decode($m[1], true);
    $source = '由合格考場頁推算';
    $raw = json_encode(['ok' => true, 'generatedAt' => '', 'results' => api::build($dir['venues'])]);
}
$json = json_decode($raw, true);
if (!is_array($json) || empty($json['ok']) || !isset($json['results'])) {
    fail('API file is not a successful venues response');
}
$key = function ($code, $name) {
    $code = strtoupper(trim($code));
    return $code !== '' ? $code : '#' . norm($name);
};
$aicc = [];
$t = read_table($argv[2]);
array_shift($t);
foreach ($t as $r) {
    $codes = array_values(array_intersect(array_map('trim', explode(',', $r[3])), $order));
    if (!$codes) {
        continue;
    }
    $aicc[$key($r[0], $r[1])] = ['code' => strtoupper(trim($r[0])), 'name' => trim($r[1]), 'city' => trim($r[2]),
        'levels' => $codes, 'public' => [], 'region' => region_of('', $r[2]), 'pos' => null];
}
if (!$aicc) {
    fail('No venues found in the AICC export');
}
foreach ($json['results'] as $pos => $v) {
    $k = $key($v['code'], $v['name']);
    $pub = array_column($v['levels'], 'code');
    $aicc[$k] = ['code' => $v['code'], 'name' => $v['name'], 'city' => $v['city'],
        'levels' => array_values(array_unique(array_merge(isset($aicc[$k]) ? $aicc[$k]['levels'] : [], $pub))),
        'public' => $pub, 'region' => $v['region'], 'pos' => $pos + 1];
}

// Match by code, then by normalized name among the rest.
$pairs = [];
$onlysheet = [];
$rest = $aicc;
$pending = [];
foreach ($sheet as $i => $s) {
    if ($s['code'] !== '' && isset($rest[$s['code']])) {
        $pairs[$i] = [$s, $rest[$s['code']]];
        unset($rest[$s['code']]);
    } else {
        $pending[$i] = $s;
    }
}
foreach ($pending as $i => $s) {
    $found = false;
    foreach ($rest as $k => $a) {
        if (norm($a['name']) === norm($s['name'])) {
            $pairs[$i] = [$s, $a];
            unset($rest[$k]);
            $found = true;
            break;
        }
    }
    if (!$found) {
        $onlysheet[] = $s;
    }
}
ksort($pairs);

$md = '';
$sec = function ($title, array $cols, array $rows) use (&$md) {
    $md .= "\n## {$title}（" . count($rows) . "）\n\n";
    if (!$rows) {
        $md .= "無。\n";
        return;
    }
    $md .= '| ' . implode(' | ', $cols) . " |\n|" . str_repeat('---|', count($cols)) . "\n";
    foreach ($rows as $r) {
        $md .= '| ' . implode(' | ', array_map(function ($c) {
            $c = trim(str_replace(["|", "\n"], ['／', ' '], (string)$c));
            return $c === '' ? '—' : $c;
        }, $r)) . " |\n";
    }
};

$both = $diff = $lvl = $vis = $reg = $seq = [];
foreach ($pairs as $p) {
    list($s, $a) = $p;
    $id = $s['code'] . ' ' . $s['name'];
    $both[] = [$s['code'], $s['name'], $a['code'], $a['name']];
    foreach (['code' => '考場編號', 'name' => '名稱', 'city' => '縣市'] as $f => $n) {
        if ($s[$f] !== $a[$f]) {
            $diff[] = [$id, $n, $s[$f], $a[$f], norm($s[$f]) === norm($a[$f]) ? '僅臺／台或空白不同' : ''];
        }
    }
    if (lv($s['levels']) !== lv($a['levels']) || ($s['show'] && lv($s['levels']) !== lv($a['public']))) {
        $lvl[] = [$id, lv($s['levels']), lv($a['levels']), lv($a['public'])];
    }
    $ispub = (bool)$a['public'];
    if ($s['show'] !== $ispub || ($s['show'] && count($a['public']) < count($a['levels']))) {
        $vis[] = [$id, $s['show'] ? '顯示' : '隱藏', lv($a['public']), lv(array_diff($a['levels'], $a['public']))];
    }
    if ($s['region'] !== $a['region']) {
        $reg[] = [$id, $s['region'], $a['region']];
    }
    if ($s['show'] && $ispub) {
        $seq[] = [$s['order'], $a['pos'], $id];
    }
}
foreach ($sheet as $s) {
    $derived = region_of('', $s['city']);
    if ($derived !== $s['region']) {
        $reg[] = [$s['code'] . ' ' . $s['name'] . '（以 Sheets 縣市套用 AICC 規則）', $s['region'], $derived];
    }
}

$seqrows = [];
$bypos = array_column($seq, 1);
sort($bypos);
foreach ($seq as $n => $q) {
    $rank = array_search($q[1], $bypos) + 1;
    if ($rank !== $n + 1) {
        $seqrows[] = [$q[2], $n + 1, $rank];
    }
}
$inst = [];
foreach ($sheet as $s) {
    if (in_array('institution', $s['levels'], true)) {
        $match = '無對應考場';
        foreach ($pairs as $p) {
            if ($p[0] === $s) {
                $match = in_array('institution', $p[1]['public'], true) ? 'AICC 已公開' : 'AICC 未公開機構版';
            }
        }
        $inst[] = [$s['code'], $s['name'], 'Sheets', $match];
    }
}
foreach ($aicc as $a) {
    if (in_array('institution', $a['public'], true)) {
        $inst[] = [$a['code'], $a['name'], 'AICC', '已公開'];
    }
}

$md .= "# Google Sheets 與 AICC 考場差異\n\nSheets：" . count($sheet) . ' 個考場。AICC：' . count($aicc)
    . ' 個考場（' . $source . $json['generatedAt'] . "）。\n"
    . "比對方式：先比考場編號，再比名稱（忽略臺／台與空白）。AICC Excel 不含機構版，因此未公開的機構版不在本次資料內。\n";
$sec('兩邊皆存在', ['Sheets 編號', 'Sheets 名稱', 'AICC 編號', 'AICC 名稱'], $both);
$sec('僅 Google Sheets', ['編號', '名稱', '縣市', '等級', '顯示'], array_map(function ($s) {
    return [$s['code'], $s['name'], $s['city'], lv($s['levels']), $s['show'] ? '是' : '否'];
}, $onlysheet));
$sec('僅 AICC', ['編號', '名稱', '縣市', '全部等級', '公開等級'], array_map(function ($a) {
    return [$a['code'], $a['name'], $a['city'], lv($a['levels']), lv($a['public'])];
}, array_values($rest)));
$sec('名稱、縣市、編號不同', ['考場', '欄位', 'Sheets', 'AICC', '備註'], $diff);
$sec('認證等級不一致', ['考場', 'Sheets', 'AICC 全部', 'AICC 公開'], $lvl);
$sec('公開狀態不一致', ['考場', 'Sheets', 'AICC 公開', 'AICC 隱藏'], $vis);
$sec('機構版考場', ['編號', '名稱', '來源', '狀態'], $inst);
$sec('排序差異（兩邊皆公開者的相對順序）', ['考場', 'Sheets', 'AICC'], $seqrows);
$sec('地區分類差異', ['考場', 'Sheets', 'AICC'], $reg);

if (!empty($argv[4])) {
    file_put_contents($argv[4], $md);
} else {
    echo $md;
}
