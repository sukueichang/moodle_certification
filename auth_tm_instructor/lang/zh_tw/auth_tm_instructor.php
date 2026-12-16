<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Traditional Chinese strings for auth_tm_instructor.
 *
 * @package    auth_tm_instructor
 * @copyright  2026 TM Online Training
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'TM 講師帳號（TM Online Training 密碼）';
$string['auth_tm_instructordescription'] = '講師帳號的密碼由 TM Online Training 母站驗證與變更，本站不儲存也不驗證任何本機密碼。僅限安裝於 AICC 站。';
$string['settings_info'] = '此驗證方式沒有獨立設定。母站網址、共用金鑰與整合開關皆於 <strong>local_tm_certification</strong>（網站管理 &gt; 外掛 &gt; 本地外掛 &gt; TM 認證）設定。整合關閉時，使用此驗證方式的講師帳號無法透過它登入。';

$string['err_bridge_missing'] = '無法使用講師登入：TM 橋接元件未安裝或版本過舊，請聯絡管理員。';
$string['err_bridge_disabled'] = '透過 TM Online Training 的講師登入目前已關閉，請聯絡管理員。';
$string['err_bridge_error'] = '無法與 TM Online Training 完成此要求，請稍後再試。';
$string['err_invalid_user'] = '無法處理此要求。';
$string['err_username_locked'] = '已連結 TM Online Training 的講師帳號，使用者名稱不可變更。';
$string['err_peer_disabled'] = '目前無法透過 TM Online Training 驗證講師登入：整合已關閉，或無法連線至 TM Online Training。請稍後再試，或聯絡管理員。';
$string['err_auth_fail'] = '帳號或密碼不正確。';
$string['err_conflict'] = 'TM Online Training 上的帳號與本帳號發生衝突，請聯絡管理員。';
$string['err_uncertain'] = 'TM Online Training 回應結果不確定，密碼未變更，請稍後再試。';
$string['err_rate_limited'] = '嘗試次數過多，請稍候再試。';
$string['err_validation'] = 'TM Online Training 拒絕此要求（資料無效或不符合密碼政策）。';
$string['err_auth_unsupported_password'] = '您的 TM Online Training 帳號使用目錄或外部登入（例如公司目錄），該系統不允許從這裡檢查或變更此密碼，未做任何變更。請使用登入頁的「講師登入」按鈕，並依公司既有流程變更密碼。';
$string['login_sso_button'] = '講師登入（TM Online Training）';

$string['privacy:metadata:tm_peer'] = 'TM Online Training 母站，負責驗證與變更講師密碼。';
$string['privacy:metadata:tm_peer:username'] = '使用者名稱，用於讓母站辨識帳號。';
$string['privacy:metadata:tm_peer:password'] = '登入時輸入的密碼或變更密碼時的新密碼，經 HTTPS 傳送，不會儲存於本站。';
