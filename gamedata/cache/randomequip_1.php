<?php
if(!defined('IN_GAME')) exit('Access Denied');
// @deprecated M4.6 Option B forwarding stub; canonical source: gamedata/config/loot_pools_1.json
require_once GAME_ROOT . './include/engine.inc.php';
$__cfgRepo = function_exists('engine_room') ? engine_room()->getConfigRepo() : new \NMForce\PHPDTS\Engine\Config\ConfigRepository(1);
$__tiered = $__cfgRepo->getTieredLootPool('randomequip', isset($GLOBALS['gamecfg']) ? $GLOBALS['gamecfg'] : 1);
foreach (($__tiered['tiers'] ?? array()) as $__tierName => $__items) {
    $__lines = array();
    foreach ($__items as $__entry) {
        $__lines[] = $__entry['itm'] . ',' . $__entry['itmk'] . ',' . $__entry['itme'] . ',' . $__entry['itms'] . ',' . $__entry['itmsk'] . ',';
    }
    ${$__tierName} = implode("\r\n", $__lines);
}
unset($__cfgRepo, $__tiered, $__tierName, $__items, $__lines, $__entry);
?>
