# Architecture

## Scope

VanillaTrees is an Axolotl-PM plugin for tree, giant fungus, mushroom and chorus growth. It also exposes placement APIs for world-generation callers. It does not replace the server's terrain generator or reproduce an entire Bedrock world from a seed.

## Source map

| Location | Responsibility |
| --- | --- |
| `src/VanillaTrees/Main.php` | Registers blocks, serializers, parsers and listeners. It loads the packaged models and constructs the grower. |
| `src/VanillaTrees/NetworkBlockMappingTask.php` | Installs plugin block-state serializers in chunk workers. |
| `src/VanillaTrees/ClassLoader.php` | Maps public `VanillaTrees\*` class names to files. Add new classes to this map. |
| `src/VanillaTrees/Block` | Custom block state, placement, interaction and random-tick behavior. |
| `src/VanillaTrees/Growth` | Sapling grouping, soil rules, feature selection, growth and placement transactions, including fungal and chorus growth. |
| `src/VanillaTrees/Generation/Feature` | Individual tree feature algorithms and their random draws. |
| `src/VanillaTrees/Generation/Shape` | Shape dispatch, model sampling and older shape generators. |
| `src/VanillaTrees/Generation/Support` | Random streams, seed calculations, clearance and shared geometry helpers. |
| `src/VanillaTrees/Decoration` and `Worldgen` | Decorations, biome and scatter rules and legacy forest feature selection. |
| `src/VanillaTrees/Integration` | External engine integration code. Check the active call sites before changing it. |

The namespace stays `VanillaTrees` even when files live in subdirectories. Run `php tests/source-layout.php` after adding or moving a class. The PHAR builder also checks the class map.

The [upstream reference guide](UPSTREAM_REFERENCES.md) describes the pinned Helix worker, the Unastar research reference and their validation boundaries.

## Growth path

1. Block interaction or a random tick reaches the block's growth logic. Soil, light, readiness and grouping checks depend on the plant.
2. `TreeGrower` chooses the origin and width, then calls `NativeTreeGenerator`. Fungi and chorus have their own growers.
3. The selector and feature generators consume a random stream to choose height, branches, foliage and decorations. Model-backed paths load compressed resources from the PHAR.
4. The placement layer checks world bounds, loaded chunks and replaceability. It returns a block transaction or a failure. Grouped saplings are included in the transaction when growth succeeds.

Inspect `TreeSapling.php` and `TreeGrowthRules.php` for the current conditions. Growth timing is approximate and depends on server ticks and loaded chunks. A failed attempt can leave the sapling in place.

## Chunk network serialization

Axolotl-PM chunk workers have separate block-state serializers. The main thread captures the registered VanillaTrees states and submits a mapping task when each worker starts. The task registers serializers for those states before subsequent chunk tasks run. It passes scalar state descriptions between threads.

The mapping covers VanillaTrees blocks only. Restart the server after replacing the plugin because workers may cache network states. If a new block uses a property tag other than byte, integer or string, extend the mapping task and the network probe.

## World-generation callers

`Main::getTreeGrower()` exposes `generateAt()` and explicit feature-seed methods. `generateAt()` derives a stable plugin seed from the world seed, position, variant and salt. Its seed scheme is versioned in `TreeShapeGenerator::seedAt()` and does not establish BDS world parity.

~~~php
$transaction = $plugin->getTreeGrower()->generateAt($world, $x, $y, $z, 'oak', 1);
if($transaction !== null){
    $transaction->apply();
}
~~~

Callers own biome selection, chunk loading, placement order, decoration passes and handling failed transactions. Some legacy features share a random stream. Apply each successful transaction before planning the next feature. See the public methods in `TreeGrower.php` for supported variants and explicit stream offsets.

## Leaf ownership

`TreePlacementTransaction` records successful placements through `TreeLeafController`. Native sapling growth that replaces an existing server transaction is recorded after the growth event completes. `TreeLeafStore` persists positions in SQLite and `LeafSupportSearch` checks the loaded leaf network. The controller listens for decay and block changes and processes pending rechecks in batches.

World-generation callers must apply the returned transaction directly. Copying its blocks into another transaction bypasses the placement hook. Keep the plugin data directory with the corresponding world when backing up or moving a server.

## Resources and packaging

The resource layout separates runtime data from supporting artifacts.

| Path | Contents |
| --- | --- |
| `resources/config.yml` | Default server configuration |
| `resources/models/` | Compressed tree, feature and fungal models loaded by `Main::onEnable()` |
| `resources/tables/` | Sine table used by the fancy oak feature |
| `resources/engine/` | Platform-specific Helix worker archives and their checksums |
| `resources/third-party/` | Third-party licenses and notices |

Each model loader checks its expected schema. DevTools includes `resources/`, including the configuration, models, tables and worker archives. The additional license notices are included through `devtools.yml`.

Build with the DevTools CLI described in the README. Run the runtime probe on the resulting `build/VanillaTrees.phar` before release. The stored runtime report applies to the PHAR hash in its manifest. See [Maintenance](MAINTENANCE.md) and [Updating](UPDATING.md) for release checks.
