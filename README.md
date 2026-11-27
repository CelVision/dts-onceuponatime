# 常磐大逃杀（NMForce PHPDTS）

A PHP-based Battle Royale web game featuring a Monorepo backend package (`backend/`): procedural game modules (`backend/include/`) + OO in-memory battle kernel (`backend/src/Engine/`) + stateless Yii3 HTTP REST API gateway (`backend/public/index.php`) + PHP WebSocket daemon (`backend/bin/ws_server.php`).

## 1. 部署与环境要求（Deployment Requirements）

### 1.1 运行时与扩展依赖

| 组件 | 当前兼容主链路（Stage 4.7） | 路线 A（Yii3 API 网关 / Monorepo 目标基线） | 说明 |
| :--- | :--- | :--- | :--- |
| **PHP** | **PHP 7.4.32** | **PHP >= 8.1** | `backend/public/index.php` 的 `/api/v2/*` Yii3 HTTP 路由要求 PHP 8.1+；传统文字端入口兼容 PHP 7.4 与 PHP 8.1。不再支持 PHP 5.x/7.0–7.3。 |
| **必选 PHP 扩展** | `mysqli`, `pdo_mysql`, `json`, `mbstring`, `sockets` | 同左（外加 `ctype`, `filter`, `openssl`, `curl`） | `backend/bin/ws_server.php` 需要 `sockets`；数据库脚本与 `PlayerRowCodec` 需要 `mysqli` + `pdo_mysql`。 |
| **数据库** | **MySQL >= 5.7.8** / **MariaDB >= 10.2** | **MySQL >= 5.7.8** / **MariaDB >= 10.2** | 全库表已统一为 `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4`，且 `v4_clean` 及迁移脚本依赖原生 `JSON` 类型与 `JSON_OBJECT` / `JSON_VALID`。 |
| **Web 服务器与反代** | IIS 10 / Nginx / Apache | Linux Nginx / Docker / Apache / IIS 10 | **站点物理路径（DocumentRoot）必须指向 `backend/public/`**；配置 `/ws` → WebSocket 反代、`/app/` SPA History 回退及 `Front Controller` 重写（见 [nginx/conf.d/default.conf](file:///c:/inetpub/wwwroot/nginx/conf.d/default.conf)、[backend/public/.htaccess](file:///c:/inetpub/wwwroot/backend/public/.htaccess) 或 [backend/public/web.config](file:///c:/inetpub/wwwroot/backend/public/web.config)）。 |
| **Composer** | 可选（零依赖 `backend/include/engine.inc.php` 自动加载） | **必需（Composer >= 2.2）** | 在 `backend/` 下执行 `composer install` 安装瘦身后的 Yii3 REST API 依赖。 |
| **Node.js（仅构建期）** | 暂不需要 | **Node.js >= 20 LTS** + npm | 仅本地开发或 CI / Docker 构建 `frontend/` → `backend/public/app/` 时使用，**远端生产服务器无需安装 Node.js**。 |

### 1.2 目录写入权限（Linux / 非 WINNT 环境）
确保以下目录可写：
- `backend/gamedata/`（含 `bak/`、`templates/`、`cache/`、`config/`）
- `backend/runtime/`（Yii3 运行日志与缓存）
- `backend/public/records/`（录像文件，如开启录制）

---

## 2. 安装与初始化（Installation）

1. **拉取代码并配置核心连接**：
   ```bash
   git clone https://github.com/amarillonmc/phpdts.git
   cd phpdts/backend
   cp config.inc.php.sample config.inc.php
   ```
   编辑 `backend/config.inc.php`，配置 `$dbhost`、`$dbuser`、`$dbpw`、`$dbname`、`$tablepre`（默认 `acbra3_`）、`$dbcharset = 'utf8mb4'` 与 `$gamefounder`。

2. **安装数据库（推荐直接导入最新权威基准，二选一）**：
   - **方式 A（推荐，命令行/phpMyAdmin 全新初始化）**：直接导入 [backend/gamedata/sql/all.sql](file:///c:/inetpub/wwwroot/backend/gamedata/sql/all.sql)（含全套 15 张 `InnoDB + utf8mb4` 表、M4.7.1 热点索引及初始大房间 `groomid=0` 记录），再在 `acbra3_users` 插入或注册你的 `$gamefounder` 管理员账号。
   - **方式 B（Web 安装向导）**：将 WebRoot 指向 `backend/public` 后访问 `http://your-domain/install.php`。

3. **（路线 A API 网关）安装 Composer 依赖与构建前端包**：
   ```bash
   cd phpdts/backend
   cp .env.example .env
   composer install --no-dev   # 需 PHP >= 8.1

   cd ../frontend
   npm install
   npm run build               # 生成纯静态产物至 backend/public/app/（开发期热更新用 npm run dev）
   ```
   > 说明：`backend/config/common/params.php` 已自动复用 `backend/config.inc.php` 中的数据库配置；若将 `frontend/` 单独部署在独立静态域名或 CDN，构建时设置 `VITE_APP_BASE=/` 与 `VITE_API_BASE=https://your-api-domain`，并在 `backend/.env` 配置 `CORS_ALLOWED_ORIGINS`。

4. **Docker 一键部署（非 IIS Linux 推荐基线）**：
   ```bash
   docker compose up -d --build
   ```
   多阶段 [Dockerfile](file:///c:/inetpub/wwwroot/Dockerfile) 会自动完成前端打包与 `composer install`，并通过独立 `ws` 容器常驻运行 `backend/bin/ws_server.php`。

---

## 3. 常驻守护进程与测试（Daemons & Verification）

### 3.1 启动 WebSocket 实时战场 & `1Hz RoomTimer` 守护进程
```bash
php backend/bin/ws_server.php --port=2346
```
Windows / IIS 可作为后台服务或独立进程运行，Linux 可配合 `systemd` / `supervisor` / `screen` 托管。Web 服务器需将 `/ws` 请求反代至 `127.0.0.1:2346`（见 [backend/public/web.config](file:///c:/inetpub/wwwroot/backend/public/web.config)）。

### 3.2 启动机器人服务（可选）
```bash
cd backend && bash ./bot/bot_enable.sh
```

### 3.3 运行回归测试
Windows PowerShell：
```powershell
& "C:\soft\7.4\php.exe" backend/tests/test_engine_stage4_7_perf.php
& "C:\soft\8.1\php.exe" backend/tests/test_engine_phase1_api.php
& "C:\soft\8.1\php.exe" backend/tests/test_phase2_layout.php
```
完整 18 套回归测试命令列表及仓库卫生规范见 [AGENTS.md](file:///c:/inetpub/wwwroot/AGENTS.md)。

---

## 4. 架构演进与开发说明（Yii3 API 网关 + Monorepo 路线）

1. **瘦身后的 Yii3 定位（路线 A）**：
   - `backend/composer.json` 与 `backend/config/` 仅保留无状态 HTTP JSON REST API 骨架（`router-fastroute` + `di` + `data-response` + `db-mysql`），与 `backend/public/index.php` 统一 Front Controller 协同工作。
   - 修改 `backend/config/configuration.php` 或 DI 配置后需在 `backend/` 执行 `composer du` 更新 `.merge-plan.php`。
   - 本地免 IIS 启动统一开发服务：`php -S 127.0.0.1:8080 -t backend/public backend/public/index.php`。
2. **双进程分工边界**：
   - **平台侧 HTTP API**：由 `backend/public/index.php` 经 Yii3 无状态 JSON 控制器 `/api/v2/*` 响应；
   - **对局热路径与房间推送**：始终驻留于零框架依赖的 `backend/src/Engine/` + `backend/bin/ws_server.php`，不经由 Yii3 HTTP 生命周期。
3. **详细演进路线图**：
   - 引擎架构五阶段规划（M1–M5）：[docs/engine_rebuild_plan.md](file:///c:/inetpub/wwwroot/docs/engine_rebuild_plan.md)
   - 前后端分离与 Monorepo 目录重构计划：[docs/monorepo_decoupling_plan.md](file:///c:/inetpub/wwwroot/docs/monorepo_decoupling_plan.md)
