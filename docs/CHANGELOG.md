# 實作日誌 (Implementation Journal)

> 詳細記錄「做了什麼、為什麼這樣做、影響哪些檔案」
> 版本摘要與 TODO/ISSUE 狀態請見 [docs/CLAUDE/PROJECT_STATUS.md](CLAUDE/PROJECT_STATUS.md)

---

## [2026-02-25] - 文件結構建立 & 登入錯誤修復

### 背景說明
建立與 ku/api 相同規格的文件維護結構，讓 SessionStart Hook 可自動注入專案狀態。
同時修復 PHP 8.5 deprecation warnings 污染 API JSON 回應導致前端登入失敗的 bug。

### 新增檔案
- `docs/CHANGELOG.md` - 實作日誌（本文件）
- `docs/CLAUDE/PROJECT_STATUS.md` - 專案狀態看板
- `docs/database_erd.md` - 資料庫 ERD（從根目錄 erd.md 遷移）

### 修復內容

**`public/index.php`**
- 新增 `error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED)` 於框架載入前
- 原因：PHP 8.5 將 `PDO::MYSQL_ATTR_SSL_CA` 標記為 deprecated，vendor 的 `database.php` 觸發警告並混入 HTTP response body，導致 axios 無法解析 JSON，前端 `access_token` 收到 `undefined`

**`config/database.php`**
- `mysql` 與 `mariadb` 連線設定中將 `PDO::MYSQL_ATTR_SSL_CA` 改為 `Pdo\Mysql::ATTR_SSL_CA`
- 對應 PHP 8.4+ 新常數命名規範

### 驗證結果
`curl -s POST /api/auth/login` 回應為純 JSON，無 deprecation 警告前綴。前端登入後正確跳轉至 `/dashboard`。

---

## [2026-02-24] - API Controllers & WebSocket 事件廣播

### 背景說明
補全前端 Dashboard 所需的 API 端點控制器，以及實作 WebSocket 感測器數據廣播。

### 新增檔案

**`app/Http/Controllers/AlertController.php`** [NEW]
- 告警管理 CRUD：列表、詳情、確認、解決
- 支援多條件篩選（狀態、等級、時間範圍）

**`app/Http/Controllers/ContainerController.php`** [NEW]
- 容器/儲能櫃/電池包的層級查詢
- 支援巢狀結構回應（含 storage_units）

**`app/Http/Controllers/DashboardController.php`** [NEW]
- `overview` 端點：系統整體狀態、活動告警數、感測器在線數

**`app/Http/Controllers/SensorDataController.php`** [NEW]
- `current`：最新溫度讀值
- `history`：歷史數據（支援時間範圍過濾）
- `stats`：統計數據（供 AppSidebar 使用）

**`app/Events/SensorDataUpdated.php`** [MODIFIED]
- 實作 `ShouldBroadcast` 介面
- `broadcastOn()` 改為 `Channel('sensor-data')`（公開頻道）
- 新增 `broadcastAs()` → `sensor.data.updated`
- 新增 `broadcastWith()` 傳遞完整數據

**`routes/api.php`** [MODIFIED]
- 新增 Container、SensorData、Alert、Dashboard 路由群組
- 所有需認證路由置於 `auth:sanctum` middleware 群組

---

## [2025-06-30] - 初始實作

### 背景說明
智慧消防監控系統 Laravel API 後端初始建立，實作感測器數據接收、分級告警邏輯與自動滅火觸發。

### 技術棧
- Laravel 12 + PHP 8.2+
- SQLite（開發）/ MariaDB（生產）
- Laravel Sanctum 認證
- Database Queue（可升級 Redis）

### 核心流程
```
Relay 感測器數據 → DataReportController → ProcessSensorDataJob →
資料庫儲存 → AlertService 檢查 → 240°C 觸發 TriggerFireSuppressionJob →
RelayCommandService 發送開閥指令 → WebSocket 廣播更新
```

### 新增核心元件

**Services**
- `AlertService` — 溫度閾值檢測（160°C 警告 / 240°C 嚴重）、自動滅火觸發
- `DataProcessingService` — 感測器數據驗證、品質標記、儲存邏輯
- `RelayCommandService` — HTTP 發送電磁閥控制指令至 Node.js relay

**Jobs**
- `ProcessSensorDataJob` — 非同步處理感測器批次數據，自動建立 Container/StorageUnit/BatteryPack 層級
- `TriggerFireSuppressionJob` — 高優先級佇列執行滅火指令，稽核日誌完整記錄

**Controllers**
- `AuthController` — 完整認證（登入/登出/me/refresh/修改密碼/更新個人資料）
- `DataReportController` — 接收 Relay 上報數據、心跳檢查

**Events**
- `TemperatureAlertTriggered` — 告警建立時廣播
- `FireSuppressionActivated` — 滅火系統啟動時廣播
- `SensorDataUpdated` — 感測器數據更新廣播

**Tests（150+ 測試方法）**
- `AlertServiceTest` (14 tests)
- `DataProcessingServiceTest` (16 tests)
- `AuthControllerTest` (21 tests)
- `UserTest`, `ContainerTest`, `BatteryPackTest` (57 tests)
- `ModelFactoriesTest` (23 tests)
- `ProcessSensorDataJobTest` (16 tests)
- `TriggerFireSuppressionJobTest` (14 tests)

### 業務規則
- 溫度閾值：< 160°C 正常 / ≥ 160°C 警告 / ≥ 240°C 嚴重 + 自動滅火
- 設備層級：Container → StorageUnit (1-10) → BatteryPack (1-22)
- 設備自動建立：依接收到的數據自動維護三層架構

### 驗證結果
- API 接收測試、數據處理、告警觸發、滅火系統全部通過
- `php artisan test` 150+ 測試方法全數通過
