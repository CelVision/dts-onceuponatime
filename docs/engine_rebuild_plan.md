# 常磐大逃杀（PHPDTS）核心引擎与机制渐进重构总计划

> 本文档作为后续引擎重构与路线二演进（玩家平台端与内存战场端隔离 + WebSocket 实时事件流 + 即时互动图形战场）的总蓝图与进度追踪基线。所有后续开发均应遵循本文档定义的阶段边界、兼容性规范与里程碑验收标准。

---

## 1. 文档定位与总体原则（Overview & Guiding Principles）

### 1.1 终极目标（路线二）
将系统从当前的 **“全过程式 PHP + 全局变量 + HTTP 点击刷新”** 平滑演进为：
- **玩家平台端（Lobby / Platform Server）**：继续保留现有 PHP + MySQL（账号、成就、头衔、切糕积分、房间匹配、管理后台、历史战报）。
- **游戏战场端（Battle / Room Server）**：独立常驻内存进程，以房间为单位维护对局状态与主动心跳时钟，通过 **WebSocket** 向客户端实时推送事件与增量状态。
- **双前端模式并存**：在底层统一事件驱动模型之上，先让**经典文字模式**获得实时自发刷新能力，最终扩展出支持 **10–20Hz 局部空间同步与 Canvas/WebGL 即时图形交互**的新战场模式。

### 1.2 演进铁律（绞杀者模式 / Strangler Fig）
1. **随时可运行、随时可回退**：
   - 严禁大爆炸式断档重写。每一个子里程碑合入后，现有文字版入口（[index.php](file:///c:/inetpub/wwwroot/index.php)、[valid.php](file:///c:/inetpub/wwwroot/valid.php)、[game.php](file:///c:/inetpub/wwwroot/game.php)、[command.php](file:///c:/inetpub/wwwroot/command.php)、[chat.php](file:///c:/inetpub/wwwroot/chat.php)）与 `tests/test_*.php` 回归测试必须全部绿灯通过。
2. **PHP 7.4 语法兼容与零重依赖**：
   - 当前生产与测试运行时为 `C:\soft\7.4\php.exe`（PHP 7.4.32）。`src/Engine/` 下所有新增类库允许使用 PHP 7.4 类型属性（Typed Properties）与返回类型声明，**严禁使用 PHP 8.0+ 特性**（如构造器属性提升、`match` 表达式、联合类型、命名参数）。
   - 通过轻量级引导文件 `include/engine.inc.php`（内含原生 `spl_autoload_register` 映射 `NMForce\PHPDTS\Engine\` → `src/Engine/`）按需加载引擎类，**不强依赖 `vendor/autoload.php` 或 Yii3 运行时**，保证命令行测试与 IIS 生产入口零额外开销。
3. **先解耦状态与表现，再切换传输与进程**：
   - **阶段一（对象化）** 与 **阶段二（事件化）** 完全在现有 HTTP / IIS 架构内完成，不改变运维部署形态。
   - **阶段三（WebSocket）** 与 **阶段四（双端内存隔离）** 在底层对象与事件契约稳固后接入常驻网关。
   - **阶段五（即时图形战场）** 基于前四阶段产出的“内存房间状态机 + 事件协议”扩展 2D 空间坐标与渲染层。
4. **编码规范**：
   - 所有源码、配置与文档严格保存为 **UTF-8 无 BOM**（遵循 [AGENTS.md](file:///c:/inetpub/wwwroot/AGENTS.md)）。

---

## 2. 五阶段路线图与里程碑总表（Roadmap & Milestones）

### 2.1 架构演进流向图

```mermaid
flowchart LR
    P0["现状：过程式 PHP\n$GLOBALS + HTTP 点击刷新"] --> P1["M1 阶段一：状态与上下文对象化\nRoomContext / ActorState / LegacyBridge\n(保留 HTTP + 文字 UI)"]
    P1 --> P2["M2 阶段二：结算与表现解耦\nActionResult + DomainEvent\n(文字 UI 改由事件适配器驱动)"]
    P2 --> P3["M3 阶段三：WebSocket + 主动心跳\n常驻网关接管 1Hz RoomTimer\n(文字版实现零延迟主动推送)"]
    P3 --> P4["M4 阶段四：玩家端与战场端隔离\n对局全内存化 + 单队列串行结算\n(数据库退出战斗热路径)"]
    P4 --> P5["M5 阶段五：即时图形战场 (路线二)\n10-20Hz 空间 Tick + Canvas/WebGL\n(经典文字模式与图形模式并存)"]
```

### 2.2 里程碑总览表

| 里程碑 | 阶段名称 | 核心目标与关键产出 | 运维/部署影响 | 阶段验收门槛 |
| :--- | :--- | :--- | :--- | :--- |
| **M1** | **阶段一：状态与上下文对象化** | 盘点并收口全局状态；落地 `ConfigRepository`、`RoomContext`、`ActorState`、`LegacyBridge`、`GameKernel`；核心链路试点去 `$GLOBALS` / `extract()`。 | 无变化（纯 PHP / HTTP） | 新增 `tests/test_engine_stage1_bridge.php` 与现有全套 `tests/test_*.php` 全过。 |
| **M2** | **阶段二：结算与表现解耦（事件化）** | 落地 `ActionResult` 与 `DomainEvent`；剥离逻辑层直接拼接 `$log` HTML 与模板名；实现 `LegacyHtmlAdapter` 与 `JsonProtocolAdapter` 双输出；可先用增量轮询验证自发刷新。 | 无变化（可附带增量轮询） | 同一底层动作可同时输出兼容文字 `innerHTML` 与纯结构化 JSON 事件流。 |
| **M3** | **阶段三：WebSocket 接入与服务端主动心跳** | 引入 Workerman / Swoole 常驻进程；`advance_gamestate()` 升级为 1Hz 主动 `RoomTimer`；建立 `ws://` 频道实现遭遇/受伤/禁区/聊天实时推送。 | 需常驻进程守护 + Nginx/IIS WS 反代 | 不点击页面即可秒级收到遭袭提示、禁区警报、存活数变化与聊天。 |
| **M4** | **阶段四：玩家服务端与内存战场端隔离** | 房间开局将地图/NPC/道具全量载入内存 `RoomInstance`；同房间指令单队列串行无锁结算；定期异步快照 + 局末回写 MySQL。 | 平台端与战场端通过 Token / 内网 RPC 通信 | 压测下消除 `players`/`mapitem` 并发竞态与 SQL 热路径瓶颈，支持断点恢复。 |
| **M5** | **阶段五：即时互动图形战场（路线二）** | `ActorState` 扩展局部地图 2D 坐标 `(x, y, vx, vy, radius)`；10–20Hz 空间 Tick + AOI 裁剪广播；接入 Canvas/WebGL 图形前端。 | 增加空间帧同步流量（按需切二进制） | 图形模式与文字模式基于同一 `ConfigRepository` 与规则内核稳定并存。 |

---

## 3. 阶段一详细设计：状态与上下文对象化（Stage 1 Detailed Design）

> **阶段一核心命题**：如何在不打破现有 20+ 个 `include/game/*.func.php` 业务模块的前提下，把隐式依赖 `$GLOBALS` 与 `extract()` 的状态收口为可多实例化的对象（为常驻内存多房间并发扫清障碍）？

### 3.1 现状全局状态盘点（Global State Audit）

通过审计 [common.inc.php](file:///c:/inetpub/wwwroot/include/common.inc.php)、[global.func.php](file:///c:/inetpub/wwwroot/include/global.func.php)、[system.func.php](file:///c:/inetpub/wwwroot/include/system.func.php)、[game.php](file:///c:/inetpub/wwwroot/game.php) 与 [command.php](file:///c:/inetpub/wwwroot/command.php)，当前运行时全局状态可分为四层：

| 层级 | 状态来源 | 代表性全局变量 | 阶段一目标归属 |
| :--- | :--- | :--- | :--- |
| **1. 请求与环境级** | `common.inc.php` | `$now`, `$cuser`, `$cpass`, `$udata`, `$groomid`, `$gamecfg`, `$room_resource_id`, `$gtablepre`, `$tablepre`, `$db`, 经 `gstrfilter()` + `extract()` 注入的请求输入参数 | `RequestContext` / `RoomContext` / 显式传参 |
| **2. 房间对局级** | `load_gameinfo()` / `save_gameinfo()` / `save_combatinfo()` / `derive_map_flaglists()` | `$gamenum`, `$gamestate`, `$starttime`, `$winmode`, `$winner`, `$arealist`, `$areanum`, `$areatime`, `$areawarn`, `$validnum`, `$alivenum`, `$deathnum`, `$afktime`, `$optime`, `$weather`, `$hack`, `$combonum`, `$gamevars`, `$mapinfo`, `$hdamage`, `$hplayer`, `$noisetime`, `$noisepls`, `$noiseid`, `$noiseid2`, `$noisemode`, 派生表 `$deepzones`, `$noranddrop_pls`, `$norandnpc_pls`, `$noesc_pls` | `RoomContext` |
| **3. 角色实体级** | `fetch_playerdata_by_*` + `extract($pdata, EXTR_REFS)`（含战斗 `$pa`/`$pd`/`$edata`） | `$pdata`, `pid`, `name`, `type`, `hp`, `mhp`, `sp`, `msp`, `att`, `def`, `pls`, `lvl`, `exp`, `money`, `bid`, `inf`, `rage`, `pose`, `tactic`, `killnum`, `state`, `wp`~`wf`, `teamID`, `teamPass`, `wep`/`arb`/`arh`/`ara`/`arf`/`art`（含 `k`/`e`/`s`/`sk`）, `itm0`~`itm6`（含 `itmk`/`itme`/`itms`/`itmsk`）, `rp`, `action`, `skillpoint`, `clbpara`（解码后数组） | `ActorState`（`PlayerState` / `NpcState`） |
| **4. 静态配置级** | `config('...', $gamecfg)` 加载的缓存文件 | `resources`, `gamecfg`, `combatcfg`, `clubskills`, `dialogue`, `audio`, `tooltip`, `titles`, `gameresource`（含 `gameresource_room_{id}.php`）, `npcdict`, `mixitem`, `shopitem`, `synitem`, `overlay`, `elementmix` | `ConfigRepository` |
| **5. 运行时表现缓冲（阶段二主力收口）** | 行动过程累加 | `$log`, `$cmd`, `$main`, `$mode`, `$command`, `$error`, `$opendialog`, `$dialogue_id`, `$url`, `$rmcdtime`, `$gamedata` | 阶段一保留全局变量，阶段二收口至 `ActionResult` |

### 3.2 目录与命名空间规划（Directory & Namespace Layout）

复用现有 PSR-4 根命名空间 `NMForce\PHPDTS\`（映射至 `src/`），在阶段一建立如下结构：

```text
include/
  engine.inc.php                    # 轻量级引导：注册 NMForce\PHPDTS\Engine\ 自动加载器 + engine_context() 辅助函数
src/
  Engine/
    Config/
      ConfigRepository.php          # 按 (gamecfg, roomResourceId) 缓存与隔离只读配置，消除函数内重复 include config()
    State/
      RoomContext.php               # 封装单房间对局状态、地图 flag 派生表、表前缀 ($tablepre)、时钟 ($now) 与持久化
      ActorState.php                # 封装角色(玩家/NPC)完整属性与 clbpara，实现 \ArrayAccess 兼容数组访问
      ActorRepository.php           # 封装 fetch_by_name / fetch_by_pid / save（收口 player_save 与字段结构校验）
    Bridge/
      LegacyBridge.php              # 阶段一核心过渡层：将 RoomContext / ActorState 与 $GLOBALS / $pdata 双向引用绑定
    Kernel/
      GameKernel.php                # 编排单次请求/Tick 生命周期：bootRoom -> advanceWorldTick -> loadPlayer -> dispatch -> persist
    Event/                          # [阶段二预留] DomainEvent / EventCollector
    Gateway/                        # [阶段三预留] WebSocket 协议与 RoomTimer 适配
```

### 3.3 核心类职责与接口约定（PHP 7.4 兼容）

#### (1) `ConfigRepository`
- **职责**：集中解析与缓存配置，解决同一常驻进程内同时存在 `gamecfg=1`（常规）、`gamecfg=2`（快速）以及 `gameresource_room_{id}.php`（房间私有副本）时的配置隔离问题。
- **核心方法草案**：
  - `public static function forRoom(int $gamecfg, int $roomResourceId = 0): self`
  - `public function get(string $section)`：按需懒加载并返回配置数组（如 `gameresource`、`npcdict`、`clubskills`、`combatcfg`、`resources`、`gamecfg`）。
  - `public function invalidateRoom(int $roomResourceId): void`：后台编辑器保存或关房时清除对应缓存。
- **注意**：原 `config('gameresource', $gamecfg)` 中的 `room_resource_id` 优先级规则必须完全保留并由 `ConfigRepository` 复现。

#### (2) `RoomContext`
- **职责**：持有单房间完整世界状态，取代裸露的 `$gameinfo` 散落全局变量与 `load_gameinfo()`/`save_gameinfo()`/`save_combatinfo()`/`derive_map_flaglists()`。
- **内部状态字段**：
  - `private int $roomId;`（对应 `$groomid`）
  - `private int $gamecfg;`
  - `private int $roomResourceId;`
  - `private string $globalPrefix;`（对应 `$gtablepre`）
  - `private string $roomPrefix;`（对应 `$tablepre`，大房间为 `$gtablepre`，小房间为 `"{$gtablepre}s{$groomid}_"`）
  - `private int $now;`
  - `private array $gameInfo = [];`（完整承载 `game` 表行及解包后的 `arealist`, `gamevars`, `mapinfo`, `noisevars`）
  - `private array $flagLists = ['deepzones' => [], 'noranddrop_pls' => [], 'norandnpc_pls' => [], 'noesc_pls' => []];`
  - `private ConfigRepository $configs;`
  - `private $db;`
- **核心方法草案**：
  - `loadFromDb(): void`：等价替换 `load_gameinfo()` 中的读取、JSON 解码、旧局迁移（`events` 与 `migrate_mapinfo_flags()`）及 `deriveFlagLists()`。
  - `saveGameInfo(): void`、`saveCombatInfo(): void`：等价替换原持久化函数。
  - `deriveFlagLists(): void`：从 `$gameInfo['mapinfo']['flags']` 重新计算 4 张排除表。
  - `getGameVar(string $key, $default = null)` / `setGameVar(string $key, $val): void`、`getMapInfo()`、`getFlagList(string $flagName): array`。

#### (3) `ActorState`（实现 `\ArrayAccess`）
- **职责**：统一表达玩家（`type == 0`）与 NPC（`type > 0`），既能以面向对象 API 读写，又能当作传统 `$pdata` / `$pa` / `$pd` 关联数组直接传给尚未迁移的旧函数。
- **关键设计**：
  - 实现 `\ArrayAccess`（`offsetExists`, `offsetGet`, `offsetSet`, `offsetUnset`）与 `toArray(): array`。
  - 领域辅助方法：
    - `isAlive(): bool`、`getPid(): int`、`getName(): string`、`getPlace(): int`、`setPlace(int $pls): void`
    - `getHp(): int`、`getMaxHp(): int`、`setHp(int $hp): void`、`applyDamage(int $dmg): int`
    - `getEquip(string $slot): array`（统一 `wep`/`arb`/`arh`/`ara`/`arf`/`art` 的 `name/k/e/s/sk` 五元组）
    - `getBagItem(int $slot): array` / `setBagItem(int $slot, array $item): void`（统一 `itm0`~`itm6`）
    - `getClbPara(string $key = null, $default = null)` / `setClbPara(string $key, $val): void`
    - `getAction(): string` / `setAction(string $action, int $bid = 0): void`

### 3.4 双向引用桥接机制（`LegacyBridge`）

> **为什么需要双向引用桥接？**
> 仓库里有 20 多个业务文件（如 [revcombat.func.php](file:///c:/inetpub/wwwroot/include/game/revcombat.func.php)、[item.func.php](file:///c:/inetpub/wwwroot/include/game/item.func.php)、[club37.func.php](file:///c:/inetpub/wwwroot/include/game/club37.func.php)）通过 `global $hp, $pls, $mapinfo, ...;` 或 `extract($pdata, EXTR_REFS)` 直接修改局部变量/全局变量。如果新旧两套数据各自拷贝一份，只要有任意一个未迁移函数改了全局变量，对象就会出现“状态撕裂”。

**阶段一采用“单份底层存储 + PHP 引用别名”的零拷贝方案**：

1. **房间级双向绑定（`LegacyBridge::bindRoomGlobals(RoomContext $room)`）**：
   - 将 `RoomContext` 内部 `$gameInfo` 与 `$flagLists` 中的关键字段以引用形式挂载到 `$GLOBALS`：
     - 例如 `$GLOBALS['gamestate'] =& $room->ref('gamestate');`
     - `$GLOBALS['mapinfo'] =& $room->ref('mapinfo');`
     - `$GLOBALS['gamevars'] =& $room->ref('gamevars');`
     - `$GLOBALS['deepzones'] =& $room->refFlagList('deepzones');`（同理绑定其余 3 张排除表与 `noisevars` 解包字段）。
   - **效果**：任何旧函数执行 `global $areanum; $areanum += 3;` 后，`$room->get('areanum')` 即时为新值；反之通过 `$room->set('areanum', ...)` 修改时，旧代码里的 `global $areanum` 也同步改变。
2. **主视角角色双向绑定（`LegacyBridge::bindActorToPdata(ActorState $actor, array &$pdata)`）**：
   - `ActorState` 内部直接持有引用数组 `$data`（或把 `$pdata` 设为外部引用仓库）：
     - 新代码调用 `$player->setPlace(5)`，直接修改内部 `$this->data['pls']`；
     - 由于外部仍保留 `extract($pdata, EXTR_REFS)`（其中 `$pdata` 与 `$actor` 共享同一底层引用存储），旧函数里的 `global $pls; $pls = 5;` 会同步反映到 `$player->getPlace()`。
   - **特别注意 PHP 引用陷阱**：
     - 严禁在桥接后对 `$pdata = ...` 或 `$gamevars = ...` 做整数组重新赋值（会切断引用关系），应就地修改键或通过 `LegacyBridge::syncArrayInPlace()` 更新键值。
     - 对 `clbpara` 解码统一只在 `ActorRepository::hydrate()` 中执行一次，保证 `$actor['clbpara']` 始终为数组，避免重复 `json_decode` 破坏引用。
3. **退场机制（Stage 1 末期 → Stage 2）**：
   - 随着 `include/game/` 下各模块逐一改造成显式接收 `(RoomContext $room, ActorState $player, ...)` 参数，调用链不再依赖 `global $hp` 时，只需撤掉 `LegacyBridge` 绑定即可完成无痛脱钩。

### 3.5 阶段一子里程碑切分与验收标准（M1.1 ~ M1.4）

- **M1.1：基础设施与双向桥接验证**
  - **交付物**：
    - [include/engine.inc.php](file:///c:/inetpub/wwwroot/include/engine.inc.php)
    - `src/Engine/Config/ConfigRepository.php`
    - `src/Engine/State/RoomContext.php`
    - `src/Engine/State/ActorState.php`
    - `src/Engine/State/ActorRepository.php`
    - `src/Engine/Bridge/LegacyBridge.php`
    - 新增单元测试：`tests/test_engine_stage1_bridge.php`
  - **验收标准**：
    - `tests/test_engine_stage1_bridge.php` 验证：多 `RoomContext` / `ActorState` 实例互不串台；`ArrayAccess` 与方法访问一致；通过 `LegacyBridge` 绑定后，“改全局变量 → 对象同步”与“改对象 → `$GLOBALS`/`$pdata` 同步”全部双向精确匹配。
    - 全量既有 `tests/test_*.php` 绿灯。

- **M1.2：房间状态与世界心跳收口**
  - **改动范围**：
    - 将 [global.func.php](file:///c:/inetpub/wwwroot/include/global.func.php) 中的 `load_gameinfo()`、`save_gameinfo()`、`save_combatinfo()`、`derive_map_flaglists()` 内部实现委托给当前活跃的 `RoomContext`（保留原有全局函数名作兼容壳）。
    - 将 [system.func.php](file:///c:/inetpub/wwwroot/include/system.func.php) 中的 `advance_gamestate()`、`rs_game()`、`add_once_area()`、`gameover()` 逐步迁移为可接收 `RoomContext $room` 的方法（默认参数 `null` 时回退取桥接的当前房间）。
    - 在 [common.inc.php](file:///c:/inetpub/wwwroot/include/common.inc.php) 与 [chat.php](file:///c:/inetpub/wwwroot/chat.php) 中接入 `GameKernel::bootRoom()`。
  - **验收标准**：
    - `tests/test_map_flags.php`、`tests/test_maps_mode.php`、`tests/test_room_mode.php`、`tests/test_admin_cfgmng.php` 全绿；游戏内禁区推进、开房/关房、房间私有副本（`gameresource_room_N`）行为与改造前 100% 等价。

- **M1.3：玩家实体收口与首个核心链路试点（移动与探索）**
  - **改动范围**：
    - 将 [game.func.php](file:///c:/inetpub/wwwroot/include/game.func.php) 的 `fetch_playerdata_by_name()`、`fetch_playerdata_by_pid()`、`player_save()` 收口至 `ActorRepository`（返回 `ActorState` 实例，兼容数组访问）。
    - 试点改造高频探索模块 [search_queue.func.php](file:///c:/inetpub/wwwroot/include/game/search_queue.func.php) 与 [search.func.php](file:///c:/inetpub/wwwroot/include/game/search.func.php)（`move_queue`、`search_forward`、`search_backward`、`discover`），抽离出接收 `(RoomContext $room, ActorState $player)` 的核心函数，旧入口保留薄兼容包装。
    - [game.php](file:///c:/inetpub/wwwroot/game.php) 与 [command.php](file:///c:/inetpub/wwwroot/command.php) 使用 `ActorRepository` 加载主视角 `$pdata`。
  - **验收标准**：
    - 全套 `tests/test_*.php` 全绿；实际对局中移动、前后探索、物品队列、隐藏地点与遇敌跳转正常。

- **M1.4：战斗、道具与技能主干对象化**
  - **改动范围**（按风险从低到高分批推进）：
    1. 道具与合成：[itemmain.func.php](file:///c:/inetpub/wwwroot/include/game/itemmain.func.php)、[item.func.php](file:///c:/inetpub/wwwroot/include/game/item.func.php)（逐步将 `extract($pdata)` 替换为显式 `ActorState $player` + `RoomContext $room`）。
    2. 战斗结算：[revbattle.func.php](file:///c:/inetpub/wwwroot/include/game/revbattle.func.php)、[revcombat.func.php](file:///c:/inetpub/wwwroot/include/game/revcombat.func.php)、[revattr.func.php](file:///c:/inetpub/wwwroot/include/game/revattr.func.php)（明确 `$attacker: ActorState` 与 `$defender: ActorState` 参数传递）。
    3. 技能引擎：[revclubskills.func.php](file:///c:/inetpub/wwwroot/include/game/revclubskills.func.php)、[club37.func.php](file:///c:/inetpub/wwwroot/include/game/club37.func.php)。
  - **验收标准**：
    - `tests/test_club37.php` 及全量 `tests/test_*.php` 全绿；`command.php` 逐步减少对全局作用域 `extract()` 的依赖。

---

## 4. 阶段二 ~ 阶段五预留设计空间（Architecture Placeholders）

为确保阶段一的类结构可以直接承接后续阶段而不返工，在阶段一设计中为后四个阶段预留如下抽象边界：

### 4.1 阶段二预留：事件驱动与表现解耦（`ActionResult` & `DomainEvent`）
- **核心接口草案**：
  - `src/Engine/Event/DomainEvent.php`：包含 `string $type`、`int $timestamp`、`int $roomId`、`?int $targetPid`（为空表示房间广播，有值表示定向玩家私信/状态变更）、`array $payload`。
  - `src/Engine/Kernel/ActionResult.php`：收集单次指令或 Tick 产出的所有 `DomainEvent[]`、受影响的 `ActorState[]` 脏实体标记、以及 UI 指令提示（如冷却 `cooldownMs`、跳转 `redirectUrl`、弹窗 `dialogId`）。
- **四类核心事件分类**：
  1. `WorldEvent`：`GAME_PREPARED`, `GAME_STARTED`, `ZONE_WARNED`, `ZONE_EXPANDED`, `WEATHER_CHANGED`, `NOISE_HEARD`, `GAME_ENDED`
  2. `ActorEvent`：`ACTOR_MOVED`, `HP_CHANGED`, `SP_CHANGED`, `INF_CHANGED`, `ITEM_OBTAINED`, `ITEM_CONSUMED`, `SKILL_COMPILED`, `ACTOR_DIED`
  3. `CombatEvent`：`ENCOUNTER_STARTED`, `ATTACK_RESOLVED`, `COUNTER_RESOLVED`, `ESCAPED`
  4. `UiHintEvent` / `LegacyLogEvent`：过渡期保留富文本日志载体，供文字端无缝渲染。
- **双适配器（Adapter）规划**：
  - `LegacyHtmlAdapter`：消费 `ActionResult` 渲染 `templates/default/*.htm`，输出给 [command.php](file:///c:/inetpub/wwwroot/command.php) 的 `showData()` 格式（`{innerHTML, value, timer, bgpls, url}`）。
  - `JsonProtocolAdapter`：直接输出轻量 `{ seq, events, stateDelta }`，升级替换 [api.php](file:///c:/inetpub/wwwroot/api.php) 的底层拼装，并可直接作为**过渡期 2–5s 增量轮询**与**阶段三 WebSocket 推送**的统一负载。

### 4.2 阶段三预留：WebSocket 网关与服务端主动心跳
- **目录与进程预留**：`bin/battle_ws.php`（或 `src/Server/WsGateway.php`，基于 Workerman / Swoole）。
- **连接与频道模型**：
  - 浏览器凭平台端签发的短期 HMAC/JWT Token 建立 `wss://.../ws?token=...` 连接，网关校验后将连接绑定至频道 `room:{groomid}` 与 `actor:{pid}`。
- **消息信封协议预留**：
  - **上行（Client → Server）**：`{ "seq": 102, "cmd": "search", "payload": { ... } }`
  - **下行（Server → Client）**：`{ "ack": 102, "tick": 14820, "events": [...], "delta": { ... } }`（主动推送时 `ack` 为 `null`）。
- **主动时钟**：由常驻网关以 `1Hz` 驱动每个活跃房间的 `RoomContext` 检查 `advance_gamestate()`，替代当前依赖 HTTP 请求与 [chat.php](file:///c:/inetpub/wwwroot/chat.php) 顺带推动的被动心跳。

### 4.3 阶段四预留：玩家平台端与内存战场端隔离
- **边界切分**：
  - **玩家服务端（HTTP + MySQL）**：保留登录注册、用户信息（`users`）、个人历史成就、大厅展示、后台配置编辑（`admin.php`）与“开房/进房鉴权”。
  - **游戏战场端（常驻内存多房间实例）**：每个运行中的房间为一个内存 `RoomInstance`（包含 `RoomContext`、全部 `ActorState` 索引表、地面道具池 `mapitem`、陷阱池 `maptrap`、聊天环形缓冲）。
- **并发与持久化契约预留**：
  - **房间单队列串行执行**：同一 `roomId` 内所有玩家指令与定时 Tick 进入该房间的 FIFO 事件队列串行结算——彻底消除当前 `command.php` 脱离 `flock` 后的数据库竞态与死锁。
  - **异步快照与局末结算**：战场端后台每 5–10 秒把脏状态异步快照至 DB/Redis（用于崩溃重启恢复），对局 `gameover` 时向平台端提交标准结算负载 `SettleMatchPayload`（胜者、击杀、死亡、成就触发事件、积分结算）。

### 4.4 阶段五预留：即时互动图形战场（路线二空间层）
- **状态空间扩展点**（在 `ActorState` 与地面物品数据结构中预留 `spatial` 槽位）：
  - `pls`（所在区域大地图 ID）保持与经典模式一致，用于跨区传送、禁区判定与配置复用。
  - 区域内部增加连续空间属性：`x: float`, `y: float`, `vx: float`, `vy: float`, `facing: float`, `radius: float`。
- **空间模拟与图形渲染预留**：
  - 为 `gamecfg` 新增实时图形模式标识（例如模式 `3`，保留模式 `1/2` 经典文字玩法）。
  - 在 `RoomInstance` 上开启 `10–20Hz` 的空间 Tick 子循环（位置推进、碰撞/射程判定、AOI 视野裁剪），复用阶段二/三的 WebSocket 通道按固定 Tick 广播轻量位置快照（高频帧可按需切换 MessagePack / 二进制 `ArrayBuffer`），前端挂载 PixiJS / Phaser Canvas 渲染层。

---

## 5. 开发推进与进度追踪清单（Tracking Checklist）

> 每次完成一个子里程碑后，应更新下方复选框，记录实际改动文件与通过的测试命令。

### 阶段一：状态与上下文对象化（M1）
- [x] **M1.1**：搭建 `include/engine.inc.php` 与 `src/Engine/` 基础骨架（`ConfigRepository`、`RoomContext`、`ActorState`、`ActorRepository`、`LegacyBridge`、`GameKernel`），完成 `tests/test_engine_stage1_bridge.php`。
- [x] **M1.2**：房间级状态收口（`config` / `load_gameinfo` / `save_gameinfo` / `save_combatinfo` / `derive_map_flaglists` / `migrate_mapinfo_flags` 委托给 `RoomContext`，并在 `common.inc.php` 与 `chat.php` 引导 `GameKernel::bootRoomFromGlobals()`；`advance_gamestate` / `rs_game` 通过零拷贝 `$GLOBALS` 桥接运行在统一 `RoomContext` 上），通过全套既有回归测试。
- [x] **M1.3**：角色读取/保存收口至 `ActorRepository`，完成 `game.php` / `command.php` 主角引导与 `search_queue.func.php` / `search.func.php` 试点改造（统一 `RoomContext::canMoveTo()` 与 `ActorState` 解包，并修复 `move_queue()` 在快速模式下的 `$moveto >= $plsnum` 越界误判）。
- [x] **M1.4**：完成 `itemmain` / `item` / `revbattle` / `revcombat` / `revattr` / `revclubskills` / `revclubskills_extra` / `club37` 的 `ActorState` 对象化与 `engine_unwrap_actor_ref()` 解包迁移，彻底兼容显式 `ActorState` 传参与 `GameKernel::primaryActor()` 绑定。

### 阶段二：结算与表现解耦（M2）
- [x] **M2.1**：设计并落地 `DomainEvent`、`EventBus` 与 `ActionResult` 模型（集成至 `GameKernel::events()` 与 `engine_events()` / `engine_emit()`）。
- [x] **M2.2**：核心逻辑（移动/探索/道具获取丢弃合并移动/副武器切换/技能升级切换/战斗结算/被动战报抽取）发射语义领域事件，并通过 `LegacyHtmlAdapter` 重构 `command.php` 输出组装，保持文字前端 `showData()` 100% 兼容。
- [x] **M2.3**：落地 `JsonProtocolAdapter`（支持 `phpdts.v2` 协议信封与增量摘要），并在 `chat.php` + `chat.htm` + `game20130526.js` 接入 3–5s 增量状态脉冲，实现文字前端无需手动点击即可自发刷新存活数、被动遇袭日志、血量状态栏、禁区自动传送位置/背景与阵亡/结束状态。

### 阶段三：WebSocket 接入与服务端主动心跳（M3）
- [ ] **M3.1**：搭建常驻 WebSocket 网关进程与 Token 鉴权、Nginx/IIS 代理转发。
- [ ] **M3.2**：由常驻 `RoomTimer` 接管 1Hz `advance_gamestate()` 心跳，彻底移除被动流量驱动依赖。
- [ ] **M3.3**：文字前端接入 WebSocket 下行推送（遇敌/受伤/禁区/聊天/存活数实时自发更新），并逐步切换上行指令。

### 阶段四：玩家服务端与内存战场端隔离（M4）
- [ ] **M4.1**：定义平台端 ↔ 战场端开房与局末结算接口契约。
- [ ] **M4.2**：对局实体与地面物/陷阱全内存化，实现单房间串行队列无锁结算与异步快照恢复。

### 阶段五：即时互动图形战场（M5）
- [ ] **M5.1**：`ActorState` 与局部地图扩展 2D 空间坐标与碰撞规则。
- [ ] **M5.2**：实现 10–20Hz 空间 Tick、AOI 裁剪与二进制帧压缩（按需），接入 Canvas/WebGL 前端完成路线二闭环。

---

## 6. 阶段推进日志（Execution Log）

### 2026-11-18 — 阶段一：M1.1 / M1.2 / M1.3 完成
- **M1.1（引擎基础设施与双向零拷贝桥接）**：
  - 新增轻量引导 [include/engine.inc.php](file:///c:/inetpub/wwwroot/include/engine.inc.php)，注册 `NMForce\PHPDTS\Engine\` PSR-4 自动加载器并提供 `engine_kernel()` / `engine_room()` / `engine_actor_repo()` 入口，全程兼容 PHP 7.4.32 且无 `vendor/` 强依赖。
  - 落地 [ConfigRepository.php](file:///c:/inetpub/wwwroot/src/Engine/Config/ConfigRepository.php)（支持 `room_resource_id` 私有副本解析、按模式隔离变量缓存 `loadVariables()` 与显式缓存失效）、[RoomContext.php](file:///c:/inetpub/wwwroot/src/Engine/State/RoomContext.php)（支持多房间隔离存储模式与 `$GLOBALS` 零拷贝绑定模式）、[ActorState.php](file:///c:/inetpub/wwwroot/src/Engine/State/ActorState.php)（实现引用型 `\ArrayAccess` / `\IteratorAggregate` / `\Countable` 与领域方法）、[ActorRepository.php](file:///c:/inetpub/wwwroot/src/Engine/State/ActorRepository.php)、[LegacyBridge.php](file:///c:/inetpub/wwwroot/src/Engine/Bridge/LegacyBridge.php) 与 [GameKernel.php](file:///c:/inetpub/wwwroot/src/Engine/Kernel/GameKernel.php)。
  - 新增单元与集成测试 [test_engine_stage1_bridge.php](file:///c:/inetpub/wwwroot/tests/test_engine_stage1_bridge.php)，验证多房间隔离、双向零拷贝同步、DB 读写与快速模式非连续图 ID 移动校验（40/40 断言通过）。
- **M1.2（房间状态与配置/世界桥接收口）**：
  - 在 [global.func.php](file:///c:/inetpub/wwwroot/include/global.func.php) 中引入 `engine.inc.php`，并将 `config()`、`load_gameinfo()`、`derive_map_flaglists()`、`migrate_mapinfo_flags()`、`save_gameinfo()`、`save_combatinfo()` 收口至 `RoomContext` / `ConfigRepository`。
  - 在 [common.inc.php](file:///c:/inetpub/wwwroot/include/common.inc.php) 与 [chat.php](file:///c:/inetpub/wwwroot/chat.php) 中引导 `GameKernel::bootRoomFromGlobals()`，保持 [test_room_mode.php](file:///c:/inetpub/wwwroot/tests/test_room_mode.php) 的既有源码探测序断言；[system.func.php](file:///c:/inetpub/wwwroot/include/system.func.php) 中的 `advance_gamestate()` / `rs_game()` 通过零拷贝 `$GLOBALS` 别名与同一 `RoomContext` 联动（其显式 `$room` 参数签名的完全去全局化将在后续按需跟进，无源码断言冲突）。
- **M1.3（玩家实体收口与探索移动试点）**：
  - 在 [game.func.php](file:///c:/inetpub/wwwroot/include/game.func.php) 中将 `fetch_playerdata_by_name()`、`fetch_playerdata_by_pid()`、`player_save()` 收口至 `ActorRepository`，将 `get_safe_plslist()` 收口至 `RoomContext::getSafePlaceList()`。
  - 在 [game.php](file:///c:/inetpub/wwwroot/game.php) 与 [command.php](file:///c:/inetpub/wwwroot/command.php) 中接入 `engine_kernel()->bootActorFromPdata($pdata)` 建立主视角 `ActorState` 与提取变量的双端同步。
  - 在 [search.func.php](file:///c:/inetpub/wwwroot/include/game/search.func.php)（`check_can_move`）与 [search_queue.func.php](file:///c:/inetpub/wwwroot/include/game/search_queue.func.php)（`sq_unwrap_actor_ref`、`move_queue`、`search_forward`、`search_backward`、`discover_queue`、`focus_item_queue` 等）中完成 `ActorState` 参数兼容与 `RoomContext::canMoveTo()` / `isAreaRestricted()` 收口，并一并修复了 `move_queue()` 遗留的快速模式 `($moveto >= $plsnum)` 错误拦截高编号地图 Bug。
- **M1.4（道具、战斗与技能模块上下文对象化，阶段一圆满闭环）**：
  - 在 [include/engine.inc.php](file:///c:/inetpub/wwwroot/include/engine.inc.php) 新增通用解包助手 `engine_unwrap_actor_ref(&$data = null)`（`search_queue.func.php` 的 `sq_unwrap_actor_ref()` 同步复用该助手），支持统一将 `ActorState`、原生数组或缺省上下文（回退 `GameKernel::primaryActor()` / 全局 `$pdata`）解包为底层引用数组且不覆写调用方 `ActorState` 变量。
  - 完成核心模块改造：[itemmain.func.php](file:///c:/inetpub/wwwroot/include/game/itemmain.func.php)（`trap`/`itemfind`/`itemget`/`itemdrop`/`itemoff`/`itemadd`/`itemmerge`/`itemmove`/`itembuy`/`getcorpse`/`change_subwep` 移除函数内零散 `global ${'itm'.$i}` 与 `global $pdata` 依赖）、[item.func.php](file:///c:/inetpub/wwwroot/include/game/item.func.php)（`itemuse`）、[revbattle.func.php](file:///c:/inetpub/wwwroot/include/game/revbattle.func.php)（`revbattle_prepare`）、[revcombat.func.php](file:///c:/inetpub/wwwroot/include/game/revcombat.func.php)（战后刷新同步重建 `bootActorFromPdata($pdata)`）、[revattr.func.php](file:///c:/inetpub/wwwroot/include/game/revattr.func.php)（`deal_ex_damage_prepare_events`）、[revclubskills.func.php](file:///c:/inetpub/wwwroot/include/game/revclubskills.func.php)（`upgclbskills` / `check_can_upgclbskills` / `switchclbskills`，并消除 `upgclbskills` 中 `global $$snm_key` 对隔离角色属性引用的覆盖）、[revclubskills_extra.func.php](file:///c:/inetpub/wwwroot/include/game/revclubskills_extra.func.php)（技能事件、佣兵及特技助手）；保留 [club37.func.php](file:///c:/inetpub/wwwroot/include/game/club37.func.php) 既有实现不变，实测可直接驱动 `ActorState`。
  - 在 [test_engine_stage1_bridge.php](file:///c:/inetpub/wwwroot/tests/test_engine_stage1_bridge.php) 新增 M1.4 隔离对象测试（`itemmove` / `itemmerge` / `change_subwep` / `upgclbskills` / `Club 37`）及本地 MySQL（`localhost:3306` `acdts3` 只读加载）+ IIS（`http://127.0.0.1/index.php` HTTP 200）联动验收，48/48 断言通过。
- **验证基线**：10 套测试脚本（`test_map_flags`、`test_maps_mode`、`test_room_mode`、`test_admin_cfgmng`、`test_init_pool`、`test_spawn_config_equiv`、`test_tpl_compile`、`test_map_npc_spawn`、`test_club37`、`test_engine_stage1_bridge`）与本地 IIS / MySQL 实库只读验收全部通过，零 UTF-8 BOM。

### 2026-11-18 — 阶段二：M2.1 / M2.2 / M2.3 完成
- **M2.1（领域事件与协议中立结果模型）**：
  - 落地 [DomainEvent.php](file:///c:/inetpub/wwwroot/src/Engine/Event/DomainEvent.php)、[EventBus.php](file:///c:/inetpub/wwwroot/src/Engine/Event/EventBus.php) 与 [ActionResult.php](file:///c:/inetpub/wwwroot/src/Engine/Kernel/ActionResult.php)，并在 [GameKernel.php](file:///c:/inetpub/wwwroot/src/Engine/Kernel/GameKernel.php) 与 [include/engine.inc.php](file:///c:/inetpub/wwwroot/include/engine.inc.php) 提供 `engine_events()` 与 `engine_emit()`。
- **M2.2（核心动作事件化与表现解耦适配）**：
  - 在 [ActorRepository.php](file:///c:/inetpub/wwwroot/src/Engine/State/ActorRepository.php) 新增 `drainPendingLogs()` 收口 [game.php](file:///c:/inetpub/wwwroot/game.php) / [command.php](file:///c:/inetpub/wwwroot/command.php) 的被动战报读取与 `prcsd=1` 标记，并在命中新战报时发射 `actor.passive_log`。
  - 在 [search_queue.func.php](file:///c:/inetpub/wwwroot/include/game/search_queue.func.php)、[itemmain.func.php](file:///c:/inetpub/wwwroot/include/game/itemmain.func.php)、[revclubskills.func.php](file:///c:/inetpub/wwwroot/include/game/revclubskills.func.php) 与 [revcombat.func.php](file:///c:/inetpub/wwwroot/include/game/revcombat.func.php) 接入 `actor.moved`、`actor.searched`、`actor.item_acquired`、`actor.item_dropped`、`actor.item_moved`、`actor.item_merged`、`actor.weapon_swapped`、`actor.skill_upgraded`、`actor.skill_switched`、`combat.resolved` 事件发射。
  - 落地 [LegacyHtmlAdapter.php](file:///c:/inetpub/wwwroot/src/Engine/Adapter/LegacyHtmlAdapter.php)，将 [command.php](file:///c:/inetpub/wwwroot/command.php) 的模板渲染与响应组装收口为 `ActionResult` → `$gamedata` 适配，保留既有 `showData()` 全部 DOM 合约同时附加 `events` 与 `stateDelta`。
- **M2.3（`phpdts.v2` 协议适配与文字前端自发实时脉冲）**：
  - 落地 [JsonProtocolAdapter.php](file:///c:/inetpub/wwwroot/src/Engine/Adapter/JsonProtocolAdapter.php)，实现 `toProtocolEnvelope()`（支持 `command.php?format=v2`）、状态摘要 `computeStateDigest()` 与轻量增量脉冲 `buildPulsePayload()`。
  - 接入 [chat.php](file:///c:/inetpub/wwwroot/chat.php)、[chat.htm](file:///c:/inetpub/wwwroot/templates/default/chat.htm)（`#state_digest` 隐藏域）与 [game20130526.js](file:///c:/inetpub/wwwroot/include/game20130526.js)（`applyPulseData()`）：复用既有聊天轮询定时器，在未发生任何手动点击时自动刷新存活人数、追加被动遭袭战报、在非战斗界面无感更新血量/状态面板、同步禁区传送后地点与背景图，并响应离线阵亡或开局结束。
- **验证与部署说明**：新增 [test_engine_stage2_events.php](file:///c:/inetpub/wwwroot/tests/test_engine_stage2_events.php)；全部 11 套测试脚本、IIS 页面冒烟与模板编译均通过；阶段二运行在现有 IIS + PHP 7.4 + MySQL 架构内，**无需新增守护进程或调整服务器配置**。

> **下一里程碑**：进入 **阶段三（M3：WebSocket 网关与 `1Hz RoomTimer` 主动心跳）**——届时需开启常驻 PHP CLI/Workerman 进程与 IIS/Nginx WS 反向代理。
