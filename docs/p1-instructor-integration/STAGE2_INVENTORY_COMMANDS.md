# Stage-2 唯讀盤點指令（正式環境）

**目的**：補齊跨站講師對帳所需統計與受控清單（不含 Password Hash）。  
**限制**：僅讀取；不改設定、不寫業務表、不 chmod 正式目錄。  
**執行身分**：`sudo -u apache`（與網站執行身分一致）。  
**工作目錄**：一律先 `cd /tmp`（避免 `setup.php` chdir Permission denied；警告可忽略）。

輸出在 `/tmp/tm_stage2_*`。CSV 含個資：**本機保存／傳交即可，勿 commit 進 Git**。  
**不要**再上傳新的 inventory PHP 到 VM；下列為可直接貼上的 one-liner。

---

## 0. 兩站共通前置

```bash
cd /tmp
```

Moodle 路徑兩站相同：`/usr/moodle/mymoodle`。

---

## 1. 母站（TM）— PuTTY

### 1A. 講師清單＋auth 分布

整段貼上：

```bash
cd /tmp
export OUT=/tmp/tm_stage2_tm_$(date +%Y%m%d)
mkdir -p "$OUT"
sudo -u apache -E php -r '
define("CLI_SCRIPT", true);
require("/usr/moodle/mymoodle/config.php");
global $DB;
$out = getenv("OUT");
if ($out === false || $out === "") { fwrite(STDERR, "OUT missing\n"); exit(1); }
$roles = array_filter(array_map("intval", explode(",", (string)get_config("local_tm_certification", "roles_instruct"))));
if (!$roles) { $roles = array(2, 24); }
list($ins, $params) = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED, "r");
$sql = "SELECT DISTINCT u.id, u.username, u.email, u.firstname, u.lastname, u.auth, u.suspended, u.timemodified
          FROM {user} u
          JOIN {role_assignments} ra ON ra.userid = u.id
         WHERE ra.roleid $ins AND u.deleted = 0
      ORDER BY u.id";
$rows = $DB->get_records_sql($sql, $params);
$authc = array();
foreach ($rows as $u) {
    if (!isset($authc[$u->auth])) { $authc[$u->auth] = 0; }
    $authc[$u->auth]++;
}
$fh = fopen($out . "/tm_instructors.csv", "w");
fputcsv($fh, array("id","username","email","firstname","lastname","auth","suspended","timemodified"));
foreach ($rows as $u) {
    fputcsv($fh, array($u->id, $u->username, $u->email, $u->firstname, $u->lastname, $u->auth, $u->suspended, $u->timemodified));
}
fclose($fh);
echo "OUT=" . $out . "\n";
echo "instructor_count=" . count($rows) . "\n";
echo "auth_breakdown=" . json_encode($authc) . "\n";
echo "csv=" . $out . "/tm_instructors.csv\n";
'
```

### 1B. 重複 Email 群組是否涉及講師

```bash
cd /tmp
export OUT=/tmp/tm_stage2_tm_$(date +%Y%m%d)
mkdir -p "$OUT"
sudo -u apache -E php -r '
define("CLI_SCRIPT", true);
require("/usr/moodle/mymoodle/config.php");
global $DB;
$out = getenv("OUT");
$roles = array_filter(array_map("intval", explode(",", (string)get_config("local_tm_certification", "roles_instruct"))));
if (!$roles) { $roles = array(2, 24); }
list($ins, $rp) = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED, "r");
$rp["empty"] = "";
$instEmails = $DB->get_fieldset_sql(
    "SELECT DISTINCT LOWER(TRIM(u.email)) FROM {user} u
       JOIN {role_assignments} ra ON ra.userid = u.id
      WHERE ra.roleid $ins AND u.deleted = 0 AND u.email <> :empty",
    $rp);
$instSet = array_flip($instEmails);
$groups = $DB->get_records_sql(
    "SELECT LOWER(TRIM(email)) AS e, COUNT(*) AS c,
            GROUP_CONCAT(id ORDER BY id) AS ids,
            GROUP_CONCAT(auth ORDER BY id) AS auths,
            GROUP_CONCAT(username ORDER BY id SEPARATOR \"|\") AS usernames
       FROM {user}
      WHERE deleted = 0 AND email <> :empty
   GROUP BY LOWER(TRIM(email))
     HAVING COUNT(*) > 1",
    array("empty" => ""));
$fh = fopen($out . "/tm_dup_email_groups.csv", "w");
fputcsv($fh, array("email","count","userids","auths","usernames","involves_instructor"));
$hit = 0;
foreach ($groups as $g) {
    $inv = isset($instSet[$g->e]) ? 1 : 0;
    if ($inv) { $hit++; }
    fputcsv($fh, array($g->e, $g->c, $g->ids, $g->auths, $g->usernames, $inv));
}
fclose($fh);
echo "site_duplicate_email_groups=" . count($groups) . "\n";
echo "involves_instructor_groups=" . $hit . "\n";
echo "csv=" . $out . "/tm_dup_email_groups.csv\n";
'
```

---

## 2. AICC — Linux Terminal

### 2A. 講師清單＋mig_map＋auth

```bash
cd /tmp
export OUT=/tmp/tm_stage2_aicc_$(date +%Y%m%d)
mkdir -p "$OUT"
sudo -u apache -E php -r '
define("CLI_SCRIPT", true);
require("/usr/moodle/mymoodle/config.php");
global $DB;
$out = getenv("OUT");
$roles = array_filter(array_map("intval", explode(",", (string)get_config("local_tm_certification", "roles_instruct"))));
if (!$roles) { $roles = array(2, 24); }
list($ins, $params) = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED, "r");
$sql = "SELECT DISTINCT u.id, u.username, u.email, u.firstname, u.lastname, u.auth, u.suspended, u.timemodified
          FROM {user} u
          JOIN {role_assignments} ra ON ra.userid = u.id
         WHERE ra.roleid $ins AND u.deleted = 0
      ORDER BY u.id";
$rows = $DB->get_records_sql($sql, $params);
$maps = array();
if ($DB->get_manager()->table_exists("local_tm_cert_mig_map")) {
    $raw = $DB->get_records_select("local_tm_cert_mig_map", "entitytype = ?", array("user"), "", "id, sourceid, targetid, timemodified");
    foreach ($raw as $m) {
        $maps[(int)$m->targetid] = $m;
    }
}
$authc = array();
$withmap = 0;
$fh = fopen($out . "/aicc_instructors.csv", "w");
fputcsv($fh, array("id","username","email","firstname","lastname","auth","suspended","timemodified","mig_sourceid","has_mig_map"));
foreach ($rows as $u) {
    if (!isset($authc[$u->auth])) { $authc[$u->auth] = 0; }
    $authc[$u->auth]++;
    $sid = "";
    $hm = 0;
    if (isset($maps[(int)$u->id])) {
        $sid = $maps[(int)$u->id]->sourceid;
        $hm = 1;
        $withmap++;
    }
    fputcsv($fh, array($u->id, $u->username, $u->email, $u->firstname, $u->lastname, $u->auth, $u->suspended, $u->timemodified, $sid, $hm));
}
fclose($fh);
$fh2 = fopen($out . "/aicc_user_mig_map.csv", "w");
fputcsv($fh2, array("targetid","sourceid","timemodified"));
foreach ($maps as $m) {
    fputcsv($fh2, array($m->targetid, $m->sourceid, $m->timemodified));
}
fclose($fh2);
echo "OUT=" . $out . "\n";
echo "instructor_count=" . count($rows) . "\n";
echo "auth_breakdown=" . json_encode($authc) . "\n";
echo "instructors_with_map=" . $withmap . "\n";
echo "user_map_rows=" . count($maps) . "\n";
echo "csv_instructors=" . $out . "/aicc_instructors.csv\n";
echo "csv_map=" . $out . "/aicc_user_mig_map.csv\n";
'
```

### 2B. mig_map 品質複核

```bash
cd /tmp
sudo -u apache php -r '
define("CLI_SCRIPT", true);
require("/usr/moodle/mymoodle/config.php");
global $DB;
if (!$DB->get_manager()->table_exists("local_tm_cert_mig_map")) { echo "no_mig_map\n"; exit(0); }
$dupSrc = $DB->get_records_sql(
    "SELECT sourceid, COUNT(*) AS c FROM {local_tm_cert_mig_map}
      WHERE entitytype = ? GROUP BY sourceid HAVING COUNT(*) > 1",
    array("user"));
$dupTgt = $DB->get_records_sql(
    "SELECT targetid, COUNT(*) AS c FROM {local_tm_cert_mig_map}
      WHERE entitytype = ? GROUP BY targetid HAVING COUNT(*) > 1",
    array("user"));
$missing = $DB->count_records_sql(
    "SELECT COUNT(1) FROM {local_tm_cert_mig_map} m
       LEFT JOIN {user} u ON u.id = m.targetid
      WHERE m.entitytype = ? AND (u.id IS NULL OR u.deleted = 1)",
    array("user"));
echo "dup_source_groups=" . count($dupSrc) . "\n";
echo "dup_target_groups=" . count($dupTgt) . "\n";
echo "missing_or_deleted_targets=" . $missing . "\n";
'
```

---

## 3. Owner 本機對帳（跨站；勿在正式站做）

下載：`tm_instructors.csv`、`aicc_instructors.csv`、（可選）`aicc_user_mig_map.csv`、`tm_dup_email_groups.csv`。  
**勿**將結果 commit 進 Repo。

```powershell
$tm   = Import-Csv .\tm_instructors.csv
$aicc = Import-Csv .\aicc_instructors.csv

$tmByUser = @{}
foreach ($r in $tm) { $tmByUser[$r.username] = $r }
$tmByEmail = @{}
foreach ($r in $tm) {
  if ($r.email) {
    $k = $r.email.ToLower()
    if (-not $tmByEmail.ContainsKey($k)) { $tmByEmail[$k] = @() }
    $tmByEmail[$k] += $r
  }
}

$byUser = @()
$byEmail = @()
$conflict = @()
foreach ($a in $aicc) {
  if ($tmByUser.ContainsKey($a.username)) {
    $t = $tmByUser[$a.username]
    $byUser += [pscustomobject]@{
      kind='username'; tm_id=$t.id; aicc_id=$a.id; username=$a.username
      tm_auth=$t.auth; aicc_auth=$a.auth; has_mig=$a.has_mig_map
      tm_email=$t.email; aicc_email=$a.email
    }
  }
  if ($a.email) {
    $e = $a.email.ToLower()
    if ($tmByEmail.ContainsKey($e)) {
      $matches = $tmByEmail[$e]
      if ($matches.Count -gt 1) {
        $conflict += [pscustomobject]@{ kind='email_multi_tm'; email=$e; aicc_id=$a.id; tm_ids=(($matches | ForEach-Object id) -join ',') }
      } else {
        $t = $matches[0]
        $byEmail += [pscustomobject]@{
          kind='email'; tm_id=$t.id; aicc_id=$a.id; email=$e
          tm_user=$t.username; aicc_user=$a.username
          tm_auth=$t.auth; aicc_auth=$a.auth; has_mig=$a.has_mig_map
        }
        if ($tmByUser.ContainsKey($a.username) -and $tmByUser[$a.username].id -ne $t.id) {
          $conflict += [pscustomobject]@{ kind='username_email_disagree'; aicc_id=$a.id; tm_by_user=$tmByUser[$a.username].id; tm_by_email=$t.id }
        }
      }
    }
  }
}

$tmUsers = [System.Collections.Generic.HashSet[string]]::new([string[]]($tm.username))
$aiccUsers = [System.Collections.Generic.HashSet[string]]::new([string[]]($aicc.username))
$tmOnly = ($tm | Where-Object { -not $aiccUsers.Contains($_.username) }).Count
$aiccOnly = ($aicc | Where-Object { -not $tmUsers.Contains($_.username) }).Count
$withMig = ($aicc | Where-Object { $_.has_mig_map -eq '1' }).Count

"tm_count=$($tm.Count) aicc_count=$($aicc.Count) with_mig=$withMig"
"username_matches=$($byUser.Count) email_matches=$($byEmail.Count)"
"conflict_rows=$($conflict.Count) tm_only_username=$tmOnly aicc_only_username=$aiccOnly"
# 需要明細時：$byUser | Export-Csv .\match_username.csv -NoTypeInformation
```

### 對帳分類（決策用）

| 分類 | 定義 |
|------|------|
| 可靠遷移對照 | `has_mig_map=1` 且 sourceid＝母站 user id |
| 可確認既有配對 | 無 map，但 username 或 email **唯一**對上且無衝突 |
| 衝突 | username／email 對到不同人，或母站同 email 多帳 |
| 僅母站／僅 AICC | username 差集（再人工看 email） |
| Auth 注意 | 母站 `ldap`／`saml2` 講師：**不可**假設密碼在 Moodle DB；SSO 票據路徑仍可登入 AICC |

---

## 4. 安全

- 不 SELECT `password`／hash／token／secret。  
- 正式站只跑上述唯讀指令；勿改目錄權限消警告。  
- 個資 CSV 不上 Git。

---

## 5. 請回報的純統計（可遮罩個資）

```
TM: instructor_count=… auth={…} involves_instructor_dup_email_groups=…
AICC: instructor_count=… auth={…} instructors_with_map=… user_map_rows=…
Local: username_matches=… email_matches=… mig_verified=… conflict=… tm_only=… aicc_only=…
ldap_instructors_tm=… saml2_instructors_tm=…
```
