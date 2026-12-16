<?php
/**
 * Traditional Chinese language strings for local_tm_certification.
 *
 * @package    local_tm_certification
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'TM 檢定管理';
$string['privacy:metadata'] = 'TM 檢定管理外掛會為授權使用者儲存檢定場次與證書相關資料。';

$string['tm_certification:manage'] = '管理檢定設定與場次';
$string['tm_certification:approve'] = '審核檢定開課申請';
$string['tm_certification:instruct'] = '作為檢定講師';
$string['tm_certification:examinee'] = '作為檢定學員';
$string['tm_certification:viewdashboard'] = '檢視檢定儀表板';

$string['nav_main'] = '檢定管理';
$string['nav_dashboard'] = '檢定儀表板';
$string['nav_my_certificates'] = '我的證書';
$string['nav_permissions'] = '角色指派';
$string['nav_plugin_about'] = '外掛版本';
$string['nav_sessions'] = '檢定場次';
$string['nav_venues'] = '考場維護';
$string['nav_instructor_levels'] = '講師等級授權與效期';
$string['instructor_levels_section'] = '各講師等級授權';
$string['instructor_validity_save'] = '儲存效期設定';
$string['instructor_validity_saved'] = '已儲存講師效期設定。';
$string['instructor_validity_moved_hint'] = '效期設定已併入「講師等級授權與效期」頁，正在導向…';
$string['nav_legacy_migrate'] = '舊帳姓名／編號遷移';
$string['nav_quickentry'] = '檢定快捷入口';

$string['setting_plugin_version'] = '已安裝版本';
$string['setting_plugin_version_desc'] = '目前 local_tm_certification 版本：<strong>{$a}</strong>';

$string['setting_dashboard_heading'] = 'Dashboard 顯示';
$string['setting_dashboard_where'] = '儀表板會出現在：① Moodle<strong>網站首頁</strong>／<strong>我的首頁</strong>區塊；② 左側導覽「檢定管理」；③ 直接開啟 <code>/local/tm_certification/index.php</code>。若仍看不到，請至「邏輯身分 ↔ Moodle 角色」指派角色，並清除快取。';
$string['setting_dashboard_enabled'] = '啟用檢定儀表板';
$string['setting_dashboard_enabled_desc'] = '關閉後，多數使用者看不到儀表板入口（管理者仍可進入外掛設定）。';
$string['setting_dashboard_show_manage'] = '顯示管理儀表板視圖';
$string['setting_dashboard_show_manage_desc'] = '允許具備管理／審核身分者看到管理儀表板。';
$string['setting_dashboard_show_instruct'] = '顯示講師儀表板視圖';
$string['setting_dashboard_show_instruct_desc'] = '允許講師儀表板。';
$string['setting_dashboard_show_examinee'] = '顯示學員儀表板視圖';
$string['setting_dashboard_show_examinee_desc'] = '允許學員儀表板。';
$string['setting_coursemap_heading'] = '檢定等級對應課程';
$string['setting_coursemap_desc'] = '建立場次時不再手動選 Moodle 課程，系統依檢定等級自動帶入此處對應。';
$string['setting_coursemap_one'] = '{$a} 對應 Moodle 課程';
$string['setting_coursemap_instructor'] = '認證講師專區 Moodle 課程';
$string['setting_coursemap_instructor_desc'] = '僅具備講師身分者會被選入此課程；不用於學員名冊開通。';
$string['setting_coursemap_access_heading'] = '課程入口開通規則';
$string['setting_coursemap_access_desc'] = '學員加入該等級場次名冊後開通對應課程；講師開通全部等級對應課程與認證講師專區。既有 Moodle 選課不批次清除（不溯及既往）。僅在離開該等級最後一筆有效名冊時，非講師才可能被移出該等級課程。自動隱藏對應課程功能已暫緩（尚有不在外掛名冊內但需進課的學員）。';

$string['dashboard_home_title'] = 'AI協作型機械手臂能力檢定';
$string['dashboard_home_title_manage'] = 'AI協作型機械手臂能力檢定';
$string['dashboard_home_title_instruct'] = 'AI協作型機械手臂能力檢定';
$string['dashboard_home_title_examinee'] = 'AI協作型機械手臂能力檢定';
$string['dashboard_open_full'] = '開啟完整頁面';
$string['dashboard_open_full_link'] = '完整儀表板 →';
$string['dashboard_hidden_admin_hint'] = '檢定儀表板目前對一般使用者關閉。';
$string['dash_view_manage'] = '管理';
$string['dash_view_instruct'] = '講師';
$string['dash_view_examinee'] = '學員';

$string['setting_roles_heading'] = '邏輯身分 ↔ Moodle 角色';
$string['setting_roles_intro'] = '將站台上的 Moodle 角色對應到邏輯身分。請勿在程式寫死角色短名——在此調整對應即可。使用者若已具備對應 capability，亦視為擁有該身分。';
$string['setting_roles_manage'] = '管理身分角色';
$string['setting_roles_manage_desc'] = '視為檢定管理者的角色（設定、手動開課等）。';
$string['setting_roles_approve'] = '審核身分角色';
$string['setting_roles_approve_desc'] = '可審核開課申請的角色（管理者永遠可審核）。';
$string['setting_roles_instruct'] = '講師身分角色';
$string['setting_roles_instruct_desc'] = '視為檢定講師的角色。';
$string['setting_roles_examinee'] = '學員身分角色';
$string['setting_roles_examinee_desc'] = '視為檢定學員的角色。';
$string['setting_roles_view_dashboard'] = '額外可開啟儀表板的角色';
$string['setting_roles_view_dashboard_desc'] = '除上述身分外，額外允許開啟儀表板入口的角色（選用）。';
$string['setting_auto_role_examinee'] = '加入檢定名冊時自動指派的學員角色';
$string['setting_auto_role_examinee_desc'] = '講師／管理員手動或批次將學員加入場次時（含新建帳、補發編號、既有編號），自動在系統層級「加上」此 Moodle 角色；不會移除使用者原有角色。選「不自動指派」則略過。';
$string['setting_auto_role_examinee_none'] = '— 不自動指派 —';

$string['error_view_access_denied'] = '您沒有使用檢定外掛的權限。';
$string['error_dashboard_disabled'] = '管理員已關閉檢定儀表板。';
$string['error_dashboard_view_none'] = '您的帳號目前沒有可用的儀表板視圖。請管理員指派檢定身分，或開啟對應的儀表板顯示。';
$string['error_session_name_required'] = '請填寫場次名稱。';
$string['error_session_level_invalid'] = '檢定等級無效。';
$string['error_session_time_invalid'] = '結束時間必須晚於開始時間。';
$string['error_session_course_invalid'] = '找不到對應的 Moodle 課程。';
$string['error_batch_email_invalid'] = '請輸入有效的 Email。';
$string['error_batch_name_required'] = '請填寫名字與姓氏。';
$string['error_batch_user_invalid'] = '建立 Moodle 帳號失敗。';
$string['error_moodle_manual_enrol_disabled'] = '本站未啟用手動選課（manual enrol）。';
$string['error_moodle_manual_instance_missing'] = '無法為此課程建立手動選課實體。';
$string['error_moodle_manual_role_not_configured'] = '手動選課尚未設定預設角色。';
$string['error_moodle_enrol_verify_failed'] = '無法確認 Moodle 課程選課結果。';
$string['error_session_venue_required'] = '請選擇考場地點。';
$string['error_session_venue_level_mismatch'] = '所選考場不符合此檢定等級，或已停用。';
$string['error_session_instructor_required'] = '請指定授課講師。';
$string['error_session_instructor_level_mismatch'] = '此講師尚未取得本等級授課資格，請先完成等級授權。';
$string['error_venue_code_required'] = '請填寫考場代碼。';
$string['error_venue_code_duplicated'] = '同一檢定等級下，考場代碼不可重複。';
$string['error_venue_name_required'] = '請填寫考場名稱。';
$string['error_instructor_cert_date_invalid'] = '證書日期格式錯誤，請使用有效日期。';

$string['dash_hello'] = '{$a}，您好';
$string['dash_product_title'] = 'AI協作型機械手臂能力檢定';
$string['dash_manage_title'] = 'AI協作型機械手臂能力檢定';
$string['dash_instruct_title'] = 'AI協作型機械手臂能力檢定';
$string['dash_examinee_title'] = 'AI協作型機械手臂能力檢定';
$string['dash_manage_cover_hint'] = '';
$string['dash_instructor_cover_hint'] = '';
$string['dash_instructor_cover_certified'] = '取得證書日：{$a}';
$string['dash_instructor_cover_renewed'] = 'Renew 證書日：{$a}';
$string['dash_examinee_cover_hint'] = '';
$string['dash_badge_instructor_level'] = '{$a}';
$string['dash_badge_instructor_level_none'] = '尚未採認';
$string['dash_badge_instructor_level_placeholder'] = '尚未採認';
$string['dash_badge_exam_level'] = '{$a}';
$string['dash_badge_exam_level_none'] = '尚無證書';
$string['dash_badge_exam_level_placeholder'] = '尚無證書';
$string['dash_badge_candidate_id'] = '{$a}';
$string['dash_badge_valid_placeholder'] = '有效';
$string['dash_badge_kpi_pending'] = '待審 {$a}';
$string['dash_badge_kpi_open'] = '進行中場次 {$a}';
$string['dash_badge_status_valid'] = '有效';
$string['dash_badge_status_expired'] = '已過期';
$string['dash_badge_status_pending'] = '待補日期';

$string['dash_section_pending'] = '待審申請';
$string['dash_section_sessions_manage'] = '場次';
$string['dash_section_my_sessions'] = '我的授課';
$string['dash_section_my_applications'] = '我的申請';
$string['dash_section_my_exams'] = '我的場次';
$string['dash_home_section_pending'] = '待處理';
$string['dash_home_section_next_teach'] = '下一場授課';
$string['dash_home_section_my_apps'] = '我的申請';
$string['dash_home_section_next_exam'] = '下一場考試';
$string['dash_empty_placeholder'] = '目前沒有場次。';
$string['dash_empty_exams'] = '目前尚未被加入任何檢定場次。';
$string['dash_empty_sessions'] = '目前沒有場次。';
$string['examinee_start_written'] = '開始筆試';
$string['examinee_start_written_wait'] = '場次開始後即可進入筆試';
$string['examinee_view_result'] = '檢視成績';
$string['examinee_session_instructor'] = '講師 {$a}';
$string['result_page_title'] = '檢定成績';
$string['result_section_session'] = '場次資訊';
$string['result_section_scores'] = '成績結果';
$string['result_meta_level'] = '等級';
$string['result_meta_when'] = '時間';
$string['result_meta_venue'] = '考場';
$string['result_meta_instructor'] = '講師';
$string['result_col_item'] = '項目';
$string['result_col_detail'] = '結果';
$string['result_item_written'] = '筆試';
$string['result_item_practical'] = '術科';
$string['result_item_overall'] = '總結果';
$string['result_practical_score'] = '分數 {$a}';
$string['result_practical_pending'] = '尚未輸入';
$string['result_overall_pass'] = '通過';
$string['result_overall_fail'] = '未通過';
$string['result_overall_pending'] = '尚待判定';
$string['result_download_cert'] = '下載檢定證書';
$string['result_back'] = '返回場次列表';
$string['error_result_not_enrolled'] = '您不在此場次名冊中，無法查看成績。';
$string['dash_home_section_past_exams'] = '已結束場次';
$string['dash_section_upcoming_exams'] = '進行中／即將到來';
$string['dash_section_past_exams'] = '已結束場次';
$string['dash_empty_next_exam'] = '目前沒有即將到來的考試。';
$string['dash_empty_past_exams'] = '尚無已結束的場次。';
$string['dash_pending_later'] = '';

$string['dash_action_create_session'] = '新增場次';
$string['dash_action_manage_sessions'] = '全部場次';
$string['dash_action_apply'] = '申請開課';
$string['dash_action_review'] = '全部';
$string['dash_action_review_apps'] = '審核申請';
$string['dash_action_temp_enrol'] = '新增學員';
$string['dash_action_practical'] = '輸入成績';
$string['dash_action_roster'] = '名單';
$string['dash_action_all_exams'] = '全部場次';
$string['dash_action_cert_batch'] = '證書批次下載';
$string['dash_pending_count'] = '待審 {$a}';
$string['dash_empty_applications'] = '目前沒有申請。';
$string['dash_app_line'] = '{$a->level} · {$a->when} · {$a->status}';
$string['dash_kpi_pending'] = '待審申請';
$string['dash_kpi_open'] = '進行中場次';
$string['dash_kpi_week'] = '本週學員';
$string['dash_session_people'] = '{$a} 人';

$string['cert_page_title'] = '我的證書';
$string['cert_page_intro'] = '';
$string['cert_empty'] = '尚無證書紀錄。';
$string['cert_section_instructor'] = '認證講師採認';
$string['cert_section_exam'] = '檢定證書';
$string['cert_instructor_none'] = '您目前沒有講師等級採認。請管理員於「講師等級授權」設定後再查看。';
$string['cert_instructor_level_item'] = '認證講師 · {$a}';
$string['cert_instructor_status_line'] = '效期狀態：{$a}';
$string['cert_instr_status_valid'] = '有效';
$string['cert_instr_status_expired'] = '已過期';
$string['cert_instr_status_pending'] = '待補日期';
$string['cert_exam_pending'] = '檢定證書清單將對照各等級課程的 Moodle 證書活動（含已可領但尚未按 View certificate 者）。';
$string['cert_exam_no_plugin'] = '尚未安裝 mod_customcert，無法列出檢定證書。';
$string['cert_exam_empty'] = '目前沒有可顯示的檢定證書（請確認已對照課程、已選課，且活動條件已達成）。';
$string['cert_col_level'] = '等級';
$string['cert_col_course'] = '課程';
$string['cert_col_status'] = '狀態';
$string['cert_col_issued'] = '核發時間';
$string['cert_col_action'] = '操作';
$string['cert_status_issued'] = '已核發';
$string['cert_status_receivable'] = '可領取（尚未按 View）';
$string['cert_action_view'] = '檢視／下載證書';
$string['cert_candidate_id_line'] = '考生編號：{$a}';
$string['cert_instructor_expires'] = '到期日 {$a}';
$string['cert_instructor_validity_months'] = '效期 {$a} 個月';
$string['setting_instr_validity_heading'] = '認證講師效期（依等級）';
$string['setting_instr_validity_desc'] = '自「取得證書日／Renew 日」（取較晚者）起算，各等級效期月數可不同。儲存後立即套用到所有講師。若開啟「授課自動延長」，最後授課日也會納入起算並即時重新判定有效／過期。';
$string['setting_instr_extend_teaching'] = '授課自動延長效期';
$string['setting_instr_extend_teaching_desc'] = '勾選後：以取得／Renew／最後授課日中較晚者起算效期，並立即追溯重算所有講師狀態。取消勾選則僅看取得／Renew 日。';
$string['cert_renewal_deadline_label'] = '更新效期期限：';
$string['cert_renewal_deadline_urgent'] = '需立即更新';
$string['cert_renewal_deadline_until'] = '{$a}';
$string['cert_renewal_deadline_pending'] = '待補取得／Renew 日期';
$string['cert_extend_teaching_on'] = '目前已啟用「授課自動延長效期」（最後授課日會納入計算）。';
$string['setting_instr_validity_months'] = '{$a}：效期（月）';
$string['setting_instr_validity_months_desc'] = '正整數月數，預設 12。';
$string['instructor_levels_validity_hint'] = '目前各等級效期設定（於「認證講師效期」調整）：';
$string['instructor_levels_validity_item'] = '{$a->level} {$a->months} 個月';
$string['dash_badge_instructor_level_status'] = '{$a->level}';
$string['task_refresh_instructor_expiry'] = '檢定：統計認證講師證書效期';
$string['error_app_instructor_expired'] = '您的講師效期已過，請立即更新講師資格後再安排課程。';
$string['error_session_instructor_expired'] = '您的講師效期已過，請立即更新講師資格後再安排課程。';
$string['error_app_no_qualified_level'] = '您目前沒有可用的講師資格，請先請管理員於「講師等級授權」完成採認後再申請開課。';
$string['roster_csv_username'] = '帳號';
$string['roster_csv_fullname'] = '姓名';
$string['roster_csv_password'] = '預設密碼';
$string['roster_csv_institution'] = '所屬單位';

$string['perm_page_intro'] = '將 Moodle 角色指派給各邏輯身分。設定立即生效。亦可至「網站管理 → 使用者 → 權限 → 定義角色」直接授予對應 capability。';
$string['perm_saved'] = '角色對應已儲存。';
$string['perm_save'] = '儲存角色對應';
$string['perm_open_moodle_roles'] = '開啟 Moodle 角色指派';

$string['level_basic'] = '初級';
$string['level_intermediate'] = '中級';
$string['level_advanced'] = '高級';

$string['session_create'] = '建立場次';
$string['session_edit'] = '編輯場次';
$string['session_name'] = '場次名稱';
$string['session_name_prefix'] = '[';
$string['session_name_suffix'] = '檢定課程';
$string['session_name_auto_hint'] = '系統自動命名：依檢定等級產生。';
$string['session_name_fixed_rule'] = '場次名稱固定為「[等級]檢定課程」。請改由下方選擇考場與日期。';
$string['session_level'] = '檢定等級';
$string['session_venue'] = '考場地點';
$string['session_venue_none'] = '— 請先選擇等級後再選考場 —';
$string['session_time'] = '日期／時間';
$string['session_start'] = '開始';
$string['session_end'] = '結束';
$string['session_course'] = '對應 Moodle 課程';
$string['session_course_help'] = '加入此場次的學員會以手動選課方式報名此課程。若先不選，僅寫入外掛名冊。';
$string['session_course_none'] = '— 尚未對應 —';
$string['session_instructor'] = '指定授課講師';
$string['session_instructor_none'] = '— 尚未指定 —';
$string['session_status'] = '狀態';
$string['session_status_open'] = '進行中';
$string['session_status_ended'] = '已結束';
$string['session_status_closed'] = '已結束';
$string['session_status_hint'] = '結束時間一到會自動變「已結束」。僅管理員可手動重新開啟；刪除後講師完全看不到。';
$string['session_enrol_count'] = '學員數';
$string['session_roster'] = '學員名單';
$string['session_end'] = '標示已結束';
$string['session_ended'] = '場次已標示為已結束。';
$string['session_reopen'] = '重新開啟';
$string['session_reopened'] = '場次已重新開啟（若結束時間已過，已自動延長一天供調整）。';
$string['session_delete'] = '刪除場次';
$string['session_deleted'] = '場次及其名冊已刪除。';
$string['session_delete_confirm'] = '確定刪除此場次？名冊與場次資料將永久移除，講師將無法再看到。';
$string['session_close'] = '標示已結束';
$string['session_closed'] = '場次已標示為已結束。';
$string['session_list_hint'] = '結束時間到後自動變成「已結束」：講師仍可見、可看名單／成績，但不能再新增學員。刪除＝資料移除，僅管理員可操作。';
$string['session_ended_no_enrol_hint'] = '此場次已結束，無法再新增學員（手動或批次）。仍可查看名單與輸入成績。';
$string['session_ended_no_enrol_hint_short'] = '場次已結束，無法再新增學員。';
$string['error_session_ended_no_enrol'] = '此場次已結束，無法再加入學員。';
$string['session_saved'] = '場次已儲存。';
$string['session_empty'] = '尚無場次，請先建立一筆。';

$string['venue_name'] = '考場名稱';
$string['venue_code'] = '考場代碼';
$string['venue_active'] = '啟用';
$string['venue_passedat'] = '通過日期';
$string['venue_add'] = '新增／編輯考場';
$string['venue_save'] = '儲存考場';
$string['venue_saved'] = '考場設定已儲存。';
$string['venue_empty'] = '尚未建立考場。';

$string['instructor_levels_intro'] = '請為講師勾選可授課的檢定等級（初級／中級／高級可同時持有）。建立或申請場次時，只會顯示符合該場次等級的講師。採認結果會顯示於講師的「我的證書」。';
$string['instructor_levels_saved'] = '講師等級授權已更新。';
$string['instructor_levels_empty'] = '目前沒有可用的講師名單。請先在設定頁指派「講師身分角色」，並確認該角色已在系統層級指派給使用者。';
$string['instructor_certifiedat'] = '取得證書日';
$string['instructor_renewedat'] = 'Renew 證書日';

$string['enrol_add_heading'] = '新增學員';
$string['enrol_add_examinee'] = '加入場次';
$string['enrol_empty'] = '點「新增學員」單筆加入或批次上傳。';
$string['enrol_cancel'] = '移除';
$string['enrol_cancelled'] = '已自場次移除該學員。';
$string['enrol_remove_confirm_title'] = '確認移除學員';
$string['enrol_remove_user_line'] = '學員：{$a->name}（帳號 {$a->username}／{$a->email}）';
$string['enrol_remove_will_delete'] = '此學員尚未登入過。繼續將會自本場次移除，並刪除該 Moodle 帳號。是否繼續？';
$string['enrol_remove_keep_account'] = '繼續將僅自本場次移除名單，不會刪除 Moodle 帳號。';
$string['enrol_remove_will_release_id'] = '此為首次且尚無筆試／術科紀錄之檢定參與（現場 QR／點名不計）。考生編號將釋出，之後可再核發。';
$string['enrol_remove_will_restore_password'] = '密碼將還原為加入檢定名冊前的設定。';
$string['enrol_remove_continue'] = '確認繼續移除';
$string['enrol_removed_deleted_user'] = '已自場次移除 {$a->name}，並刪除未使用帳號 {$a->username}。';
$string['enrol_removed_keep_user'] = '已自場次移除 {$a->name}。帳號 {$a->username} 已保留。';
$string['enrol_removed_released_id'] = '已釋出考生編號。';
$string['enrol_removed_restored_password'] = '已還原密碼。';
$string['enrol_added_created'] = '已建立 Moodle 帳號並將 {$a} 加入場次。';
$string['enrol_added_linked'] = '已連結既有帳號 {$a} 並加入場次（密碼已重設）。';
$string['enrol_added_linked_keep_auth'] = '已連結既有帳號 {$a} 並加入場次（LDAP／外部登入，密碼未改，請用原公司帳密）。';
$string['enrol_initial_password'] = '登入密碼：{$a}';
$string['enrol_password_hint'] = '加入時會將密碼重設為「Tmai」+考生編號；成功後會顯示明文密碼，亦可下載名單取得。';
$string['enrol_no_course_hint'] = '此場次尚未對應 Moodle 課程——僅寫入外掛名冊（不會同步課程選課）。若您已在設定中對照等級→課程，請重新整理本頁；系統會自動帶入目前對照。';

$string['nav_applications'] = '開課申請審核';
$string['setting_attendance_map_heading'] = '等級→出缺席活動對照';
$string['setting_attendance_map_desc'] = '請選擇課程中「既有」的出缺席活動（course module）。外掛不會自動新建出缺席活動；核准開課時只會在選定活動內新增上課時段。';
$string['setting_attendance_map_one'] = '{$a} 對照出缺席活動';
$string['setting_attendance_none'] = '— 尚未對照 —';

$string['app_apply_title'] = '申請開課';
$string['app_apply_intro'] = '請選擇您有授權的檢定等級、考場與時段後送出申請。學員名單請於場次核准後，至該場次「新增學員」再加入。';
$string['app_submit'] = '送出申請';
$string['app_submit_success'] = '申請 #{$a} 已送出，等待審核。';
$string['app_applicant_note'] = '給審核者的備註（選填）';
$string['app_applicant_note_short'] = '申請備註';
$string['app_manager_note'] = '審核備註（選填）';
$string['app_manager_note_short'] = '審核備註';
$string['app_note_empty'] = '申請人未填寫備註。';
$string['app_roster_hint_label'] = '學員名單';
$string['app_roster_hint'] = '可選填 CSV 學員名單；上傳後會先預覽，確認無誤才送出。帳號與考生編號會在申請「核准」時正式建立。';
$string['app_submit_learners'] = '已附帶草稿名單 {$a} 人。';
$string['app_preview_title'] = '確認申請內容';
$string['app_preview_session'] = '課程資訊';
$string['app_preview_roster'] = '學員名單預覽';
$string['app_preview_roster_count'] = '共 {$a} 人';
$string['app_preview_confirm_hint'] = '請確認人數與姓名無誤後再送出；送出後進入待審。';
$string['app_preview_confirm'] = '確認無誤，送出申請';
$string['app_preview_back'] = '返回修改';
$string['app_review_title'] = '開課申請審核';
$string['app_status'] = '狀態';
$string['app_status_pending'] = '待審';
$string['app_status_approved'] = '已核准';
$string['app_status_rejected'] = '已駁回';
$string['app_col_id'] = '編號';
$string['app_col_applicant'] = '申請人';
$string['app_col_session'] = '場次';
$string['app_col_learners'] = '名單';
$string['app_empty_list'] = '此篩選條件下尚無申請。';
$string['app_action_approve'] = '核准';
$string['app_action_reject'] = '駁回';
$string['app_action_delete'] = '刪除';
$string['app_status_deleted'] = '已自申請人畫面移除';
$string['app_delete_confirm'] = '將此申請自申請人畫面隱藏？若已核准，場次不受影響。管理員仍可在審核列表看到此筆。';
$string['app_deleted'] = '已自申請人畫面隱藏此申請。';
$string['app_confirm_approve'] = '確認核准';
$string['app_confirm_reject'] = '確認駁回';
$string['app_approve_success'] = '已核准，並建立場次 #{$a}。';
$string['app_approve_attendance_skipped'] = '因該等級尚未對照出缺席活動，已略過建立上課時段。';
$string['app_reject_success'] = '申請已駁回。';
$string['error_app_venue_required'] = '請選擇考場。';
$string['error_app_venue_invalid'] = '所選考場與此等級不符或未啟用。請在考場維護確認該考場的「檢定等級」是否為您選的等級，並已勾選啟用；換等級後請重新選擇考場。';
$string['error_app_instructor_not_qualified'] = '此講師尚未取得本等級授課資格，請先完成等級授權。';
$string['error_app_applicant_not_qualified'] = '您尚未取得本等級申請資格，請先請管理員完成講師等級授權。';
$string['error_app_course_unmapped'] = '此等級尚未對應 Moodle 課程，請先請管理員設定等級→課程對照。';
$string['error_app_not_pending'] = '此申請不是待審狀態。';
$string['error_app_not_found'] = '找不到此申請。';
$string['error_app_delete_pending'] = '待審申請不可刪除，請先核准或駁回。';
$string['error_app_already_deleted'] = '此申請已自申請人畫面移除。';

$string['candidate_id'] = '考生編號';
$string['enrol_candidate_id'] = '考生編號：{$a}';
$string['batch_upload_heading'] = '批次上傳學員';
$string['batch_csv_lastname'] = '姓';
$string['batch_csv_firstname'] = '名';
$string['batch_csv_email'] = '信箱';
$string['batch_csv_institution'] = '學校名';
$string['batch_upload_intro'] = '請上傳公版 CSV（欄位：姓、名、信箱、學校名）。新帳號的「帳號」=考生編號。預覽分三種情境，確認後才寫入。';
$string['batch_upload_intro_short'] = 'CSV 欄位：姓、名、信箱、學校名。帳號＝考生編號；寫入時密碼重設為「Tmai」+編號。確認預覽後才寫入。';
$string['batch_upload_file'] = '學員 CSV';
$string['batch_download_template'] = '下載 CSV 公版';
$string['batch_preview'] = '預覽上傳';
$string['batch_preview_title'] = '上傳預覽';
$string['batch_preview_summary'] = '共 {$a->total} 人：全新 {$a->new} · 補發編號 {$a->issue} · 既有編號 {$a->keep}';
$string['batch_preview_total'] = '共 {$a} 人';
$string['batch_preview_new'] = '全新 {$a}';
$string['batch_preview_keep'] = '既有編號 {$a}';
$string['batch_scenario'] = '情境';
$string['batch_scenario_new'] = '全新學員';
$string['batch_scenario_issue_id'] = '補發編號';
$string['batch_scenario_keep_id'] = '既有編號';
$string['batch_scenario_prereq_ok'] = '可加入（已通過前一等級）';
$string['batch_scenario_prereq_fail'] = '不符合條件';
$string['batch_candidate_pending'] = '確認後核發';
$string['batch_confirm_commit'] = '確認寫入';
$string['batch_commit_result'] = '批次完成：成功 {$a->ok}、失敗 {$a->failed}。';
$string['batch_commit_skipped'] = '已略過不符合條件 {$a} 人。';
$string['batch_preview_eligible'] = '可加入 {$a}';
$string['batch_preview_blocked'] = '不符合 {$a}';
$string['batch_upload_intro_prereq'] = '中／高級不新建帳：以 Email 查找既有學員，並檢查是否已通過前一等級（筆試若必要＋術科：外掛成績或對照出缺席之〔參〕）。寫入時密碼重設為「Tmai」+編號。預覽確認後只寫入符合條件者。';
$string['batch_password_reset_hint'] = '確認寫入後，可加入者密碼皆會重設為「Tmai」+考生編號；請下載學員名單取得完整帳密。';
$string['batch_commit_passwords_note'] = '密碼已重設為預設規則。';
$string['batch_commit_keep_auth_note'] = '外部登入帳號（如 LDAP）密碼未改，請用原公司帳密簽到。';
$string['batch_commit_password_more'] = '（另有 {$a} 人請下載名單查看）';
$string['prereq_single_hint'] = '中／高級請輸入學員 Email（優先查找）。系統不新建帳，並檢查是否已通過前一等級。';
$string['prereq_none_eligible'] = '名單中無人符合前置條件，無法送出。請修正後重新上傳。';
$string['prereq_col_reason'] = '不符合原因';
$string['prereq_reason_account_not_found'] = '查無此帳號';
$string['prereq_reason_written_fail'] = '前一等級筆試未通過';
$string['prereq_reason_practical_fail'] = '前一等級術科未通過';
$string['prereq_reason_no_candidate_id'] = '尚無考生編號（請先完成初級）';
$string['prereq_reason_prev_level_not_passed'] = '前一等級尚未通過';
$string['error_prereq_blocked'] = '不符合前置條件：{$a}';
$string['error_prereq_account_not_found'] = '查無此帳號，中／高級不可新建帳。';
$string['error_prereq_no_candidate_id'] = '此學員尚無考生編號。';
$string['error_batch_csv_empty'] = 'CSV 檔案是空的。';
$string['error_batch_csv_header'] = 'CSV 表頭必須包含「姓」「名」「信箱」欄位（亦接受英文 lastname／firstname／email）。';
$string['error_batch_csv_row_email'] = '第 {$a} 列：信箱無效。';
$string['error_batch_csv_row_name'] = '第 {$a} 列：姓與名為必填。';
$string['error_batch_csv_row_dup'] = '檔案中 Email 重複：{$a}';
$string['error_batch_csv_has_errors'] = 'CSV 有錯誤：{$a}';
$string['error_batch_preview_expired'] = '預覽已過期，請重新上傳 CSV。';
$string['error_candidate_allocate_failed'] = '無法核發考生編號，請重試。';
$string['error_candidate_id_in_use'] = '考生編號 {$a} 已被其他有效帳號使用，無法綁定。請聯絡管理員確認編號資料。';
$string['error_candidate_id_invalid'] = '考生編號須為 6 位數字。';
$string['error_candidate_id_cannot_clear'] = '此處不可清空考生編號。若需釋出編號，請自場次名單移除（依釋出規則）。';
$string['candidate_id_checking'] = '考生編號檢查失敗，請重試。';
$string['profile_category_candidate'] = 'TM 檢定';
$string['batch_commit_first_error'] = '（{$a->email}：{$a->error}）';
$string['error_candidate_year_full'] = '民國 {$a} 年考生編號流水號已滿（999）。';

$string['roster_export_login_csv'] = '下載登入名單';
$string['roster_export_login_hint'] = '含 Moodle 登入帳號、姓名、預設密碼（Tmai+考生編號）、所屬單位。';
$string['roster_back'] = '返回';
$string['roster_back_list'] = '返回名單';
$string['enrol_empty_title'] = '尚無學員';
$string['enrol_mode_single'] = '單筆加入';
$string['enrol_mode_batch'] = '批次上傳';
$string['enrol_single_preview_hint'] = '填寫後先預覽情境（全新／既有編號等），確認後才寫入並重設密碼。';
$string['enrol_no_course_hint_short'] = '此場次尚未對應 Moodle 課程，僅寫入外掛名冊。';

$string['setting_assess_heading'] = '筆試術科設定';
$string['setting_assess_desc'] = '設定各等級筆試／術科項目（每個術科可各自連出缺席活動）。總通過＝所有啟用項目皆過。';
$string['setting_assess_legacy_heading'] = '舊門檻設定（升級保留）';
$string['setting_assess_legacy_desc'] = '這些設定值升級不會清除。該等級已有評量項目後，通過判定以評量項目為準。';
$string['nav_assess_components'] = '筆試術科設定';
$string['assess_components_intro'] = '依等級新增筆試（測驗）與術科（手動分數，可多項、各自及格分與出缺席活動）。打分後系統立刻在該術科連動的出缺席寫〔參〕／〔缺〕。舊設定升級會複製成項目且不刪除。總通過＝所有「啟用」項目都通過。';
$string['assess_att_per_comp_hint'] = '進階提示：同一個等級若有兩個術科，請分別選兩個出缺席活動；若誤連同一個活動，同一時段的〔參〕／〔缺〕會互相覆寫。';
$string['assess_section_components'] = '各等級評量項目';
$string['assess_linked_activity'] = '連動活動';
$string['assess_linked_attendance'] = '出缺席 cmid {$a}';
$string['attendance_map_moved_hint'] = '等級→出缺席已併入各術科項目設定（筆試術科設定），正在導向…';
$string['assess_redirect_hint'] = '筆試術科設定已移至營運選單專用頁，正在導向…';
$string['assess_redirect_button'] = '開啟筆試術科設定';
$string['assess_legacy_settings_link'] = '開啟舊版評量設定（參考／種子來源）';
$string['assess_add_edit'] = '新增／編輯評量項目';
$string['assess_code'] = '代碼';
$string['assess_code_help'] = '同等級內唯一識別（例如 written、practical、practical_b）。限英數與底線。';
$string['assess_type'] = '類型';
$string['assess_type_manual'] = '手動分數 → 自動寫出缺席〔參〕／〔缺〕';
$string['assess_type_quiz'] = 'Moodle 測驗（筆試）';
$string['assess_type_attendance'] = '只讀出缺席〔參〕（少用）';
$string['assess_label'] = '顯示名稱';
$string['assess_passscore'] = '及格分數';
$string['assess_passscore_help'] = '手動術科：在成績頁輸入 0～100。分數 ≥ 此門檻 → 外掛寫入「此項目連動」出缺席的〔參〕；未達 →〔缺〕。';
$string['assess_sortorder'] = '排序';
$string['assess_quizcmid'] = '測驗活動';
$string['assess_attendancecmid'] = '連動出缺席活動';
$string['assess_attendancecmid_help'] = '手動術科：存分數後寫〔參〕／〔缺〕到此活動。只讀類型：直接讀此活動的〔參〕。一個等級多個術科時請選不同活動。';
$string['assess_pass_via_present'] = '〔參〕＝通過';
$string['practical_attendance_hint'] = '類型為「出缺席活動」的術科會讀取連動的出缺席紀錄（〔參〕＝通過）。請在 Moodle 出缺席活動登錄；此頁只顯示狀態。';
$string['practical_attendance_readonly_hint'] = '部分項目為只讀出缺席〔參〕（非輸入分數）。';
$string['assess_required'] = '總通過必過';
$string['assess_active'] = '啟用';
$string['assess_inactive'] = '停用';
$string['assess_save'] = '儲存評量項目';
$string['assess_deactivate'] = '停用';
$string['assess_component_saved'] = '已儲存評量項目。';
$string['assess_component_deactivated'] = '已停用（歷史成績保留）。';
$string['assess_empty_level'] = '此等級尚無評量項目。';
$string['assess_reseed_level'] = '從舊設定建立';
$string['assess_reseed_ok'] = '已從舊設定建立（僅在該等級原本沒有項目時）。';
$string['practical_multi_hint'] = '此等級有多個術科項目。請分別輸入分數；各項目會立刻寫入各自連動的出缺席〔參〕／〔缺〕。';
$string['practical_no_manuals'] = '此等級沒有啟用的手動評量項目，請先到「筆試術科設定」新增。';
$string['error_assess_code'] = '評量項目代碼無效。';
$string['error_assess_code_dup'] = '此等級已有相同代碼。';
$string['error_assess_type'] = '評量項目類型無效。';
$string['error_assess_label'] = '請填寫顯示名稱。';
$string['error_assess_level_mismatch'] = '評量項目與場次等級不符。';
$string['error_assess_not_manual'] = '僅能對啟用的手動評量項目輸入分數。';
$string['error_assess_no_manual'] = '此等級尚未設定手動評量項目。';
$string['error_assess_score_range'] = '術科分數須介於 0～100。';
$string['error_invalid_level'] = '無效的檢定等級。';
$string['error_attendance_cm_invalid'] = '所選出缺席活動無效或不是出缺席模組。';

$string['setting_written_enabled'] = '{$a}：需要筆試';
$string['setting_written_enabled_desc'] = '啟用後，總通過需筆試＋術科皆過；關閉則僅看術科。';
$string['setting_written_quiz'] = '{$a}：筆試測驗活動';
$string['setting_written_quiz_none'] = '— 尚未對照 —';
$string['setting_written_pass'] = '{$a}：筆試及格分數';
$string['setting_written_pass_desc'] = 'Moodle 測驗成績需達此分數（與測驗成績項目同分制）。';
$string['setting_practical_pass'] = '{$a}：術科及格分數';
$string['setting_practical_pass_desc'] = '術科分數需大於等於此值才算通過（預設 90）。';

$string['practical_page_title'] = '輸入成績';
$string['practical_section_title'] = '學員成績';
$string['practical_threshold_label'] = '及格門檻：{$a}';
$string['practical_threshold_short'] = '及格 {$a}';
$string['practical_threshold_rule'] = '術科 ≥ {$a} 為通過';
$string['practical_written_hint'] = '此等級另需筆試。筆試結果由對照的 Moodle 測驗讀取；請於下方輸入術科分數。';
$string['practical_written_hint_short'] = '筆試由 Moodle 測驗讀取；請輸入術科分數後儲存（達標自動寫〔參〕／未達寫〔缺〕）。';
$string['practical_needs_written'] = '需筆試';
$string['practical_score'] = '術科分數';
$string['practical_result'] = '術科結果';
$string['practical_result_short'] = '術科';
$string['practical_pass'] = '通過';
$string['practical_fail'] = '未通過';
$string['practical_pending'] = '未輸入';
$string['practical_save'] = '儲存成績';
$string['practical_save_result'] = '已儲存：成功 {$a->ok}、失敗 {$a->fail}。';
$string['practical_attendance_partial'] = '其中 {$a} 筆已存外掛，但出缺席同步略過（請檢查出缺席對照）。';
$string['practical_blank_skip'] = '空白列不儲存';
$string['practical_empty_hint'] = '請先至名單新增學員後再輸入成績。';
$string['practical_goto_roster'] = '前往名單';
$string['written_result'] = '筆試結果';
$string['written_result_short'] = '筆試';
$string['written_not_required'] = '不需筆試';
$string['written_no_score'] = '尚無測驗成績';
$string['written_no_score_short'] = '尚無成績';
$string['written_pass_with_score'] = '通過（{$a}）';
$string['written_fail_with_score'] = '未通過（{$a}）';
$string['written_pass_short'] = '通過 {$a}';
$string['written_fail_short'] = '未通過 {$a}';
$string['error_enrol_cancelled'] = '此學員已自場次移除。';

$string['setting_notify_heading'] = '通知';
$string['setting_notify_desc'] = '以 Moodle 郵件寄出。寄信失敗不阻斷審核、建帳或存成績。名單移除並刪除帳號時不寄信。';
$string['setting_notify_enabled'] = '啟用檢定通知';
$string['setting_notify_enabled_desc'] = '關閉後，下列各項皆不寄信。';
$string['setting_notify_app_review'] = '開課申請審核結果';
$string['setting_notify_app_review_desc'] = '核准：通知原申請者；若開課講師不同人，另通知講師（指派）。駁回：只通知申請者。';
$string['setting_notify_new_account'] = '新建學員帳號';
$string['setting_notify_new_account_desc'] = '新建立帳號時寄送帳號、預設密碼與場次資訊。';
$string['setting_notify_enrol_existing'] = '既有學員加入場次';
$string['setting_notify_enrol_existing_desc'] = '預設關閉。開啟後，將既有帳號加入場次時也寄通知。';

$string['notify_app_approved_subject'] = '【{$a->sitename}】開課申請已核准：{$a->name}';
$string['notify_app_approved_body'] = '您好，

您的開課申請已核准。

場次：{$a->name}
等級：{$a->level}
時間：{$a->when} – {$a->endwhen}
考場：{$a->venue}

請登入系統查看：{$a->siteurl}/local/tm_certification/index.php
';
$string['notify_instructor_assigned_subject'] = '【{$a->sitename}】您已被指派為檢定場次講師：{$a->name}';
$string['notify_instructor_assigned_body'] = '您好，

您已被指派為下列檢定場次的授課講師。

場次：{$a->name}
等級：{$a->level}
時間：{$a->when} – {$a->endwhen}
考場：{$a->venue}

請登入系統查看：{$a->siteurl}/local/tm_certification/index.php
';
$string['notify_app_rejected_subject'] = '【{$a->sitename}】開課申請未通過（{$a->level}）';
$string['notify_app_rejected_body'] = '您好，

您申請的開課（等級：{$a->level}，預定開始：{$a->when}）未獲核准。

審核備註：{$a->note}

如有疑問請聯絡管理員。
';
$string['notify_new_account_subject'] = '【{$a->sitename}】檢定帳號已建立：{$a->name}';
$string['notify_new_account_body'] = '您好 {$a->fullname}，

已為您建立檢定登入帳號，並加入場次。

場次：{$a->name}
時間：{$a->when}
考場：{$a->venue}
帳號：{$a->username}
考生編號：{$a->candidateid}
預設密碼：{$a->password}

請盡快登入並視需要修改密碼：{$a->siteurl}/login/index.php
';
$string['notify_enrol_existing_subject'] = '【{$a->sitename}】您已加入檢定場次：{$a->name}';
$string['notify_enrol_existing_body'] = '您好 {$a->fullname}，

您已被加入下列檢定場次。

場次：{$a->name}
時間：{$a->when}
考場：{$a->venue}
帳號：{$a->username}
考生編號：{$a->candidateid}

登入：{$a->siteurl}/login/index.php
';
$string['notify_no_note'] = '（無）';
$string['notify_venue_none'] = '（未指定）';
$string['notify_candidate_pending'] = '（待核發）';
$string['notify_password_unchanged'] = '（沿用原密碼／預設規則）';
$string['cert_col_pass'] = '通過';
$string['cert_pass_ok'] = '通過';
$string['cert_pass_fail'] = '未通過';
$string['cert_pass_pending'] = '未判定';
$string['cert_download_one'] = '下載證書';
$string['cert_download_not_passed'] = '僅本場判定通過後可下載證書。';
$string['cert_download_unavailable'] = '此學員尚無 Moodle 可領／已核發證書。';
$string['cert_download_customcert_missing'] = '尚未安裝 mod_customcert。';
$string['cert_download_course_unmapped'] = '此等級尚未對照 Moodle 課程。';
$string['cert_batch_title'] = '證書批次下載';
$string['cert_batch_session_title'] = '本場證書下載';
$string['cert_batch_site_title'] = '證書批次下載';
$string['cert_batch_pick_level'] = '證書等級';
$string['cert_batch_apply_level'] = '套用';
$string['cert_batch_level_hint'] = '預計下載名單依等級分開保存；切換等級會換成該等級的名單。';
$string['cert_batch_mode_session'] = '本場通過者';
$string['cert_batch_mode_search'] = '搜尋全站';
$string['cert_batch_level'] = '等級：{$a}';
$string['cert_batch_switch_search'] = '改為搜尋全站';
$string['cert_batch_switch_session'] = '改為本場通過者';
$string['cert_batch_session_passed'] = '本場已通過';
$string['cert_batch_count'] = '已選 {$a} 項';
$string['cert_batch_no_passed'] = '本場尚無判定通過的學員。';
$string['cert_batch_make_summary'] = '產生下載摘要';
$string['cert_batch_search_heading'] = '搜尋並挑選';
$string['cert_batch_search_placeholder'] = 'Email、考生編號或姓名';
$string['cert_batch_search_hint'] = '可搜尋全站考生。同一人若有多等級證書會分列顯示；按「加入」只加該等級。更換關鍵字不會清空已選。';
$string['cert_batch_search_empty'] = '找不到符合的考生。';
$string['cert_batch_col_action'] = '操作';
$string['cert_batch_col_level'] = '證書等級';
$string['cert_batch_add'] = '加入';
$string['cert_batch_already_in_cart'] = '已加入預計名單';
$string['cert_batch_cart_heading'] = '預計下載名單';
$string['cert_batch_cart_empty'] = '名單是空的，請先搜尋並依等級加入。';
$string['cert_batch_clear_cart'] = '清空';
$string['cert_batch_remove'] = '移除';
$string['cert_batch_summary_heading'] = '下載前摘要';
$string['cert_batch_summary_ok'] = '可下載 {$a}';
$string['cert_batch_summary_miss'] = '無證書 {$a}';
$string['cert_batch_summary_hint'] = '「有證書」＝ Moodle customcert 已核發或可領取。無證書者略過，不擋整批；確認後打包 zip。';
$string['cert_batch_col_moodle'] = 'Moodle 證書（{$a}）';
$string['cert_batch_col_moodle_short'] = 'Moodle 證書';
$string['cert_batch_col_result'] = '結果';
$string['cert_batch_result_include'] = '將納入 zip';
$string['cert_batch_result_include_n'] = '將納入（{$a} 份 PDF）';
$string['cert_batch_result_skip'] = '略過（不擋整批）';
$string['cert_batch_all_levels'] = '一次處理所有等級';
$string['cert_batch_by_level'] = '依等級挑選';
$string['cert_batch_level_pick_hint'] = '搜尋結果依證書等級分列；只加入需要的等級，zip 不會帶入未選等級。';
$string['cert_batch_multilevel_hint'] = '每位已選學員會檢查初／中／高對照證書；有的等級一併打包，沒有的略過。';
$string['cert_batch_summary_hint_multilevel'] = '「有證書」＝該等級 Moodle customcert 已核發或可領取。缺的等級略過，不擋整批。';
$string['cert_batch_summary_pdfs'] = '{$a} 份 PDF';
$string['cert_batch_summary_users_ok'] = '有證書 {$a} 人';
$string['cert_batch_summary_users_miss'] = '全無 {$a} 人';
$string['cert_batch_confirm_zip'] = '確認下載 zip（{$a} 份 PDF）';
$string['cert_batch_zip_empty'] = '此選取中沒有可下載的證書。';
$string['cert_status_issued'] = '已核發';
$string['cert_status_receivable'] = '可領取';
$string['cert_status_none'] = '無可領證書';

$string['rollcall_col'] = '現場點名';
$string['rollcall_status_present'] = '到課';
$string['rollcall_status_late'] = '遲到';
$string['rollcall_status_absent'] = '未到';
$string['rollcall_status_unknown'] = '未點名';
$string['rollcall_source_self'] = '學生自簽';
$string['rollcall_source_staff'] = '講師';
$string['rollcall_count_present'] = '到課 {$a}';
$string['rollcall_count_late'] = '遲到 {$a}';
$string['rollcall_count_absent'] = '未到 {$a}';
$string['rollcall_count_unknown'] = '未點名 {$a}';
$string['rollcall_all_present'] = '全部標到課';
$string['rollcall_all_present_done'] = '已將本場名單全部標為到課。';
$string['rollcall_roster_hint'] = '現場點名＝到課確認，不會寫入 Moodle 出缺席。學生可掃「本場簽到 QR」自簽；講師仍可在此欄手動變更。';
$string['rollcall_qr_title'] = '本場簽到 QR';
$string['rollcall_qr_for_students'] = '給學生掃描';
$string['rollcall_qr_rules_hint'] = '規則：開場前掃＝到課；開場後至結束＝遲到；場次結束後＝關閉自簽。須先登入 Moodle。';
$string['rollcall_qr_present_until'] = '到課門檻 {$a}';
$string['rollcall_qr_closes_at'] = '關閉 {$a}';
$string['rollcall_qr_scan_heading'] = '掃碼後請先登入，再確認簽到';
$string['rollcall_qr_scan_hint'] = '此 QR 僅限本場次。建議投影在教室或印成紙本置於入口。';
$string['rollcall_qr_download'] = '下載 QR';
$string['rollcall_qr_open_link'] = '開啟簽到連結';
$string['rollcall_qr_regen'] = '重新產生';
$string['rollcall_qr_regen_hint'] = '「重新產生」會作廢舊連結（舊 QR 失效），適合連結外流時使用。';
$string['rollcall_qr_regenerated'] = '已重新產生本場簽到 QR；舊連結已失效。';
$string['rollcall_window_open'] = '簽到開放中';
$string['rollcall_window_closed'] = '自簽已關閉';
$string['rollcall_checkin_title'] = '本場簽到';
$string['rollcall_checkin_will_be'] = '將記為：{$a}';
$string['rollcall_checkin_now'] = '現在 {$a}';
$string['rollcall_checkin_logged_in'] = '已登入';
$string['rollcall_checkin_confirm'] = '確認簽到';
$string['rollcall_checkin_done'] = '簽到完成';
$string['rollcall_checkin_already'] = '已簽到';
$string['rollcall_checkin_done_hint'] = '可關閉此頁。若狀態有誤，請洽講師於名單修改。';
$string['rollcall_checkin_closed'] = '自簽已關閉';
$string['rollcall_checkin_closed_hint'] = '場次已結束。若需補登，請洽講師於名單手動點名。';
$string['rollcall_checkin_not_roster'] = '不在本場名冊';
$string['rollcall_checkin_not_roster_hint'] = '目前登入身分不在本場學員名單。請確認帳號，或洽講師加入名冊。';
$string['rollcall_checkin_bad_token'] = '簽到連結無效';
$string['rollcall_checkin_bad_token_hint'] = 'QR 可能已重新產生。請向講師索取最新簽到碼。';
$string['error_rollcall_status_invalid'] = '無效的點名狀態。';
$string['error_rollcall_enrol_cancelled'] = '此學員已自名冊移除，無法點名。';

$string['legacy_migrate_intro'] = '舊帳常把「考生編號」填在姓、把「全名」填在名。這裡分兩步：先把編號存好，再把姓名拆開。登入帳號不會改。複姓只取第一個字當姓。';
$string['legacy_migrate_summary'] = '目前狀況';
$string['legacy_migrate_stat_legacy'] = '舊格式：{$a}';
$string['legacy_migrate_stat_ready'] = '待存編號：{$a}';
$string['legacy_migrate_stat_bound'] = '編號已有：{$a}';
$string['legacy_migrate_stat_conflicts'] = '有衝突：{$a}';
$string['legacy_migrate_stat_ready_short'] = '待存';
$string['legacy_migrate_stat_bound_short'] = '已有';
$string['legacy_migrate_stat_conflicts_short'] = '衝突';
$string['legacy_migrate_bound_explain'] = '「編號已有」＝帳號或編號欄本來就有了，不會出現在「待存」裡，這是正常的。';
$string['legacy_migrate_prefix_title'] = '依年份（編號前三碼）';
$string['legacy_migrate_col_prefix'] = '前綴';
$string['legacy_migrate_col_total'] = '合計';
$string['legacy_migrate_col_bound_via'] = '來源';
$string['legacy_migrate_bound_via_detail'] = '編號表 {$a->table}／帳號 {$a->username}';
$string['legacy_migrate_ready_hint'] = '勾選要處理的（預設全選）。沒勾的這次不做，之後還能再處理。全部存完才能開階段二。';
$string['legacy_migrate_select_hint'] = '';
$string['legacy_migrate_select_all'] = '全選';
$string['legacy_migrate_select_none'] = '全不選';
$string['legacy_migrate_none_selected'] = '請至少勾選一筆再執行。';
$string['legacy_migrate_bound_list'] = '編號已有（{$a}）';
$string['legacy_migrate_bound_list_hint'] = '點開可核對。這些不用再存一次。';
$string['legacy_migrate_via_username'] = '帳號＝編號';
$string['legacy_migrate_via_table'] = '編號表已有';
$string['legacy_migrate_verify_ok'] = '編號都存好了，可以做階段二（可改姓名：{$a} 筆）。有衝突的要手動處理，但不擋階段二。';
$string['legacy_migrate_verify_pending'] = '還有 {$a} 筆編號還沒存，請先做階段一。';
$string['legacy_migrate_phase1_title'] = '階段一：存考生編號';
$string['legacy_migrate_phase1_desc'] = '把姓欄裡的 6 碼編號存進系統。姓名、登入帳號都不動。有重複或衝突的會列在下面，要你手動決定。可勾選要處理哪些。';
$string['legacy_migrate_ready_list'] = '待存編號（{$a}）';
$string['legacy_migrate_conflict_list'] = '有衝突（{$a}）';
$string['legacy_migrate_col_status'] = '狀態';
$string['legacy_migrate_col_holder'] = '占用者／說明';
$string['legacy_migrate_existing_id'] = '此帳已有不同編號：{$a}';
$string['legacy_migrate_empty_rows'] = '（無資料）';
$string['legacy_migrate_phase1_run'] = '執行：存 {$a} 筆編號';
$string['legacy_migrate_phase1_confirm'] = '確定只處理有勾的？只會存編號，不會改姓名或帳號。';
$string['legacy_migrate_phase1_nothing'] = '沒有待存的編號。';
$string['legacy_migrate_phase1_done'] = '階段一完成：新存 {$a->bound}、已確認 {$a->ensured}、略過 {$a->skipped}、錯誤 {$a->errors}。';
$string['legacy_migrate_phase2_title'] = '階段二：拆姓名';
$string['legacy_migrate_phase2_desc'] = '只處理「姓欄還是編號、且編號已存好」的帳。名字欄第一個字當姓、後面當名。階段一做完才能用。可勾選。';
$string['legacy_migrate_phase2_blocked'] = '還有 {$a} 筆編號沒存完，請先做階段一。';
$string['legacy_migrate_phase2_ready_list'] = '可改姓名（{$a}）';
$string['legacy_migrate_phase2_skip_list'] = '無法拆解（{$a}）';
$string['legacy_migrate_col_old_firstname'] = '目前名字欄';
$string['legacy_migrate_col_new_name'] = '預覽 姓／名';
$string['legacy_migrate_phase2_run'] = '執行：改 {$a} 筆姓名';
$string['legacy_migrate_phase2_confirm'] = '確定只處理有勾的？會改姓／名，帳號與考生編號不變。';
$string['legacy_migrate_phase2_nothing'] = '沒有可改的姓名。';
$string['legacy_migrate_phase2_done'] = '階段二完成：已改 {$a->updated}、略過 {$a->skipped}、錯誤 {$a->errors}。';
$string['legacy_migrate_status_ready'] = '待存編號';
$string['legacy_migrate_status_already_bound'] = '編號已有';
$string['legacy_migrate_status_conflict_taken'] = '編號已被占用';
$string['legacy_migrate_status_conflict_different'] = '已有不同編號';
$string['legacy_migrate_status_name_short'] = '姓名太短，無法拆';
$string['legacy_migrate_status_phase2_ready'] = '可改姓名';
$string['legacy_migrate_status_phase2_done'] = '姓名已更新';

$string['legacy_migrate_col_decision'] = '怎麼處理';
$string['legacy_migrate_conflict_hint'] = '不會自動改。選一個做法，需要時填編號，再按「套用」。';
$string['legacy_migrate_custom_id'] = '指定編號';
$string['legacy_migrate_resolve_apply'] = '套用';
$string['legacy_migrate_resolve_confirm'] = '確定套用？不會自動核發新編號。';
$string['legacy_migrate_resolve_pick_hint'] = '先選上面一項；選「指定編號」或「歸還」時一定要填編號。';
$string['legacy_migrate_resolve_pick_required'] = '請先選一項再套用。';
$string['legacy_migrate_resolve_done'] = '已套用：此帳考生編號現為 {$a}。';
$string['legacy_migrate_resolve_done_keep'] = '已保留現有編號 {$a}；之後只改姓名。';
$string['legacy_migrate_resolve_done_reclaim'] = '已將編號 {$a->legacyid} 還給此帳；原占用者改為 {$a->holdernew}。';
$string['legacy_migrate_resolve_failed'] = '套用失敗，請重試或檢查編號是否可用。';
$string['legacy_migrate_resolve_not_legacy'] = '此帳已不是舊格式（姓欄不是 6 碼編號）。';
$string['legacy_migrate_resolve_invalid'] = '這個做法不適用於目前狀態。';
$string['legacy_migrate_resolve_custom_is_contested'] = '指定編號 {$a} 正是衝突中的號碼。若要還給此帳，請改選「歸還」，並另填占用者的新編號。';
$string['legacy_migrate_resolve_holder_id_required'] = '選擇「歸還」時，請在指定編號填占用者要改成的新編號。';
$string['legacy_migrate_resolve_holder_id_same'] = '占用者的新編號不能跟要歸還的 {$a} 相同。';
$string['legacy_migrate_decision_assign_custom'] = '這人改用下面的編號（別人的編號不動）';
$string['legacy_migrate_decision_assign_custom_mismatch'] = '改成下面填的編號';
$string['legacy_migrate_decision_reclaim'] = '編號 {$a} 還給這人；現在占用的人改成下面的編號';
$string['legacy_migrate_decision_keep_existing'] = '維持現有編號 {$a}，之後只改姓名';
$string['legacy_migrate_decision_switch_lastname'] = '改成姓欄裡的編號 {$a}';

// Site A certification migration export tool.
$string['nav_migration_export'] = '檢定資料匯出（遷移用）';
$string['mig_exp_intro'] = '依日期區間匯出檢定資料（僅限檢定對應課程，並自動納入完整相依資料），封裝為經校驗之遷移 ZIP 並永久加密封存。';
$string['mig_exp_disk_heading'] = '封存空間狀態';
$string['mig_exp_disk_summary'] = '已封存 {$a->count} 筆檔案、占用 {$a->used}、磁碟剩餘 {$a->free}。';
$string['mig_exp_disk_low_warning'] = '磁碟剩餘空間不足（< 500 MB）';
$string['mig_exp_form_title'] = '建立遷移匯出資料包';
$string['mig_exp_date_from'] = '開始日期';
$string['mig_exp_date_to'] = '結束日期';
$string['mig_exp_submit'] = '執行匯出 ZIP';
$string['mig_exp_disabled_notice'] = '遷移匯出執行功能已停用；既有加密封存檔仍可於下方歷史紀錄下載。';
$string['mig_exp_success'] = '遷移資料包 {$a} 已匯出並完成加密封存。';
$string['mig_exp_result_title'] = '本次匯出結果';
$string['mig_exp_download_zip'] = '下載 ZIP';
$string['mig_exp_count_entity'] = '資料項目';
$string['mig_exp_count_value'] = '筆數';
$string['mig_exp_history_title'] = '永久匯出歷史紀錄';
$string['mig_exp_history_empty'] = '尚無任何遷移匯出紀錄。';
$string['mig_exp_col_time'] = '匯出時間';
$string['mig_exp_col_actor'] = '操作者';
$string['mig_exp_col_range'] = '日期區間';
$string['mig_exp_col_packageid'] = '資料包編號';
$string['mig_exp_col_size'] = '大小 / SHA-256';
$string['mig_exp_col_counts'] = '匯出筆數摘要';
$string['mig_exp_col_status'] = '狀態';
$string['mig_exp_status_completed'] = '已完成';
$string['mig_exp_status_failed'] = '失敗';
$string['mig_exp_err_disabled'] = '遷移匯出執行功能目前已停用。';
$string['mig_exp_err_invalid_date'] = '日期格式無效，請使用 YYYY-MM-DD。';
$string['mig_exp_err_date_order'] = '開始日期不可晚於結束日期。';
$string['mig_exp_err_locked'] = '目前已有另一筆遷移匯出作業執行中，請稍後再試。';
$string['mig_exp_err_zip_ext'] = '系統缺少 PHP ZipArchive 擴充模組，無法建立匯出封包。';
$string['mig_exp_err_zip_create'] = '建立遷移 ZIP 封包失敗。';
$string['mig_exp_err_json'] = '遷移 JSON 資料序列化失敗。';
$string['mig_exp_err_file_hash'] = '匯出附件時檔案雜湊驗證失敗。';
$string['mig_exp_err_archive_dir'] = '無法建立安全封存目錄。';
$string['mig_exp_err_archive_key'] = '無法讀取或建立封存加密金鑰。';
$string['mig_exp_err_archive_write'] = '寫入加密封存檔失敗。';
$string['mig_exp_err_archive_missing'] = '找不到指定的加密封存檔。';
$string['mig_exp_err_invalid_path'] = '無效的封存檔路徑。';
$string['mig_exp_err_openssl'] = '系統缺少 PHP OpenSSL 擴充模組，無法加密封存檔。';
$string['mig_exp_err_decrypt'] = '封存檔解密或完整性驗證失敗。';



// 講師帳號整合（TM Online Training × AICC）。
$string['event_bridge_activity'] = '講師帳號整合活動';
$string['task_process_bridge_pending'] = '講師帳號整合：補同步待處理個資變更';
$string['bridge_username_locked'] = '已連結講師整合的帳號不可變更使用者名稱，本次變更已還原。';
$string['bridge_sso_login_required'] = '請先登入 TM Online Training。';
$string['bridge_sso_unavailable'] = '講師快速登入目前無法使用。';
$string['bridge_sso_bad_return'] = '講師快速登入的返回網址無效。';
$string['bridge_sso_not_entitled'] = '您的帳號不具備快速登入所需的講師角色。';
$string['setting_bridge_heading'] = '講師帳號整合';
$string['setting_bridge_desc'] = '連接 TM Online Training 與 AICC 站台的講師帳號（密碼驗證、姓名與 Email 同步、快速登入）。兩站須使用相同共用金鑰。';
$string['setting_bridge_peer_wwwroot'] = '對端站台網址（AICC）';
$string['setting_bridge_peer_wwwroot_desc'] = 'AICC Moodle 站台的 HTTPS 根網址，例如 https://aicc.example.com（不含路徑或查詢字串）。';
$string['setting_bridge_peer_wwwroot_invalid'] = '請輸入 https:// 開頭、不含查詢字串與帳密的站台網址。';
$string['setting_bridge_shared_secret'] = '共用金鑰';
$string['setting_bridge_shared_secret_desc'] = '與 AICC 站台共用的 HMAC 金鑰。請使用足夠長的隨機值；本外掛不會寫入日誌，也不會以明文顯示。';
$string['setting_bridge_secret_weak'] = '共用金鑰至少需 {$a} 個字元且不可含空白。';
$string['setting_bridge_enabled'] = '啟用講師帳號整合';
$string['setting_bridge_enabled_desc'] = '單一開關。儲存時會通知對端（握手）。僅在本站已啟用且對端已確認時才接受跨站呼叫。停用會保留所有關聯，且不會恢復任何本機密碼。';
$string['setting_bridge_test'] = '連線測試';
$string['setting_bridge_test_link'] = '開啟連線測試';
$string['bridge_test_title'] = '講師整合：連線測試';
$string['bridge_test_action_health'] = '測試連線';
$string['bridge_test_action_handshake'] = '送出握手';
$string['bridge_test_secret_set'] = '已設定共用金鑰';
$string['bridge_test_peer_ack'] = '對端已確認啟用';
$string['bridge_test_active'] = '整合生效中（雙方）';
$string['bridge_test_ok'] = '對端已回應且簽章通過。';
$string['bridge_test_failed'] = '對端檢查失敗：{$a}';
$string['bridge_test_pending'] = '待同步個資變更（S3 佇列）';
$string['bridge_test_pending_none'] = '目前沒有待同步項目。';
$string['bridge_test_links'] = '已連結的有效講師數：{$a}';
$string['task_reconcile_bridge_usernames'] = '講師帳號整合：還原已連結講師的使用者名稱';
$string['setting_bridge_password_rules'] = '本站的密碼變更';
$string['setting_bridge_password_rules_desc'] = '本站是密碼權威。在本站改密（自行變更、忘記密碼、管理員編輯、CSV 上傳）一律不呼叫 AICC 站台、不放入待同步佇列（明文與雜湊皆不放），也不依賴 AICC 站台是否可連線。整合功能未監聽任何密碼事件。';
$string['setting_bridge_username_residual'] = '已連結講師的使用者名稱變更';
$string['setting_bridge_username_residual_desc'] = '已連結講師的使用者名稱被變更後一律還原。管理員編輯與 Web 服務更新會立即還原。CSV 上傳若只做更名（上傳使用者並勾選「允許更名」）不會觸發任何 Moodle 事件，新名稱會維持到排程工作「講師帳號整合：還原已連結講師的使用者名稱」下次執行為止：cron 每分鐘執行時約 {$a} 分鐘。此時間並非絕對保證（SLA）：窗口取決於 cron 是否確實每分鐘執行，cron 停止、延遲或負載過高時會拉長。cron 每分鐘執行是正式環境的前提條件。使用者名稱被變更期間，該講師的密碼檢查、改密與快速登入一律拒絕，直到還原為止。若原使用者名稱已被其他帳號使用，絕不覆寫該帳號：保留變更後的名稱、記錄並列在連線測試頁，直到管理員處理。請勿對已連結講師啟用「允許更名」。若 cron 已停止，請執行：php admin/cli/scheduled_task.php --execute=\'\\local_tm_certification\\task\\reconcile_bridge_usernames\'';
$string['setting_bridge_directory_accounts'] = '目錄帳號（LDAP）與單一登入';
$string['setting_bridge_directory_accounts_desc'] = '使用目錄（LDAP）帳號的講師維持為目錄帳號：密碼經由本站的認證外掛交給目錄檢查，不會轉為手動帳號，也不在本站儲存密碼。依公司既有規則，LDAP 使用者不自行改密；經講師橋接的改密與忘記密碼一律拒絕。認證外掛鎖定的名字、姓氏、Email 欄位不會被 AICC 站台覆寫；未鎖定的欄位仍會同步。本外掛不修改 LDAP 伺服器或公司政策。講師帳號整合不支援 SAML2 單一登入；其他 SAML2 使用者不受影響。';
$string['bridge_username_revert_conflict'] = '已連結講師整合的帳號使用者名稱被變更，且原使用者名稱已被其他帳號使用。其他帳號未被變更。請聯絡管理員處理使用者名稱衝突。';
$string['bridge_username_revert_failed'] = '已連結講師整合的帳號使用者名稱被變更且無法還原。已記錄此失敗，請聯絡管理員檢查。';
$string['bridge_sso_username_reconciling'] = '您的帳號使用者名稱正在還原中，請於數分鐘後再試講師快速登入。若持續發生，請聯絡管理員。';
$string['bridge_test_username'] = '已連結講師的使用者名稱';
$string['bridge_test_username_drifted'] = '目前使用者名稱與連結時不同的已連結講師：{$a}';
$string['bridge_test_username_alerts_none'] = '沒有使用者名稱還原問題。';
$string['bridge_test_username_alerts'] = '無法還原的使用者名稱：{$a} 筆。請逐筆處理（例如將佔用原使用者名稱的帳號改名），再等待下一次排程執行。';
$string['bridge_test_username_userid'] = '使用者 ID';
$string['bridge_test_username_outcome'] = '問題';