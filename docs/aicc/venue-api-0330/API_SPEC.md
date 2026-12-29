# 公開考場 API 串接規格

- API 版本：`1.0.0`（與外掛版本分開計）
- 提供版本：`0.33.0-AICC` 起
- 端點：`GET {wwwroot}/local/tm_certification/api/v1/venues.php`
- 驗證：不需要。不接受也不建立登入 session，不回傳 cookie。
- 環境：Moodle 3.10.4／PHP 7.2

## 請求

| 方法 | 回應 |
|------|------|
| `GET` | 200，JSON |
| `HEAD` | 200，只有標頭 |
| `OPTIONS` | 204（CORS 預檢） |
| 其他 | 405 |

沒有查詢參數，多餘參數會被忽略。一次回傳全部公開考場，搜尋與篩選由前端處理。

## 跨來源（CORS）

允許的來源：

- `https://www.academy.tm-robot.com`
- `https://academy.tm-robot.com`
- `https://tm-academy-35313.web.app`
- `https://tm-academy-35313.firebaseapp.com`

只有來源完全相符時才回 `Access-Control-Allow-Origin`。回應固定帶 `Vary: Origin`。不支援帶 cookie 的請求，前端請用 `credentials: 'omit'`。其他來源（含 `localhost` 與 Firebase 預覽頻道）在瀏覽器中會被 CORS 擋下。CORS 只限制瀏覽器讀取，這些資料本身是公開的。

## 快取

- 伺服器端不快取。HTTP 標頭沿用既有 `api/v1`：`Cache-Control: no-store, no-cache, must-revalidate`、`Pragma: no-cache`。
- `maxAgeSeconds` 為 300。前端若自行快取正常資料，最多 5 分鐘。
- 連線失敗時使用的備援快取，期限由 P3 另定。

## 公開規則

- 只納入勾選「公開於考場一覽」的資料列。「啟用」與「通過日期」不影響，與站內考場查詢相同。
- 資料列以「考場＋等級」為單位。同一考場代碼（忽略大小寫與前後空白）合成一筆；沒有代碼的舊資料各自一筆。
- 同一考場各等級資料不一致時，依初級、中級、高級、機構版的順序，逐欄取第一個非空值。隱藏的資料列不參與。
- 所有等級都隱藏時，整個考場不出現。

## 成功回應

```json
{
  "ok": true,
  "code": "ok",
  "message": "",
  "apiVersion": "1.0.0",
  "generatedAt": "2026-12-29T02:54:15+00:00",
  "maxAgeSeconds": 300,
  "resultCount": 1,
  "results": [
    {
      "code": "TPE001",
      "name": "範例高級工業職業學校",
      "country": "台灣",
      "city": "臺北市",
      "region": "北部",
      "regionCode": "north",
      "levels": [
        { "code": "basic", "label": "初級" },
        { "code": "institution", "label": "機構版" }
      ]
    }
  ]
}
```

中文以 `\uXXXX` 跳脫輸出，`JSON.parse` 後即為中文。

| 欄位 | 型別 | 說明 |
|------|------|------|
| `ok` | boolean | 成功為 `true` |
| `code` | string | 結果代碼 |
| `message` | string | 成功為空字串；失敗為單一語系訊息 |
| `apiVersion` | string | API 版本 |
| `generatedAt` | string | 產生時間，ISO 8601，UTC。只在成功時出現 |
| `maxAgeSeconds` | integer | 建議快取上限（秒）。只在成功時出現 |
| `resultCount` | integer | `results` 筆數 |
| `results` | array | 考場清單，可為空陣列 |
| `results[].code` | string | 考場代碼，大寫。舊資料可能為空字串 |
| `results[].name` | string | 考場名稱 |
| `results[].country` | string | 國家／地區，依後台填寫；未填為空字串 |
| `results[].city` | string | 縣市，依後台填寫；未填為空字串 |
| `results[].region` | string | `北部`、`中部`、`南部`、`東部及離島`，無法判斷為空字串 |
| `results[].regionCode` | string | `north`、`central`、`south`、`east_islands` 或空字串 |
| `results[].levels` | array | 至少一筆，固定順序 |
| `results[].levels[].code` | string | `basic`、`intermediate`、`advanced`、`institution` |
| `results[].levels[].label` | string | `初級`、`中級`、`高級`、`機構版` |

`region` 與 `label` 固定為繁體中文，不受使用者語系影響。程式判斷建議用代碼。同一主版本內可能新增欄位，前端請忽略不認得的欄位。

不提供：地址、座標、網站、聯絡資訊、內部 id、啟用狀態、通過日期、建立者，以及任何帳號資料。

## 空清單

HTTP 200，`ok: true`、`code: "ok"`、`resultCount: 0`、`results: []`。這是合法結果。

## 錯誤

```json
{ "ok": false, "code": "server_error", "message": "…", "apiVersion": "1.0.0", "resultCount": 0, "results": [] }
```

| HTTP | code | 說明 |
|------|------|------|
| 405 | `method_not_allowed` | 方法不允許，附 `Allow: GET, HEAD, OPTIONS` |
| 500 | `server_error` | 無法讀取資料。細節只寫入伺服器日誌 |

| 503 | `maintenance` | 網站已在後台開啟維護模式 |

Moodle 開啟「強迫登入」不影響本 API。以 CLI 進入維護模式、待升級或資料庫連不上時，可能回傳 Moodle 自己的錯誤格式或 HTML，且沒有 CORS 標頭。前端只要遇到下列任一情況都視為失敗，不可當成空清單：網路錯誤、逾時、非 200、無法解析、`ok !== true`、`results` 不是陣列。

## 地區對照與排序

結果依下表的地區與縣市順序排列，同縣市再依考場代碼，未分類排最後。

| 地區 | 縣市（依序） |
|------|--------------|
| 北部 | 基隆市、臺北市、新北市、桃園市、新竹市、新竹縣、宜蘭縣 |
| 中部 | 苗栗縣、臺中市、彰化縣、南投縣、雲林縣 |
| 南部 | 嘉義市、嘉義縣、臺南市、高雄市、屏東縣 |
| 東部及離島 | 花蓮縣、臺東縣、澎湖縣、金門縣、連江縣（馬祖） |

判斷規則：

1. 國家有填且不是台灣（台灣、中華民國、Taiwan、TW、TWN、ROC）時不分類。
2. 以縣市開頭比對，臺與台視為相同，也接受英文名稱。只填「新竹」「嘉義」會排在「縣」的位置。
3. 縣市無法判斷時，改看地址開頭（可含郵遞區號）。

## 對應 TM Academy 現有欄位（供 P3）

| 現有欄位 | API 欄位 |
|----------|----------|
| `id` | `code` |
| `schoolName` | `name` |
| `county` | `city` |
| `region` | `region` |
| `levels` | `levels[].label` |
| `order` | 無。直接沿用 `results` 的順序 |

```js
async function loadVenues(url) {
  const ctrl = new AbortController();
  const timer = setTimeout(() => ctrl.abort(), 8000);
  try {
    const res = await fetch(url, { credentials: 'omit', signal: ctrl.signal });
    if (!res.ok) throw new Error('HTTP ' + res.status);
    const body = await res.json();
    if (body.ok !== true || !Array.isArray(body.results)) throw new Error('Invalid response');
    return {
      updatedAt: new Date(body.generatedAt),
      sites: body.results.map((v, i) => ({
        id: v.code, schoolName: v.name, county: v.city, region: v.region,
        levels: v.levels.map(l => l.label), order: i
      }))
    };
  } finally {
    clearTimeout(timer);
  }
}
```

欄位內容是純文字，請用 `textContent` 呈現。AICC 端點必須使用 HTTPS，否則 HTTPS 網站會擋下混合內容。
