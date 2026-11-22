<?php

if (!defined('IN_GAME')) {
    exit('Access Denied');
}

if (!defined('PHPDTS_ENGINE_LOADED')) {
    define('PHPDTS_ENGINE_LOADED', true);

    spl_autoload_register(function ($class) {
        $prefix = 'NMForce\\PHPDTS\\Engine\\';
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) {
            return;
        }
        $relative = substr($class, $len);
        $baseDir = (defined('GAME_ROOT') ? GAME_ROOT : dirname(__DIR__) . '/') . 'src/Engine/';
        $file = $baseDir . str_replace('\\', '/', $relative) . '.php';
        if (file_exists($file)) {
            require $file;
        }
    });
}

/**
 * Return the singleton GameKernel managing the active request/room context.
 *
 * @return \NMForce\PHPDTS\Engine\Kernel\GameKernel
 */
function engine_kernel()
{
    return \NMForce\PHPDTS\Engine\Kernel\GameKernel::instance();
}

/**
 * Return the active RoomContext (lazily bridged to $GLOBALS if not booted explicitly).
 *
 * @return \NMForce\PHPDTS\Engine\State\RoomContext
 */
function engine_room()
{
    return \NMForce\PHPDTS\Engine\Kernel\GameKernel::instance()->currentRoom();
}

/**
 * Return the active ActorRepository bound to the current RoomContext.
 *
 * @return \NMForce\PHPDTS\Engine\State\ActorRepository
 */
function engine_actor_repo()
{
    return \NMForce\PHPDTS\Engine\Kernel\GameKernel::instance()->actorRepository();
}

/**
 * Unwrap an ActorState, associative array reference, or null (defaulting to primaryActor / global $pdata)
 * into the underlying array reference without rebinding the caller's variable.
 *
 * @param array|\NMForce\PHPDTS\Engine\State\ActorState|null &$data
 * @return array
 */
function &engine_unwrap_actor_ref(&$data = null)
{
    if (!isset($data)) {
        $actor = engine_kernel()->primaryActor();
        if ($actor !== null) {
            return $actor->rawRef();
        }
        global $pdata;
        return $pdata;
    }
    if ($data instanceof \NMForce\PHPDTS\Engine\State\ActorState) {
        return $data->rawRef();
    }
    return $data;
}

/**
 * Return the active EventBus for the current request/tick.
 *
 * @return \NMForce\PHPDTS\Engine\Event\EventBus
 */
function engine_events()
{
    return \NMForce\PHPDTS\Engine\Kernel\GameKernel::instance()->events();
}

/**
 * Emit a domain event into the active EventBus.
 *
 * @param string               $type
 * @param string               $category
 * @param array<string, mixed> $payload
 * @param int|null             $actorPid
 * @return \NMForce\PHPDTS\Engine\Event\DomainEvent
 */
function engine_emit(string $type, string $category = 'actor', array $payload = [], ?int $actorPid = null)
{
    if ($actorPid === null) {
        $actor = engine_kernel()->primaryActor();
        if ($actor !== null && $actor->getPid() > 0) {
            $actorPid = $actor->getPid();
        } elseif (isset($GLOBALS['pid'])) {
            $actorPid = (int)$GLOBALS['pid'];
        }
    }
    return engine_events()->emitEvent($type, $category, $payload, $actorPid);
}

/**
 * Return the structured GameLogger (dual HTML `$GLOBALS['log']` + EventBus channel).
 */
function engine_log(): \NMForce\PHPDTS\Engine\Event\GameLogger
{
    return engine_kernel()->logger();
}
