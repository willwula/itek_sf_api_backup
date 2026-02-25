# 專案狀態

> 開發時程、待辦事項、重要議題、變更日誌

---

## 專案資訊

- **專案名稱**: Smart Fire Safety (SFS) API
- **架構**: Vue.js 3 (admin) + Laravel 12 (api) + Node.js (relay)
- **功能**: 工業電池儲存容器火災監控、自動滅火、即時溫度儀表板
- **認證**: Laravel Sanctum（Bearer Token）
- **資料庫**: SQLite（開發）/ MariaDB（生產）
- **Queue**: Database Queue（開發）/ Redis（生產）

**目前進度**: 2026/02/25（開發中）

---

## 待辦事項 (TODO)

### 1. WebSocket 即時廣播完整整合
- [ ] 確認 Laravel Reverb 服務在開發環境正常運行
- [ ] 前端 `socket.js` store 連線至 `ws://localhost:8080`（Reverb）
- [ ] 驗證感測器數據更新廣播 → 前端 Dashboard 即時更新

### 2. 前端頁面補全
- [ ] `Monitoring.vue` — 即時監控頁面
- [ ] `History.vue` — 歷史數據頁面（接 `/api/sensor-data/history`）
- [ ] `Reports.vue` — 數據報告（接 `/api/reports/*`）
- [ ] `Settings.vue` — 系統設定（接 `/api/settings`）

### 3. Relay 整合測試
- [ ] 確認 Node.js relay 的 `POST /api/sensor-data/report` 格式與 API 一致
- [ ] 測試自動滅火流程：relay 上報 250°C → API 觸發 TriggerFireSuppressionJob → relay 接收開閥指令

### 4. 生產環境準備
- [ ] 切換 `DB_CONNECTION` 至 MariaDB（確認 migration 在 MariaDB 正常執行）
- [ ] Redis 佇列配置
- [ ] `.env` 生產環境範本整理

### 5. 測試補強
- [ ] 新增 Controllers 功能測試（AlertController、ContainerController、DashboardController、SensorDataController）
- [ ] 前端 Vitest 測試套件建立

---

## 重要議題 (ISSUE)

### 1. PHP 8.5 Deprecated 警告 [已解決]
**問題**: `PDO::MYSQL_ATTR_SSL_CA` 在 PHP 8.5 標記為 deprecated，警告輸出混入 HTTP response body，造成前端 JSON 解析失敗、登入流程中斷

**解決**:
- `public/index.php` 新增 `error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED)`
- `config/database.php` 改用 `Pdo\Mysql::ATTR_SSL_CA`
- 詳見 `docs/CHANGELOG.md` [2026-02-25]

### 2. Vite Proxy 與 API URL [已解決]
**問題**: `admin/.env.local` 使用絕對 URL `http://localhost:8000/api` 繞過 Vite proxy，可能引發 CORS 問題

**解決**: 改為相對路徑 `/api`，讓所有請求走 Vite proxy 轉發

### 3. Laravel Reverb WebSocket 配置 [待確認]
**問題**: Reverb 已安裝但尚未確認開發環境下正常廣播

**現況**:
- `config/broadcasting.php` 與 `config/reverb.php` 已設定
- `routes/channels.php` 已加入廣播頻道路由
- 需要啟動 `php artisan reverb:start` 並測試前端接收

---

## 變更日誌

> 詳細實作記錄（受影響檔案、架構說明）請參考 [docs/CHANGELOG.md](../CHANGELOG.md)

### 2026.02.25
- 建立專案文件結構（CHANGELOG.md、PROJECT_STATUS.md）
- 修復 PHP 8.5 deprecated 警告污染 JSON 問題
- 修復前端登入後無法跳頁問題

### 2026.02.24
- 新增 AlertController、ContainerController、DashboardController、SensorDataController
- 實作 SensorDataUpdated WebSocket 廣播事件
- 完善 routes/api.php 路由設定

### 2025.06.30（初始版本）
- Laravel 12 API 後端初始建立
- 感測器數據接收、分級告警、自動滅火系統
- 150+ PHPUnit 測試方法

---

## 備註

1. **三層硬體架構**: Container → StorageUnit (1-10 個，對應 PLC) → BatteryPack (1-22 個，對應溫度感測器 + 電磁閥)
2. **告警閾值**: 160°C 警告 / 240°C 嚴重（可透過 `.env` 調整）
3. **自動滅火**: 嚴重告警觸發 `TriggerFireSuppressionJob`（高優先級佇列）
4. **舊文件**: 根目錄 `IMPLEMENTATION.md` 為早期實作記錄，已整合至 `docs/CHANGELOG.md`
