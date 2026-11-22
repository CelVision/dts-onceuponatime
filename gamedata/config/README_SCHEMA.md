# Game Numeric & Loot Configuration Schema (`gamedata/config/`)

> M4.6 Normalized JSON Data Repository — Replaces 21 heterogeneous CSV/`<<<EOT` PHP cache files with 3 structured JSON domains featuring embedded `_schema_index` metadata and process-cached lookups in `ConfigRepository`.

## Files

| File | Domain | Absorbed Legacy Files (21 total) | Reader API (`ConfigRepository`) |
| --- | --- | --- | --- |
| `loot_pools_1.json` | Random loot / gacha / starter / box pools | `randomitem_1`, `randomequip_1`, `randomFS_1`, `randomFSW_1`, `random00_1`, `randomO1_1`, `randomWP_1`..`randomWF_1`, `box_1`, `present_1`, `fy_1`, `stitem_1`, `stwep_1` | `getLootPool($poolId, $cfg)`, `getTieredLootPool($poolId, $cfg)`, `drawRandomItem($poolId, $tier, $cfg)` |
| `shop_catalog_1.json` | Store purchasable inventory (`{$tablepre}shopitem`) | `shopitem_1` | `getShopCatalog($cfg)` |
| `special_craft_1.json` | Synchro, Overlay/XYZ, and weapon swap crafts | `synitem_1`, `overlay_1`, `wepchange_1` | `getSynchroRecipes($cfg)`, `getOverlayRecipes($cfg)`, `getWeaponChanges($cfg)` |

## Shared Type Reference (`ItemTuple`)

Every item entry across `flat_pools`, `tiered_pools`, `shop_catalog`, and craft results uses the canonical 5-field schema:

| Field | Type | Meaning | Common Codes / Examples |
| --- | --- | --- | --- |
| `itm` | `string` | Display item name | `"面包"`, `"移动PC"`, `"电子龙 ★5"` |
| `itmk` | `string` | Item category code | `WP`/`WK`/`WC`/`WG`/`WD`/`WF` (weapons), `DB`/`DH`/`DA`/`DF`/`A` (armor/accessory), `HH`/`HS`/`HB`/`PB`/`PH` (consumables/poisoned), `p0*`/`p1*`/`ps`/`ygo`/`fy`/`🎆B`/`🎆C` (gacha containers), `X`/`Y`/`Z`/`TO` (materials/special/traps) |
| `itme` | `int \| string` | Power / defense / heal / numeric effect value | `50`, `1200` |
| `itms` | `int \| string` | Stack count or durability (`"∞"` = infinite) | `1`, `15`, `"∞"` |
| `itmsk` | `string` | Packed attribute flag characters | `r` (rapidity/multi), `d` (explosive), `c` (critical), `Z` (immune/special), `j` (transformable via `wepchange`) |

## Mode Fallback (`gamecfg`)

- `ConfigRepository::resolveDataFile()` checks `gamedata/config/{domain}_{gamecfg}.json` first, then falls back to `gamedata/config/{domain}_1.json`.
- Notice `games` mode 2 (`gamecfg=2`) shares the base mode 1 loot/shop/craft tables unless a `{domain}_2.json` override is created.
