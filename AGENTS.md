# NMForce PHPDTS (常磐大逃杀) Agent Guidelines

## 1. Environment & Runtimes
- **PHP Interpreter**: PHP 7.4.32 is located at `C:\soft\7.4\php.exe` (PHP 8.1 is at `C:\soft\8.1\php.exe`). When running scripts, tests, or linters from powershell, invoke `& "C:\soft\7.4\php.exe" <script>`.
- **File Encoding**: All source code, configs, cache files, and templates MUST be saved in **UTF-8 without BOM**. Avoid PowerShell `Set-Content` defaults which write ANSI/GBK; use .NET `[System.IO.File]::WriteAllText(..., (New-Object System.Text.UTF8Encoding($false)))` or standard agent file editing tools.

## 2. Repository Architecture
The repository is a hybrid architecture:
- **Public Web Entrypoints**: Root `*.php` scripts (`index.php`, `game.php`, `command.php`, `admin.php`, `help*.php`, etc.) serve the live procedural game. Keep non-runtime scripts out of the web root.
- **Core Engine (Procedural)**: `include/` contains the game engine (`common.inc.php`, `system.func.php`, `roommng.func.php`, `include/game/`, `include/admin/`).
- **Modern Framework (Yii3 / PSR-4)**: `src/` contains PSR-4 code (`NMForce\PHPDTS\`) and `config/` holds Yii configuration.
- **Templates**: `templates/default/*.htm` are compiled into executable PHP files in `gamedata/templates/1_*.tpl.php` via `include/template.func.php`.
- **Runtime & Cache**: `gamedata/cache/` contains cached configs (`gameresource_*.php`, `gamecfg_*.php`, `clubskills_*.php`, `npcdict_*.php`); `gamedata/sql/` holds database schemas (`all.sql`, `players.sql`, `reset.sql`, etc.).
- **Room Isolation**: Each game room has independent tables prefixed `acbra3_s{groomid}_*`, dynamic configuration detected via `roommng_resolve_gamecfg()`, and per-room copy files `gameresource_room_{groomid}.php`.
- **Tests & Documentation**: Regression tests live in `tests/` (`tests/test_*.php`), using `define('GAME_ROOT', dirname(__DIR__) . '/');`. Refactor plans, migration logs, and developer template samples (`docs/skill_sample/`) live in `docs/`.

## 3. Essential In-Game Skills (clubskills)
- Defined in `gamedata/cache/clubskills_1.php` and managed by `include/game/revclubskills.func.php`.
- **Universal Essential Skills (All standard clubs)**:
  - `s_hp` (生命强化): Consumes skill points to increase max HP (`status` = `hp`, `mhp`).
  - `s_ad` (攻防强化): Consumes skill points to increase base attack/defense (`status` = `att`, `def`).
  - `f_heal` (自愈): Consumes skill points to recover all HP/SP and clear injuries/debuffs (`events` = `heal`).
- **Club-Specific Skills**: Loaded from `$club_skillslist[$clubId]` and tracked in player's JSON column `clbpara` (`skill`, `skillpara`, `starttimes`, `lasttimes`, `lastturns`).
- **Blacklists**: Specific clubs like Club 17 (走路萌物) cannot upgrade `s_hp` or `s_ad`.

## 4. Key Maintenance & Sync Obligations
- **Game Mode Dual-Config Sync**:
  - `gamecfg=1` is Normal Mode (35 maps); `gamecfg=2` is Quick Mode (11 maps drawn by tags `growth`, `equip`, `shop`, `seed`).
  - When modifying `gameresource_1.php` or `gamecfg_1.php`, re-derivation or corresponding updates to `gameresource_2.php` and `gamecfg_2.php` are required.
- **System Config Registry**:
  - `gamedata/system.php` must maintain the room mode registry:
    `$roommodes = Array(1 => '常规模式', 2 => '快速模式');`
- **NPC System**:
  - NPC definitions reside in `gamedata/cache/npcdict_1.php`.
  - Spawning rules are defined in `gameresource_*.php` under `$npc_spawn_config`.

## 5. Repository Hygiene & Organization Rules
- **Directory Placement**:
  - Never place `test_*.php` scripts, refactor plans/logs (`*_plan.md`, `*_log.md`), or one-off maintenance scripts in the repository root. Place tests in `tests/` and plans/docs/samples in `docs/`.
  - Temporary exploration scripts or JSON dumps belong exclusively in `scratch/` (gitignored) and must be deleted once the task finishes.
- **No Debug or Backup Leftovers**:
  - Never commit or leave active `debug.txt` / `file_put_contents` debug writes, `.bak*`, `.htm2`, `.swp`, or runtime `process*.lock` / `gameresource_room_*.php` files in the tree.
  - Keep active config data strictly in `gamedata/cache/` and SQL schemas in `gamedata/sql/` (do not duplicate them directly under `gamedata/`).
  - Keep `templates/default/` strictly for active `.htm` templates and `templates.lang.php`; put example templates in `docs/`.
- **Deployment Isolation**:
  - `.github/workflows/deploy.yaml` syncs `main` via FTP; ensure non-production directories (`tests/**`, `docs/**`, `scratch/**`, `.vscode/**`, `.github/**`, `AGENTS.md`, `debug.txt`) remain in its `exclude:` block whenever adding new non-runtime paths.

## 6. Verification & Test Suite
Always run test suites (from repository root or `tests/`) to ensure regressions are caught before committing:
```powershell
& "C:\soft\7.4\php.exe" tests/test_map_flags.php
& "C:\soft\7.4\php.exe" tests/test_maps_mode.php
& "C:\soft\7.4\php.exe" tests/test_room_mode.php
& "C:\soft\7.4\php.exe" tests/test_admin_cfgmng.php
& "C:\soft\7.4\php.exe" tests/test_init_pool.php
& "C:\soft\7.4\php.exe" tests/test_spawn_config_equiv.php
& "C:\soft\7.4\php.exe" tests/test_tpl_compile.php
& "C:\soft\7.4\php.exe" tests/test_map_npc_spawn.php
& "C:\soft\7.4\php.exe" tests/test_engine_stage1_bridge.php
& "C:\soft\7.4\php.exe" tests/test_engine_stage2_events.php
& "C:\soft\7.4\php.exe" tests/test_engine_stage3_ws.php
& "C:\soft\7.4\php.exe" tests/test_engine_stage4_memory.php
& "C:\soft\7.4\php.exe" tests/test_engine_stage4_5_normalization.php
& "C:\soft\7.4\php.exe" tests/test_engine_stage4_6_cache_config.php
```
For Club 37 changes, also run:
```powershell
& "C:\soft\7.4\php.exe" tests/test_club37.php
```

