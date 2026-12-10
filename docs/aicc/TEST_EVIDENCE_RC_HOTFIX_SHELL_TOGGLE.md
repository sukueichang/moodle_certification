# 測試證據 — Sidebar 收合（重新調查 → 0.18.2-AICC）

| 欄位 | 內容 |
|------|------|
| 日期 | 2026-12-08 |
| 版本 | `0.18.2-AICC`（`2026120819`） |
| 前置失敗版 | `0.18.1-AICC`（Owner 實機不通過） |
| 分支 | `feature/aicc-dashboard-ui-preview` |

## 分類結論（執行期）

| 假設 | 結果 |
|------|------|
| 點擊事件完全未進入 handler | **在乾淨 harness 中否** — 單一路徑時事件與 state 皆變 |
| 事件觸發但畫面不變 | **可能** — Theme 覆寫 width；≤900px 時舊 CSS 收合無寬度差 |
| 外部 `dashboard_shell.js` 未更新 | **高度可能** — Moodle `jsrev`／瀏覽器快取舊檔 |
| document listener + onclick 雙綁 | **已在 0.18.2 試作中證實** — 連點兩次互相抵銷＝「第一次沒反應」 |

## 瀏覽器 harness 證據

檔案：`tools/aicc_shell_toggle_runtime_harness.html`  
執行：`http://127.0.0.1:8765/tools/aicc_shell_toggle_runtime_harness.html`

```
PASS — inline API v2 present BEFORE external JS
PASS — A: first click toggles state (event path)
PASS — A: localStorage=1
PASS — A: desktop nav narrows 249→77
PASS — B: second click expands
PASS — C: after DOM move, first click collapses
PASS — D: external JS keeps API v2
PASS — D: first click still works after external JS load
PASS — E: elementFromPoint detects overlay blocker
```

關鍵發現：若同時掛 **document capture listener** 與 **button onclick**（兩者都呼叫 `toggleFrom`），合成／真實 click 會觸發兩次 → 收合立刻被展開抵銷 → 表現為「第一次點了沒反應」。0.18.2 改為 **僅 button onclick**（內嵌於 PHP HTML）。

## 0.18.2 修正

1. PHP 內嵌 `shell_toggle_bootstrap_script()` + `onclick="…toggleFrom(this)"`（不受外檔 JS 快取影響）
2. 外檔僅增强／refresh；**不再**加 document click listener
3. JS URL `?v={plugin.version}&m={filemtime}` cache-bust
4. CSS：`is-collapsed` nav width `!important`；nav `z-index:2`；手機收合隱藏 menu

## Owner Console 診斷（貼上整段執行後回傳）

```javascript
(function () {
  var d = window.AICC_DASH_SHELL && window.AICC_DASH_SHELL.diagnose
    ? window.AICC_DASH_SHELL.diagnose()
    : { error: 'AICC_DASH_SHELL missing — external/inline JS not running' };
  var btn = document.querySelector('.aicc-shell__toggle');
  var scripts = Array.prototype.map.call(
    document.querySelectorAll('script[src*="dashboard_shell"]'),
    function (s) { return s.src; }
  );
  console.log('AICC_TOGGLE_DIAG', Object.assign({}, d, {
    onclickAttr: btn ? btn.getAttribute('onclick') : null,
    shellScripts: scripts,
    userAgent: navigator.userAgent
  }));
  return Object.assign({}, d, { onclickAttr: btn && btn.getAttribute('onclick'), shellScripts: scripts });
})();
```

升級後請：**網站管理 → 清除快取**，再硬重新整理（Ctrl+F5）。

## 工程回歸

| 套件 | 結果 |
|------|------|
| `aicc_shell_toggle_regression.php` | 18 pass |
| `aicc_p7_full_site_regression.php` | 74 pass |
| Browser harness | 全 PASS（見上） |
