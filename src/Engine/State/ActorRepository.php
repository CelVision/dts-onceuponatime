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

    public function __construct(RoomContext $room)
    {
        $this->room = $room;
    }

    /**
     * Wrap an associative player row inside an ActorState bound by reference.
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
     * Persist an ActorState or associative player array back to `{$tablepre}players`.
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

        $pid = $data['pid'];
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

        $dbConn->array_update("{$tablepre}players", $ndata, "pid='$pid'");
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
