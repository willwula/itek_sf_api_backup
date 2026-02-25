# 智慧消防系統 (SFS) - 資料庫實體關係圖 (ERD)

## 概覽

本文檔描述了智慧消防系統的資料庫架構，系統設計用於工業電池儲存容器的火災監控和抑制。

## 資料庫架構圖

```
                        ┌─────────────────┐
                        │     users       │
                        │                 │
                        │ • id (PK)       │
                        │ • name          │
                        │ • email (UQ)    │
                        │ • role          │
                        │ • is_active     │
                        │ • password      │
                        │ • last_login_at │
                        │ • created_at    │
                        │ • updated_at    │
                        └─────────────────┘
                                │
                                │ 1:N (tokenable)
                                ▼
                        ┌─────────────────┐
                        │personal_access_ │
                        │    tokens       │
                        │                 │
                        │ • id (PK)       │
                        │ • tokenable_id  │
                        │ • tokenable_type│
                        │ • name          │
                        │ • token (UQ)    │
                        │ • abilities     │
                        │ • last_used_at  │
                        │ • expires_at    │
                        │ • created_at    │
                        │ • updated_at    │
                        └─────────────────┘

┌─────────────────┐
│   containers    │      1:N
│                 │ ─────────────────┐
│ • id (PK)       │                  │
│ • container_id  │                  ▼
│   (UQ)          │          ┌─────────────────┐
│ • name          │          │ storage_units   │
│ • location      │          │                 │      1:N
│ • metadata      │          │ • id (PK)       │ ─────────────────┐
│ • created_at    │          │ • container_id  │                  │
│ • updated_at    │          │   (FK)          │                  ▼
└─────────────────┘          │ • unit_id       │          ┌─────────────────┐
                             │ • plc_id        │          │  battery_packs  │
                             │ • plc_host      │          │                 │
                             │ • plc_port      │          │ • id (PK)       │
                             │ • is_active     │          │ • storage_unit_ │
                             │ • created_at    │          │   id (FK)       │
                             │ • updated_at    │          │ • pack_number   │
                             │                 │          │ • temperature_  │
                             │ UQ: container_  │          │   register      │
                             │     id, unit_id │          │ • valve_coil    │
                             └─────────────────┘          │ • is_active     │
                                                          │ • created_at    │
                                                          │ • updated_at    │
                                                          │                 │
                                                          │ UQ: storage_    │
                                                          │     unit_id,    │
                                                          │     pack_number │
                                                          └─────────────────┘
                                                                   │
                                                                   │ 1:N
                                                  ┌────────────────┼────────────────┐
                                                  │                │                │
                                                  ▼                ▼                ▼
                                          ┌─────────────────┐ ┌─────────────────┐ ┌─────────────────┐
                                          │  sensor_data    │ │     alerts      │ │ control_actions │
                                          │                 │ │                 │ │                 │
                                          │ • id (PK)       │ │ • id (PK)       │ │ • id (PK)       │
                                          │ • battery_pack_ │ │ • battery_pack_ │ │ • alert_id (FK) │
                                          │   id (FK)       │ │   id (FK)       │ │ • battery_pack_ │
                                          │ • temperature   │ │ • level         │ │   id (FK)       │
                                          │ • quality       │ │ • temperature   │ │ • action_type   │
                                          │ • measured_at   │ │ • threshold     │ │ • trigger_type  │
                                          │ • created_at    │ │ • message       │ │ • status        │
                                          │ • updated_at    │ │ • triggered_at  │ │ • command_sent  │
                                          │                 │ │ • acknowledged_ │ │ • response_     │
                                          │ IDX: battery_   │ │   at            │ │   received      │
                                          │      pack_id,   │ │ • resolved_at   │ │ • executed_at   │
                                          │      measured_at│ │ • status        │ │ • created_at    │
                                          │ IDX: measured_at│ │ • created_at    │ │ • updated_at    │
                                          └─────────────────┘ │ • updated_at    │ └─────────────────┘
                                                              │                 │          ▲
                                                              │ IDX: battery_   │          │
                                                              │      pack_id,   │          │ 1:N
                                                              │      triggered_ │          │
                                                              │      at         │          │
                                                              │ IDX: status,    │ ─────────┘
                                                              │      level      │
                                                              └─────────────────┘

                        ┌─────────────────┐
                        │    sessions     │
                        │                 │
                        │ • id (PK)       │
                        │ • user_id (FK)  │
                        │ • ip_address    │
                        │ • user_agent    │
                        │ • payload       │
                        │ • last_activity │
                        │                 │
                        │ IDX: user_id    │
                        │ IDX: last_      │
                        │      activity   │
                        └─────────────────┘

                        ┌─────────────────┐
                        │password_reset_  │
                        │    tokens       │
                        │                 │
                        │ • email (PK)    │
                        │ • token         │
                        │ • created_at    │
                        └─────────────────┘
```

## 資料表詳細說明

### 核心業務表

#### 1. containers (容器)
- **用途**: 儲存電池容器的基本資訊
- **關鍵欄位**:
  - `container_id`: 唯一容器識別碼
  - `name`: 容器名稱
  - `location`: 容器位置
  - `metadata`: JSON格式的額外資訊

#### 2. storage_units (儲存單元)
- **用途**: 每個容器內的儲存單元，對應一個PLC連線
- **關鍵欄位**:
  - `unit_id`: 單元編號 (1-10)
  - `plc_id`: PLC設備識別碼
  - `plc_host`: PLC IP位址
  - `plc_port`: PLC通訊埠 (預設502)
- **約束**: `(container_id, unit_id)` 唯一

#### 3. battery_packs (電池組)
- **用途**: 每個儲存單元內的電池組，最多22個
- **關鍵欄位**:
  - `pack_number`: 電池組編號 (1-22)
  - `temperature_register`: 溫度感測器Modbus暫存器位址
  - `valve_coil`: 電磁閥線圈位址
- **約束**: `(storage_unit_id, pack_number)` 唯一

### 監控資料表

#### 4. sensor_data (感測器資料)
- **用途**: 時間序列溫度資料
- **關鍵欄位**:
  - `temperature`: 溫度值 (精度到小數點後2位)
  - `quality`: 資料品質 (good/bad/uncertain)
  - `measured_at`: 測量時間
- **索引**: 
  - `(battery_pack_id, measured_at)` - 查詢特定電池組歷史資料
  - `measured_at` - 按時間查詢

#### 5. alerts (告警)
- **用途**: 溫度告警記錄
- **關鍵欄位**:
  - `level`: 告警等級 (warning/critical)
  - `temperature`: 觸發溫度
  - `threshold`: 告警閾值
  - `status`: 告警狀態 (active/acknowledged/resolved)
- **索引**:
  - `(battery_pack_id, triggered_at)` - 電池組告警歷史
  - `(status, level)` - 告警狀態查詢

#### 6. control_actions (控制動作)
- **用途**: 消防控制動作記錄
- **關鍵欄位**:
  - `action_type`: 動作類型 (valve_open/valve_close)
  - `trigger_type`: 觸發方式 (automatic/manual)
  - `status`: 執行狀態 (pending/executed/failed)
  - `command_sent`: 發送的命令
  - `response_received`: 收到的回應

### 系統管理表

#### 7. users (使用者)
- **用途**: 系統使用者管理
- **關鍵欄位**:
  - `role`: 使用者角色 (admin/operator/monitor)
  - `is_active`: 帳號狀態
  - `last_login_at`: 最後登入時間

#### 8. personal_access_tokens (API Token)
- **用途**: Laravel Sanctum API認證Token
- **關鍵欄位**:
  - `tokenable_type`: 多型關聯類型 (User)
  - `tokenable_id`: 關聯ID
  - `token`: 加密Token
  - `abilities`: Token權限

#### 9. sessions (會話)
- **用途**: 使用者會話管理
- **關鍵欄位**:
  - `user_id`: 關聯使用者
  - `payload`: 會話資料
  - `last_activity`: 最後活動時間

#### 10. password_reset_tokens (密碼重設)
- **用途**: 密碼重設Token管理
- **關鍵欄位**:
  - `email`: 使用者信箱 (主鍵)
  - `token`: 重設Token

## 業務邏輯關係

### 階層結構
```
Container (1) → Storage Units (1-10) → Battery Packs (1-22)
```

### 資料流程
1. **感測器資料收集**: Node.js Relay → sensor_data
2. **告警檢測**: sensor_data → alerts (基於溫度閾值)
3. **消防控制**: alerts → control_actions (自動或手動觸發)

### 溫度閾值
- **正常**: < 160°C
- **警告**: ≥ 160°C → 記錄alerts (level: warning)
- **危急**: ≥ 240°C → 記錄alerts (level: critical) + 自動消防

### 使用者角色權限
- **admin**: 完整系統控制
- **operator**: 監控、告警管理、手動消防控制
- **monitor**: 僅查看權限

## 效能考量

### 索引策略
- **時間序列查詢**: sensor_data 的時間索引
- **告警查詢**: alerts 的狀態和等級索引
- **關聯查詢**: 外鍵自動索引

### 資料保存
- **sensor_data**: 建議保存1年歷史資料
- **alerts**: 永久保存以符合稽核要求
- **control_actions**: 永久保存以符合安全記錄要求

### 清理策略
- **sessions**: 定期清理過期會話
- **password_reset_tokens**: 定期清理過期Token
- **personal_access_tokens**: 清理未使用的Token

---

**最後更新**: 2025-07-01  
**資料庫版本**: Laravel 11 Migrations  
**作者**: 智慧消防系統開發團隊