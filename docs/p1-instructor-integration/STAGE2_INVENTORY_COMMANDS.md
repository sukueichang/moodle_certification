# Stage-2 唯讀盤點（簡化：每站一段指令）

| 項目 | 約定 |
|------|------|
| 目的 | 跨站講師對帳、mig_map `sourceid` 實核、Username／Email／姓名差異、講師↔非講師衝突風險 |
| 口徑 | 系統層級（`context_system`）＋`roles_instruct`，與 Stage-1 **75／78** 一致 |
| 輸出 | **僅 stdout**（不建目錄、不上傳 PHP、不下載 CSV、不跑 PowerShell） |
| 個資 | 以 **HMAC-SHA256** 去識別化；**不**輸出 password／hash／token |
| 對帳 | Owner 兩站各跑一次（**相同**暫存密鑰）→ 把兩段終端機輸出貼回 Agent／維護者完成對帳 |
| 密鑰 | 僅本次盤點使用；用完作廢；**勿**寫入 Git／截圖進 Repo |

**工作目錄：** 先 `cd /tmp`（避免 `setup.php` chdir 警告；**不**改正式目錄權限）。  
**執行身分：** `sudo -u apache -E`（`-E` 保留 HMAC 環境變數）。

---

## 0. 兩站先設定同一暫存密鑰

母站 PuTTY 與 AICC Terminal **各執行一次**（字串須完全相同）：

```bash
cd /tmp
export TM_STAGE2_HMAC_SECRET='請改成僅本次使用的長隨機字串'
```

---

## 1. 母站（TM）— 整段貼上

```bash
cd /tmp
if [ -z "$TM_STAGE2_HMAC_SECRET" ]; then echo "ERROR: set TM_STAGE2_HMAC_SECRET first"; exit 1; fi
sudo -u apache -E php -r '
define("CLI_SCRIPT", true);
require("/usr/moodle/mymoodle/config.php");
global $DB, $CFG;

$secret = getenv("TM_STAGE2_HMAC_SECRET");
if ($secret === false || $secret === "") { fwrite(STDERR, "ERROR: TM_STAGE2_HMAC_SECRET empty\n"); exit(1); }

function s2_norm($s) {
    $s = trim((string)$s);
    if (class_exists("core_text")) { return core_text::strtolower($s); }
    return strtolower($s);
}
function s2_hmac($secret, $s) {
    return hash_hmac("sha256", $s, $secret);
}

$roles = array();
$raw = (string)get_config("local_tm_certification", "roles_instruct");
foreach (preg_split("/\s*,\s*/", $raw, -1, PREG_SPLIT_NO_EMPTY) as $rid) {
    $rid = (int)$rid; if ($rid > 0) { $roles[] = $rid; }
}
$roles = array_values(array_unique($roles));
if (!$roles) { $roles = array(2, 24); }

$sysctx = context_system::instance();
list($ins, $rp) = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED, "r");
$rp["ctx"] = $sysctx->id;

$instrids = $DB->get_fieldset_sql(
    "SELECT DISTINCT ra.userid
       FROM {role_assignments} ra
       JOIN {user} u ON u.id = ra.userid
      WHERE ra.contextid = :ctx AND ra.roleid $ins
        AND u.deleted = 0 AND u.id > 1",
    $rp
);
$instrset = array_fill_keys(array_map("intval", $instrids), true);

$users = $DB->get_records_sql(
    "SELECT id, username, email, firstname, lastname, auth, suspended
       FROM {user} WHERE deleted = 0 AND id > 1 ORDER BY id"
);

$authc = array();
$instr_lines = array();
$all_lines = array();
$by_hu = array();
$by_he = array();
$by_hn = array();

foreach ($users as $u) {
    $uid = (int)$u->id;
    $is_i = isset($instrset[$uid]) ? 1 : 0;
    $hu = s2_hmac($secret, "u|" . s2_norm($u->username));
    $he = s2_hmac($secret, "e|" . s2_norm($u->email));
    $hn = s2_hmac($secret, "n|" . s2_norm($u->firstname) . "\0" . s2_norm($u->lastname));
    if (!isset($by_hu[$hu])) { $by_hu[$hu] = array(); }
    $by_hu[$hu][] = $uid;
    if (s2_norm($u->email) !== "") {
        if (!isset($by_he[$he])) { $by_he[$he] = array(); }
        $by_he[$he][] = $uid;
    }
    if (!isset($by_hn[$hn])) { $by_hn[$hn] = array(); }
    $by_hn[$hn][] = $uid;

    $all_lines[] = "uid={$uid}|instr={$is_i}|auth={$u->auth}|susp={$u->suspended}|hu={$hu}|he={$he}|hn={$hn}";
    if ($is_i) {
        if (!isset($authc[$u->auth])) { $authc[$u->auth] = 0; }
        $authc[$u->auth]++;
        $instr_lines[] = "uid={$uid}|auth={$u->auth}|susp={$u->suspended}|hu={$hu}|he={$he}|hn={$hn}";
    }
}

$dup_u = 0; $dup_e = 0;
foreach ($by_hu as $ids) { if (count($ids) > 1) { $dup_u++; } }
foreach ($by_he as $ids) { if (count($ids) > 1) { $dup_e++; } }

$instr_dup_e_groups = 0;
$instr_touch_dup_e = 0;
foreach ($by_he as $ids) {
    if (count($ids) < 2) { continue; }
    $has_i = false;
    foreach ($ids as $id) { if (isset($instrset[$id])) { $has_i = true; break; } }
    if ($has_i) {
        $instr_dup_e_groups++;
        foreach ($ids as $id) { if (isset($instrset[$id])) { $instr_touch_dup_e++; } }
    }
}

echo "===STAGE2_BEGIN site=tm===\n";
echo "moodle_release=" . $CFG->release . "\n";
echo "wwwroot=" . $CFG->wwwroot . "\n";
echo "roles_instruct=" . implode(",", $roles) . "\n";
echo "context=system id=" . $sysctx->id . "\n";
echo "instructor_count=" . count($instr_lines) . "\n";
echo "user_count=" . count($all_lines) . "\n";
echo "auth_breakdown_instructors=" . json_encode($authc) . "\n";
echo "local_dup_username_groups=" . $dup_u . "\n";
echo "local_dup_email_groups=" . $dup_e . "\n";
echo "dup_email_groups_involving_instructor=" . $instr_dup_e_groups . "\n";
echo "instructor_accounts_in_those_groups=" . $instr_touch_dup_e . "\n";
echo "hmac_algo=hmac-sha256 fields=username,email,firstname+lastname normalized=trim+lower\n";
echo "note=no_password_no_hash_no_raw_pii\n";
echo "===INSTRUCTORS===\n";
foreach ($instr_lines as $line) { echo $line . "\n"; }
echo "===ALL_USERS===\n";
foreach ($all_lines as $line) { echo $line . "\n"; }
echo "===STAGE2_END site=tm===\n";
'
```

預期：`instructor_count=75`（若不符，先停並回報）。

---

## 2. AICC — 整段貼上

（密鑰須與母站相同）

```bash
cd /tmp
if [ -z "$TM_STAGE2_HMAC_SECRET" ]; then echo "ERROR: set TM_STAGE2_HMAC_SECRET first"; exit 1; fi
sudo -u apache -E php -r '
define("CLI_SCRIPT", true);
require("/usr/moodle/mymoodle/config.php");
global $DB, $CFG;

$secret = getenv("TM_STAGE2_HMAC_SECRET");
if ($secret === false || $secret === "") { fwrite(STDERR, "ERROR: TM_STAGE2_HMAC_SECRET empty\n"); exit(1); }

function s2_norm($s) {
    $s = trim((string)$s);
    if (class_exists("core_text")) { return core_text::strtolower($s); }
    return strtolower($s);
}
function s2_hmac($secret, $s) {
    return hash_hmac("sha256", $s, $secret);
}

$roles = array();
$raw = (string)get_config("local_tm_certification", "roles_instruct");
foreach (preg_split("/\s*,\s*/", $raw, -1, PREG_SPLIT_NO_EMPTY) as $rid) {
    $rid = (int)$rid; if ($rid > 0) { $roles[] = $rid; }
}
$roles = array_values(array_unique($roles));
if (!$roles) { $roles = array(2, 24); }

$sysctx = context_system::instance();
list($ins, $rp) = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED, "r");
$rp["ctx"] = $sysctx->id;

$instrids = $DB->get_fieldset_sql(
    "SELECT DISTINCT ra.userid
       FROM {role_assignments} ra
       JOIN {user} u ON u.id = ra.userid
      WHERE ra.contextid = :ctx AND ra.roleid $ins
        AND u.deleted = 0 AND u.id > 1",
    $rp
);
$instrset = array_fill_keys(array_map("intval", $instrids), true);

$maps = array();
$map_rows = 0;
$dup_src = 0;
$dup_tgt = 0;
$missing_tgt = 0;
if ($DB->get_manager()->table_exists("local_tm_cert_mig_map")) {
    $rawmaps = $DB->get_records_select("local_tm_cert_mig_map", "entitytype = ?", array("user"), "", "id, sourceid, targetid");
    $map_rows = count($rawmaps);
    $src_c = array();
    $tgt_c = array();
    foreach ($rawmaps as $m) {
        $tid = (int)$m->targetid;
        $sid = (int)$m->sourceid;
        $maps[$tid] = $sid;
        if (!isset($src_c[$sid])) { $src_c[$sid] = 0; }
        $src_c[$sid]++;
        if (!isset($tgt_c[$tid])) { $tgt_c[$tid] = 0; }
        $tgt_c[$tid]++;
    }
    foreach ($src_c as $c) { if ($c > 1) { $dup_src++; } }
    foreach ($tgt_c as $c) { if ($c > 1) { $dup_tgt++; } }
    $missing_tgt = (int)$DB->count_records_sql(
        "SELECT COUNT(1) FROM {local_tm_cert_mig_map} m
           LEFT JOIN {user} u ON u.id = m.targetid AND u.deleted = 0
          WHERE m.entitytype = ? AND (u.id IS NULL)",
        array("user")
    );
}

$users = $DB->get_records_sql(
    "SELECT id, username, email, firstname, lastname, auth, suspended
       FROM {user} WHERE deleted = 0 AND id > 1 ORDER BY id"
);

$authc = array();
$instr_lines = array();
$all_lines = array();
$map_lines = array();
$with_map = 0;
$by_hu = array();
$by_he = array();

foreach ($users as $u) {
    $uid = (int)$u->id;
    $is_i = isset($instrset[$uid]) ? 1 : 0;
    $hu = s2_hmac($secret, "u|" . s2_norm($u->username));
    $he = s2_hmac($secret, "e|" . s2_norm($u->email));
    $hn = s2_hmac($secret, "n|" . s2_norm($u->firstname) . "\0" . s2_norm($u->lastname));
    if (!isset($by_hu[$hu])) { $by_hu[$hu] = array(); }
    $by_hu[$hu][] = $uid;
    if (s2_norm($u->email) !== "") {
        if (!isset($by_he[$he])) { $by_he[$he] = array(); }
        $by_he[$he][] = $uid;
    }

    $mig = isset($maps[$uid]) ? (int)$maps[$uid] : 0;
    $all_lines[] = "uid={$uid}|instr={$is_i}|auth={$u->auth}|susp={$u->suspended}|hu={$hu}|he={$he}|hn={$hn}|mig_src={$mig}";
    if ($is_i) {
        if (!isset($authc[$u->auth])) { $authc[$u->auth] = 0; }
        $authc[$u->auth]++;
        if ($mig > 0) { $with_map++; }
        $instr_lines[] = "uid={$uid}|auth={$u->auth}|susp={$u->suspended}|hu={$hu}|he={$he}|hn={$hn}|mig_src={$mig}";
    }
}

foreach ($maps as $tid => $sid) {
    $map_lines[] = "target_uid={$tid}|source_uid={$sid}";
}

$dup_u = 0; $dup_e = 0;
foreach ($by_hu as $ids) { if (count($ids) > 1) { $dup_u++; } }
foreach ($by_he as $ids) { if (count($ids) > 1) { $dup_e++; } }

echo "===STAGE2_BEGIN site=aicc===\n";
echo "moodle_release=" . $CFG->release . "\n";
echo "wwwroot=" . $CFG->wwwroot . "\n";
echo "roles_instruct=" . implode(",", $roles) . "\n";
echo "context=system id=" . $sysctx->id . "\n";
echo "instructor_count=" . count($instr_lines) . "\n";
echo "user_count=" . count($all_lines) . "\n";
echo "auth_breakdown_instructors=" . json_encode($authc) . "\n";
echo "user_map_rows=" . $map_rows . "\n";
echo "instructors_with_map=" . $with_map . "\n";
echo "dup_source_groups=" . $dup_src . "\n";
echo "dup_target_groups=" . $dup_tgt . "\n";
echo "missing_targets=" . $missing_tgt . "\n";
echo "local_dup_username_groups=" . $dup_u . "\n";
echo "local_dup_email_groups=" . $dup_e . "\n";
echo "hmac_algo=hmac-sha256 fields=username,email,firstname+lastname normalized=trim+lower\n";
echo "note=no_password_no_hash_no_raw_pii; mig_src identity match requires TM paste\n";
echo "===INSTRUCTORS===\n";
foreach ($instr_lines as $line) { echo $line . "\n"; }
echo "===MIG_MAP_USER===\n";
foreach ($map_lines as $line) { echo $line . "\n"; }
echo "===ALL_USERS===\n";
foreach ($all_lines as $line) { echo $line . "\n"; }
echo "===STAGE2_END site=aicc===\n";
'
```

預期：`instructor_count=78`；`instructors_with_map` 約 7（僅計數；身分核對見下節）。

---

## 3. 對帳邏輯（維護者／Agent；Owner 只需貼兩段輸出）

輸入：`STAGE2_BEGIN site=tm`… 與 `site=aicc`… 全文（含 `ALL_USERS`）。

| 步驟 | 做法 |
|------|------|
| 口徑檢查 | TM `instructor_count≈75`、AICC `≈78`；否則停止 |
| mig_map 實核 | 對每筆 AICC 講師 `mig_src=S>0`：在 TM `ALL_USERS` 找 `uid=S`；比對 `hu`／`he`／`hn` → **match／username_diff／email_diff／name_diff／source_missing** |
| Username 配對 | 兩站講師 `hu` 相同 → username 一致配對 |
| Email 配對 | 兩站講師 `he` 相同（且非空 email 衍生） |
| 姓名差異 | 已 username 或 email 或 mig 配對成功者，比 `hn` |
| 帳號衝突 | 同 `hu` 對到多人；或 `hu` 配對 A 但 `he` 配對 B；或一側 `he` 對多個對側帳 |
| 講師↔非講師 | TM 講師之 `hu`／`he` 落在 AICC `instr=0`；或 AICC 講師落在 TM `instr=0` |
| 僅單站講師 | 講師 `hu`／`he` 在對側講師集合皆無命中（再標 non-instr 命中） |
| Auth | 彙總兩站講師 `auth`；標出 ldap／saml2 |

**禁止**把對帳用的 HMAC 密鑰、原始輸出中的可逆組合寫進 Git。Repo 只保留本 SOP 與彙總統計數字。

---

## 4. Owner 回傳方式

1. 母站跑 §1，複製從 `===STAGE2_BEGIN site=tm===` 到 `===STAGE2_END site=tm===`。  
2. AICC 跑 §2，同樣複製完整區塊。  
3. 兩段一併貼回聊天（可分兩則訊息）。  
4. 作廢 `TM_STAGE2_HMAC_SECRET`（`unset TM_STAGE2_HMAC_SECRET`）。

不需上傳檔案、不需 CSV、不需本機 PowerShell。

---

## 5. 安全

- 不 SELECT `password` 或任何憑證欄位。  
- HMAC 密鑰足夠長、兩站相同、用完即棄。  
- 輸出仍屬「可被暴力／洩密鑰重算」的敏感運維資料：僅受控傳輸，不上 Git。  
