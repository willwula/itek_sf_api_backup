# 智慧消防監控系統 - API 後端

> 基於 Laravel 的智慧消防監控系統後端 API 服務，提供完整的資料管理、認證系統和即時通訊功能。

## 🔥 專案簡介

這是智慧消防監控系統的核心 API 服務，專為電池儲能貨櫃火災監控而設計。系統提供：

- 🌡️ **即時溫度監控**：處理來自 PLC 的感測器數據
- 🚨 **智慧告警系統**：160°C 警告 / 240°C 自動滅火
- 🔐 **完整認證系統**：多角色用戶管理（管理員/操作員/監控員）
- 🔄 **即時數據流**：WebSocket 廣播給前端介面
- 🛡️ **自動消防控制**：危險溫度自動啟動滅火裝置

## 🚀 快速開始

### 環境需求
- PHP 8.1+
- Composer
- MariaDB/MySQL
- Redis

### 安裝步驟

```bash
# 1. 安裝相依套件
composer install

# 2. 設定環境檔案
cp .env.example .env
php artisan key:generate

# 3. 執行資料庫遷移和建立測試用戶
php artisan migrate
php artisan db:seed --class=UserSeeder

# 4. 啟動服務
php artisan serve
```

## 📋 測試帳號

系統預設提供以下測試帳號：

| 角色 | 電子郵件 | 密碼 | 權限 |
|------|----------|------|------|
| 管理員 | `admin@example.com` | `password` | 完整系統控制 |
| 智慧消防管理員 | `admin@smartfire.com` | `admin123` | 系統管理 |
| 操作員 | `operator@smartfire.com` | `operator123` | 監控與消防控制 |
| 監控員 | `monitor@smartfire.com` | `monitor123` | 僅限查看 |

## 🛠️ 主要功能

### 認證系統
- 用戶註冊與登入
- JWT Token 管理
- 角色權限控制
- 密碼修改與個人資料管理

### 數據管理
- 感測器數據接收與處理
- 歷史數據查詢
- 即時數據廣播
- 數據品質驗證

### 告警系統
- 自動溫度閾值檢查
- 告警確認與解決
- 告警歷史記錄
- 即時通知推送

### 消防控制
- 手動消防裝置控制
- 自動滅火系統觸發
- 緊急停機功能
- 操作審計記錄

## 📡 API 端點

### 認證相關
```
POST /api/auth/login         # 用戶登入
POST /api/auth/logout        # 用戶登出
GET  /api/auth/me            # 獲取用戶資訊
POST /api/auth/register      # 用戶註冊
```

### 儀表板
```
GET  /api/dashboard/overview # 系統概覽
GET  /api/sensor-data/current # 即時數據
GET  /api/alerts             # 告警列表
```

### 系統監控
```
GET  /api/health            # API 健康檢查
GET  /api/sensor-data/history # 歷史數據查詢
POST /api/alerts/{id}/acknowledge # 確認告警
```

## 🏗️ 系統架構

```
數據流向：PLC感測器 → Relay服務 → API處理 → 佇列系統 → 資料庫 → WebSocket廣播
```

### 核心組件
- **AuthController**：完整認證系統
- **DataReportController**：感測器數據接收
- **AlertService**：告警邏輯處理
- **RelayCommandService**：消防裝置控制

### 業務邏輯
- **容器層次**：容器 → 儲能櫃 (1-10) → 電池包 (1-22)
- **溫度閾值**：正常 < 160°C，警告 ≥ 160°C，危險 ≥ 240°C
- **自動觸發**：240°C 自動啟動消防裝置

## 🔧 開發指令

```bash
# 資料庫相關
php artisan migrate          # 執行遷移
php artisan db:seed         # 載入測試資料
php artisan migrate:refresh --seed # 重置並載入資料

# 服務相關
php artisan serve           # 啟動開發服務器
php artisan queue:work      # 啟動佇列處理器
php artisan route:list      # 查看所有路由

# 測試相關
php artisan test            # 執行完整測試套件 (150+ 測試)
php artisan test tests/Unit/Services/  # 核心服務測試
php artisan test tests/Unit/Models/    # 模型層測試
php artisan test tests/Unit/Jobs/      # 非同步任務測試
php artisan test --testdox             # 詳細測試報告
```

## 📊 監控指標

### 性能目標
- 感測器數據處理：< 100ms
- 告警檢測延遲：< 50ms
- 消防指令執行：< 200ms
- API 回應時間：< 500ms

### 系統容量
- 支援 220 個電池包監控 (10 × 22)
- 每秒處理 1Hz 感測器數據
- 支援 100+ 並發用戶連線

## 🔒 安全設計

- **認證機制**：Laravel Sanctum JWT Token
- **權限控制**：基於角色的訪問控制
- **數據驗證**：嚴格的輸入驗證
- **審計記錄**：完整的操作日誌
- **CORS 配置**：安全的跨域設定

## 🧪 測試套件

我們已建立了完整的測試套件，確保系統穩定性與可靠性：

### 測試覆蓋範圍
- **150+ 測試方法**：涵蓋所有核心功能
- **12 個測試檔案**：分類測試不同組件
- **業務邏輯驗證**：溫度閾值、自動滅火、三層架構

### 測試分類
- **Services (50+ 測試)**：AlertService、DataProcessingService、AuthController
- **Models (58+ 測試)**：User、Container、BatteryPack 模型與關聯
- **Jobs (30+ 測試)**：ProcessSensorDataJob、TriggerFireSuppressionJob
- **Factories (23 測試)**：完整測試資料生成支援

### 品質保證
- **Mock 策略**：外部服務模擬 (Relay、PLC)
- **錯誤情境**：網路異常、資料庫失敗處理
- **效能驗證**：非同步處理、併發安全性
- **安全測試**：認證授權、輸入驗證、稽核日誌

## 📝 技術棧

- **框架**：Laravel 12
- **認證**：Laravel Sanctum
- **資料庫**：MariaDB/MySQL
- **快取**：Redis
- **佇列**：Redis Queue
- **即時通訊**：WebSocket Broadcasting
- **測試**：PHPUnit、Mockery、Factory Pattern

## 🤝 相關服務

- **前端介面**：Vue.js 監控儀表板 (`/admin`)
- **中繼服務**：Node.js PLC 通訊服務 (`/relay`)

---

**專案版本**：v1.0.0  
**技術支援**：智慧消防監控系統
