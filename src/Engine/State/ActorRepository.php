<?php

declare(strict_types=1);

namespace NMForce\PHPDTS\Engine\State;

use NMForce\PHPDTS\Engine\Kernel\GameKernel;

/**
 * Repository for loading, hydrating, and persisting player and NPC records within a RoomContext.
 */
class ActorRepository
{
    private RoomContext $room;

    /** @var array<string, array<string, string>> Canonical baseline snapshots keyed by `tablepre:pid` */
    private array $baselineSnapshots = [];

    /** @var int Number of columns written in the most recent `save()` call (for telemetry/tests) */
    private int $lastSavedColumnCount = 0;

    public function __construct(RoomContext $room)
    {
        $this->room = $room;
    }

    /**
     * Wrap an associative player row inside an ActorState bound by reference.
     * Note: wrapping in-memory arrays must NOT overwrite persisted DB baselines;
     * baselines are captured strictly at DB fetch/save boundaries (`fetchRow*` / `save`).
     */
    public function hydrate(array &$row): ActorState
    {
        return new ActorState($row);
    }

    /**
     * Fetch a raw hydrated row by actor name & type (returns null when not found).
     *
     * @param object|null $db
     * @return array<string, mixed>|null
     */
    public function fetchRowByName(string $name, int $type = 0, $db = null): ?array
    {
        $dbConn = $db !== null ? $db : ($this->room->get('db') ?? ($GLOBALS['db'] ?? null));
        $tablepre = $this->room->getTablePrefix();
        $result = $dbConn->query("SELECT * FROM {$tablepre}players WHERE name = '$name' AND type = {$type}");
        if (!$dbConn->num_rows($result)) {
            return null;
        }
        $data = $dbConn->fetch_array($result);
        if (function_exists('check_player_misc_states')) {
            \check_player_misc_states($data);
        }
        if (isset($data['pid']) && (int)$data['pid'] > 0) {
            $this->recordBaselineSnapshot((int)$data['pid'], $data, $tablepre);
        }
        return $data;
    }

    public function fetchByName(string $name, int $type = 0, $db = null): ?ActorState
    {
        $row = $this->fetchRowByName($name, $type, $db);
        if ($row === null) {
            return null;
        }
        return new ActorState($row);
    }

    /**
     * Fetch a raw hydrated row by pid (returns null when not found).
     *
     * @param object|null $db
     * @return array<string, mixed>|null
     */
    public function fetchRowByPid(int $pid, $db = null): ?array
    {
        $dbConn = $db !== null ? $db : ($this->room->get('db') ?? ($GLOBALS['db'] ?? null));
        $tablepre = $this->room->getTablePrefix();
        $result = $dbConn->query("SELECT * FROM {$tablepre}players WHERE pid = '$pid'");
        if (!$dbConn->num_rows($result)) {
            return null;
        }
        $data = $dbConn->fetch_array($result);
        if (function_exists('check_player_misc_states')) {
            \check_player_misc_states($data);
        }
        if (isset($data['pid']) && (int)$data['pid'] > 0) {
            $this->recordBaselineSnapshot((int)$data['pid'], $data, $tablepre);
        }
        return $data;
    }

    public function fetchByPid(int $pid, $db = null): ?ActorState
    {
        $row = $this->fetchRowByPid($pid, $db);
        if ($row === null) {
            return null;
        }
        return new ActorState($row);
    }

    /**
     * Persist an ActorState or associative player array back to `{$tablepre}players` using Column-Level Dirty Diff.
     *
     * @param ActorState|array<string, mixed> $actorOrArray
     * @param object|null                     $db
     */
    public function save($actorOrArray, $db = null): void
    {
        if ($actorOrArray instanceof ActorState) {
            $data = &$actorOrArray->rawRef();
        } elseif (is_array($actorOrArray)) {
            $data = &$actorOrArray;
        } else {
            return;
        }

        if (!isset($data['pid'])) {
            return;
        }

        $pid = (int)$data['pid'];
        $dbConn = $db !== null ? $db : ($this->room->get('db') ?? ($GLOBALS['db'] ?? null));
        $tablepre = $this->room->getTablePrefix();

        $achFile = (defined('GAME_ROOT') ? GAME_ROOT : dirname(__DIR__, 3) . '/') . './include/game/achievement.func.php';
        if (file_exists($achFile)) {
            include_once $achFile;
            if (function_exists('check_misc_achievement_rev')) {
                \check_misc_achievement_rev($data);
            }
        }

        if (function_exists('player_format_with_db_structure')) {
            $ndata = \player_format_with_db_structure($data);
        } else {
            $ndata = $data;
        }

        $canonicalCurrent = $this->canonicalizeForDiff($data, $ndata);
        $snapKey = $tablepre . ':' . $pid;
        if (isset($this->baselineSnapshots[$snapKey])) {
            $baseline = $this->baselineSnapshots[$snapKey];
            $updatePayload = [];
            foreach ($ndata as $col => $formattedVal) {
                if ($col === 'pid') {
                    continue;
                }
                $curCanon = $canonicalCurrent[$col] ?? '';
                if (!array_key_exists($col, $baseline) || $curCanon !== $baseline[$col]) {
                    $updatePayload[$col] = $formattedVal;
                }
            }
            if (empty($updatePayload)) {
                $this->lastSavedColumnCount = 0;
                return;
            }
            $this->lastSavedColumnCount = count($updatePayload);
            $dbConn->array_update("{$tablepre}players", $updatePayload, "pid='$pid'");
        } else {
            $this->lastSavedColumnCount = count($ndata);
            $dbConn->array_update("{$tablepre}players", $ndata, "pid='$pid'");
        }

        $this->baselineSnapshots[$snapKey] = $canonicalCurrent;
    }

    public function getLastSavedColumnCount(): int
    {
        return $this->lastSavedColumnCount;
    }

    public function invalidateSnapshot(?int $pid = null): void
    {
        if ($pid === null) {
            $this->baselineSnapshots = [];
            return;
        }
        $tablepre = $this->room->getTablePrefix();
        unset($this->baselineSnapshots[$tablepre . ':' . $pid]);
    }

    private function recordBaselineSnapshot(int $pid, array $rawRow, ?string $tablepre = null): void
    {
        $prefix = $tablepre !== null ? $tablepre : $this->room->getTablePrefix();
        $this->baselineSnapshots[$prefix . ':' . $pid] = $this->canonicalizeForDiff($rawRow, $rawRow);
    }

    /**
     * Build an unslashed canonical string map across keys in `$ndata` + `$rawRow` for deterministic diffing.
     *
     * @return array<string, string>
     */
    private function canonicalizeForDiff(array $rawRow, array $formattedRow): array
    {
        $canon = [];
        foreach ($formattedRow as $k => $v) {
            if (array_key_exists($k, $rawRow) && is_array($rawRow[$k])) {
                $canon[(string)$k] = (string)json_encode($rawRow[$k], JSON_UNESCAPED_UNICODE);
            } elseif (is_array($v)) {
                $canon[(string)$k] = (string)json_encode($v, JSON_UNESCAPED_UNICODE);
            } elseif (is_bool($v)) {
                $canon[(string)$k] = $v ? '1' : '0';
            } elseif (is_null($v)) {
                $canon[(string)$k] = '';
            } else {
                $canon[(string)$k] = (string)$v;
            }
        }
        return $canon;
    }

    /**
     * Fetch, format, and mark processed all pending passive logs (`{$tablepre}log` where `prcsd = 0`) for `$pid`.
     *
     * @param int         $pid
     * @param object|null $db
     * @return array{html: string, entries: array<int, array<string, mixed>>}
     */
    public function drainPendingLogs(int $pid, $db = null): array
    {
        if ($pid <= 0) {
            return ['html' => '', 'entries' => []];
        }

        $dbConn = $db !== null ? $db : ($this->room->get('db') ?? ($GLOBALS['db'] ?? null));
        if ($dbConn === null) {
            return ['html' => '', 'entries' => []];
        }

        $tablepre = $this->room->getTablePrefix();
        $result = $dbConn->query("SELECT lid,time,log,type FROM {$tablepre}log WHERE toid = '$pid' AND prcsd = 0 ORDER BY time,lid");
        $html = '';
        $entries = [];
        $lids = [];

        while ($row = $dbConn->fetch_array($result)) {
            $lid = (int)$row['lid'];
            $time = (int)$row['time'];
            $logMsg = (string)$row['log'];
            $formatted = date('H:i:s', $time) . '，' . $logMsg . '<br />';
            $html .= $formatted;
            $lids[] = $lid;
            $entries[] = [
                'lid' => $lid,
                'time' => $time,
                'type' => isset($row['type']) ? (string)$row['type'] : '',
                'log' => $logMsg,
                'formatted' => $formatted,
            ];
        }

        if (!empty($lids)) {
            $idList = '(' . implode(',', $lids) . ')';
            $dbConn->query("UPDATE {$tablepre}log SET prcsd=1 WHERE toid = '$pid' AND lid IN {$idList}");
            GameKernel::instance()->events()->emitEvent(
                'actor.passive_log',
                'actor',
                [
                    'count' => count($entries),
                    'lids' => $lids,
                    'html' => $html,
                ],
                $pid,
                $this->room->getRoomId()
            );
        }

        return [
            'html' => $html,
            'entries' => $entries,
        ];
    }
}
