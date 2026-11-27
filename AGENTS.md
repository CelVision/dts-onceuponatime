# NMForce PHPDTS (常磐大逃杀) Agent Guidelines

## 1. Environment & Runtimes
- **PHP Interpreter**: PHP 7.4.32 is located at `C:\soft\7.4\php.exe` (PHP 8.1 is at `C:\soft\8.1\php.exe`). When running scripts, tests, or linters from powershell, invoke `& "C:\soft\7.4\php.exe" <script>`.
- **File Encoding**: All source code, configs, cache files, and templates MUST be saved in **UTF-8 without BOM**. Avoid PowerShell `Set-Content` defaults which write ANSI/GBK; use .NET `[System.IO.File]::WriteAllText(..., (New-Object System.Text.UTF8Encoding($false)))` or standard agent file editing tools.

## 2. Repository Architecture (Monorepo Backend + Frontend + Contracts)
The repository isolates backend PHP/runtime files under `backend/`, exposes only `backend/public/` as the Web DocumentRoot, and builds the decoupled Vue 3 SPA from `frontend/` + `contracts/` into `backend/public/app/`:
- **Public Web DocumentRoot (`backend/public/`)**: `backend/public/index.php` is the unified Front Controller serving `/api/v2/*` REST endpoints (Yii3, PHP >= 8.1), `/app/*` SPA History fallback (when `backend/public/app/index.html` is built), and allowlisted legacy procedural entrypoints (`backend/*.php`), alongside `assets/{js,css}/`, `tools/damage_calculator.html`, `img/`, `map/`, `records/`, `.htaccess`, and `web.config`. Direct HTTP access to `backend/config.inc.php`, `backend/gamedata/`, `backend/include/`, or `backend/src/` is blocked.
- **Frontend & Shared Contracts (`frontend/`, `contracts/`)**: `contracts/src/index.ts` defines shared TypeScript API/ViewModel/WebSocket contracts; `frontend/` contains the independent Vue 3 + TypeScript + Vite + Tailwind v4 SPA compiled into static assets (`backend/public/app/` by default, or standalone `VITE_APP_BASE=/`). Production servers never require Node.js at runtime.
- **Core Engine (Procedural)**: `backend/include/` contains pure PHP game engine modules (`common.inc.php`, `system.func.php`, `roommng.func.php`, `backend/include/game/`, `backend/include/admin/`).
- **Modern Framework (Yii3 / PSR-4)**: `backend/src/` contains PSR-4 code (`NMForce\PHPDTS\`), `backend/config/` holds Yii configuration, and `backend/bin/` (`ws_server.php`, `devtools.php`) / `backend/bot/` hold CLI tools and daemons.
- **Templates**: `backend/templates/default/*.htm` are compiled into executable PHP files in `backend/gamedata/templates/1_*.tpl.php` via `backend/include/template.func.php`.
- **Runtime & Cache**: `backend/gamedata/cache/` contains cached configs (`gameresource_*.php`, `gamecfg_*.php`, `clubskills_*.php`, `npcdict_*.php`); `backend/gamedata/sql/` holds database schemas (`all.sql`, `players.sql`, `reset.sql`, etc.); normalized JSON domains reside in `backend/gamedata/config/`.
- **Room Isolation**: Each game room has independent tables prefixed `acbra3_s{groomid}_*`, dynamic configuration detected via `roommng_resolve_gamecfg()`, and per-room copy files `backend/gamedata/cache/gameresource_room_{groomid}.php`.
- **Tests & Documentation**: Regression tests live in `backend/tests/` (`backend/tests/test_*.php`), using `define('GAME_ROOT', dirname(__DIR__) . '/');`. Plans, changelogs (`docs/pastlogs/`), and developer samples (`docs/skill_sample/`) live at top-level `docs/`.

## 3. Essential In-Game Skills (clubskills)
- Defined in `backend/gamedata/cache/clubskills_1.php` and managed by `backend/include/game/revclubskills.func.php`.
- **Universal Essential Skills (All standard clubs)**:
  - `s_hp` (生命强化): Consumes skill points to increase max HP (`status` = `hp`, `mhp`).
  - `s_ad` (攻防强化): Consumes skill points to increase base attack/defense (`status` = `att`, `def`).
  - `f_heal` (自愈): Consumes skill points to recover all HP/SP and clear injuries/debuffs (`events` = `heal`).
- **Club-Specific Skills**: Loaded from `$club_skillslist[$clubId]` and tracked in player's JSON column `clbpara` (`skill`, `skillpara`, `starttimes`, `lasttimes`, `lastturns`).
- **Blacklists**: Specific clubs like Club 17 (走路萌物) cannot upgrade `s_hp` or `s_ad`.

## 4. Key Maintenance & Sync Obligations
- **Game Mode Dual-Config Sync**:
  - `gamecfg=1` is Normal Mode (35 maps); `gamecfg=2` is Quick Mode (11 maps drawn by tags `growth`, `equip`, `shop`, `seed`).
  - When modifying `backend/gamedata/cache/gameresource_1.php` or `gamecfg_1.php`, re-derivation or corresponding updates to `gameresource_2.php` and `gamecfg_2.php` are required.
- **System Config Registry**:
  - `backend/gamedata/system.php` must maintain the room mode registry:
    `$roommodes = Array(1 => '常规模式', 2 => '快速模式');`
- **NPC System**:
  - NPC definitions reside in `backend/gamedata/config/npc_dict_1.json`.
  - Spawning rules reside in `backend/gamedata/config/spawn_rules_*.json` and split maps in `backend/gamedata/config/maps_1/map_*.json` (compiled into `backend/gamedata/cache/gameresource_*.php` under `$npc_spawn_config`).

## 5. Repository Hygiene & Organization Rules
- **Directory Placement**:
  - Never place `test_*.php` scripts, refactor plans/logs (`*_plan.md`, `*_log.md`), or one-off maintenance scripts in the Monorepo root or `backend/` root. Place tests in `backend/tests/` and plans/docs/samples in top-level `docs/`.
  - Temporary exploration scripts or JSON dumps belong exclusively in `scratch/` (gitignored) and must be deleted once the task finishes.
- **No Debug or Backup Leftovers**:
  - Never commit or leave active `debug.txt` / `file_put_contents` debug writes, `.bak*`, `.htm2`, `.swp`, or runtime `process*.lock` / `gameresource_room_*.php` files in the tree.
  - Keep active config data strictly in `backend/gamedata/cache/` (or normalized JSON domains in `backend/gamedata/config/`) and SQL schemas in `backend/gamedata/sql/` (do not duplicate them directly under `backend/gamedata/`).
  - Keep `backend/templates/default/` strictly for active `.htm` templates and `templates.lang.php`; put example templates in `docs/`.
- **Deployment Isolation**:
  - `.github/workflows/deploy.yaml` builds `backend/vendor/` and `backend/public/app/` in CI before syncing via FTP; ensure non-production directories (`contracts/**`, `frontend/**`, `tests/**`, `backend/tests/**`, `docs/**`, `scratch/**`, `.vscode/**`, `.github/**`, `AGENTS.md`, `debug.txt`, `backend/bin/**`, `backend/runtime/logs/**`) remain in its `exclude:` block whenever adding new non-runtime paths.
  - Keep `frontend/node_modules/`, `frontend/dist/`, and built `backend/public/app/` gitignored.

## 6. Verification & Test Suite
Always run test suites (from Monorepo root) to ensure regressions are caught before committing:
```powershell
& "C:\soft\7.4\php.exe" backend/tests/test_map_flags.php
& "C:\soft\7.4\php.exe" backend/tests/test_maps_mode.php
& "C:\soft\7.4\php.exe" backend/tests/test_room_mode.php
& "C:\soft\7.4\php.exe" backend/tests/test_admin_cfgmng.php
& "C:\soft\7.4\php.exe" backend/tests/test_init_pool.php
& "C:\soft\7.4\php.exe" backend/tests/test_spawn_config_equiv.php
& "C:\soft\7.4\php.exe" backend/tests/test_tpl_compile.php
& "C:\soft\7.4\php.exe" backend/tests/test_map_npc_spawn.php
& "C:\soft\7.4\php.exe" backend/tests/test_engine_stage1_bridge.php
& "C:\soft\7.4\php.exe" backend/tests/test_engine_stage2_events.php
& "C:\soft\7.4\php.exe" backend/tests/test_engine_stage3_ws.php
& "C:\soft\7.4\php.exe" backend/tests/test_engine_stage4_memory.php
& "C:\soft\7.4\php.exe" backend/tests/test_engine_stage4_5_normalization.php
& "C:\soft\7.4\php.exe" backend/tests/test_engine_stage4_6_cache_config.php
& "C:\soft\7.4\php.exe" backend/tests/test_engine_stage4_7_perf.php
& "C:\soft\8.1\php.exe" backend/tests/test_engine_phase1_api.php
& "C:\soft\8.1\php.exe" backend/tests/test_phase2_layout.php
npm --prefix frontend run build
```
For Club 37 changes, also run:
```powershell
& "C:\soft\7.4\php.exe" backend/tests/test_club37.php
```

