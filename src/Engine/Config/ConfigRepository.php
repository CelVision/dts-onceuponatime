<?php

declare(strict_types=1);

namespace NMForce\PHPDTS\Engine\Config;

/**
 * Resolves and isolates static game cache files per (gamecfg, roomResourceId).
 *
 * Preserves legacy `config()` fallback rules:
 * 1. When `$file === 'gameresource'` and `$roomResourceId > 0` and not forced,
 *    prefer `gamedata/cache/gameresource_room_{roomResourceId}.php`.
 * 2. Otherwise check `gamedata/cache/{file}_{cfg}.php` and fall back to `{file}_1.php`.
 */
class ConfigRepository
{
    private int $gamecfg;
    private int $roomResourceId;
    private string $gameRoot;

    /** @var array<string, array<string, mixed>> */
    private array $loadedVarsCache = [];

    public function __construct(int $gamecfg = 1, int $roomResourceId = 0, string $gameRoot = '')
    {
        $this->gamecfg = $gamecfg > 0 ? $gamecfg : 1;
        $this->roomResourceId = $roomResourceId > 0 ? $roomResourceId : 0;
        if ($gameRoot === '') {
            $this->gameRoot = defined('GAME_ROOT') ? GAME_ROOT : (dirname(__DIR__, 3) . '/');
        } else {
            $this->gameRoot = $gameRoot;
        }
    }

    public function getGameCfg(): int
    {
        return $this->gamecfg;
    }

    public function setGameCfg(int $cfg): void
    {
        $this->gamecfg = $cfg > 0 ? $cfg : 1;
    }

    public function getRoomResourceId(): int
    {
        return $this->roomResourceId;
    }

    public function setRoomResourceId(int $rid): void
    {
        $this->roomResourceId = $rid > 0 ? $rid : 0;
    }

    /**
     * Resolve the filesystem path for a cache configuration file.
     *
     * @param string     $file  Config section name (e.g. 'gameresource', 'gamecfg', 'resources')
     * @param int|string|null $cfg Mode ID or special suffix (e.g. 'room_123'); null defaults to room gamecfg
     * @param bool       $force When true, bypass room-specific gameresource override
     */
    public function resolvePath(string $file = '', $cfg = null, bool $force = false): string
    {
        $cfgKey = ($cfg === null || $cfg === '') ? $this->gamecfg : $cfg;

        if (!$force && $file === 'gameresource' && !is_string($cfgKey) && $this->roomResourceId > 0) {
            $roomFile = $this->gameRoot . "./gamedata/cache/{$file}_room_{$this->roomResourceId}.php";
            if (file_exists($roomFile)) {
                return $roomFile;
            }
        }

        $target = $this->gameRoot . "./gamedata/cache/{$file}_{$cfgKey}.php";
        if (file_exists($target)) {
            return $target;
        }

        return $this->gameRoot . "./gamedata/cache/{$file}_1.php";
    }

    /**
     * Load all variables defined by a cache config file in an isolated scope and cache per path.
     *
     * @param string          $file
     * @param int|string|null $cfg
     * @param bool            $force
     * @return array<string, mixed>
     */
    public function loadVariables(string $file, $cfg = null, bool $force = false): array
    {
        $path = $this->resolvePath($file, $cfg, $force);
        if (isset($this->loadedVarsCache[$path])) {
            return $this->loadedVarsCache[$path];
        }

        $loader = static function (string $__configPath): array {
            include $__configPath;
            $vars = get_defined_vars();
            unset($vars['__configPath']);
            return $vars;
        };

        $this->loadedVarsCache[$path] = $loader($path);
        return $this->loadedVarsCache[$path];
    }

    /**
     * Clear cached config variable arrays (all entries, or those matching a room resource ID).
     */
    public function invalidateCache(?int $roomResourceId = null): void
    {
        if ($roomResourceId === null) {
            $this->loadedVarsCache = [];
            return;
        }

        $needle = "_room_{$roomResourceId}.php";
        foreach (array_keys($this->loadedVarsCache) as $path) {
            if (strpos($path, $needle) !== false) {
                unset($this->loadedVarsCache[$path]);
            }
        }
    }
}
