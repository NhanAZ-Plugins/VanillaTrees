# VanillaTrees

VanillaTrees adds Bedrock-inspired tree, giant fungus, mushroom and chorus growth to Axolotl-PM. It handles plant growth in-game and exposes placement methods for plugins that generate terrain.

## Features

- Grow trees from saplings, mangrove propagules and azaleas, including 2×2 forms where applicable.
- Support bone meal, soil and clearance checks, random growth ticks and tree decorations.
- Grow huge crimson and warped fungi and huge mushrooms.
- Provide seeded placement methods for integration with a world generator.

Growth timing, placement and decorations do not match every Bedrock behavior. See [Known limitations](docs/LIMITATIONS.md) for the current gaps.

## Requirements and installation

The plugin declares Axolotl-PM API `5.53.0` and targets PHP `8.4` with the `zlib` extension.

1. Copy [`build/VanillaTrees.phar`](build/VanillaTrees.phar) to the server's `plugins/` directory.
2. Restart the server. The default configuration is created in the plugin data directory.

Restart the server after replacing the plugin. Chunk workers initialize their block mappings at startup. A plugin reload is insufficient.

## Build and validation

The [GitHub Actions workflow](.github/workflows/build.yml) builds the PHAR with [DevTools latest](https://github.com/AxolotlBucketLabs/DevTools/releases/latest) and runs PHPStan at level `max` against the pinned Axolotl-PM source. Download the PHAR from the workflow run's artifacts.

For a local build, check out the DevTools `latest` tag outside this repository, install its Composer dependencies and set `DEVTOOLS_ROOT` to its directory. Run from the VanillaTrees root.

~~~powershell
php -d phar.readonly=0 "$env:DEVTOOLS_ROOT/bin/devtools.php" build --project=. --out=build --overwrite
~~~

See [Maintenance](docs/MAINTENANCE.md) for local PHPStan setup and release checks.

## Configuration

The default configuration enables bee nests, the bone-meal effect on saplings and extended leaf support.

~~~yaml
tree-decorations:
  bee-nests: true
effects:
  bone-meal-particles: true
leaf-support:
  extended: true
~~~

Set `bee-nests` to `false` to stop adding new nests. Existing blocks remain in place. Set `bone-meal-particles` to `false` to disable the plugin's bone-meal particle and sound event on saplings. The effect also occurs when an accepted use does not grow the tree. Normal growth requires no commands or permissions.

Set `leaf-support.extended` to `false` to use Axolotl-PM's normal leaf support checks in every world.

## Growth behavior

| Plant | Growth form |
| --- | --- |
| Oak | One sapling, with regular or branching forms |
| Spruce, jungle | One sapling or a 2×2 group |
| Birch, acacia, cherry, poplar | One sapling |
| Dark oak, pale oak | A 2×2 group |
| Mangrove | A planted propagule, with roots and hanging propagules |
| Azalea, flowering azalea | Bone meal grows a tree with rooted dirt below it |

Growth depends on the plant, soil, light and available space. A failed attempt leaves the plant in place. Ordinary saplings use random ticks, so growth has no fixed wall-clock duration.

Bone meal can grow huge fungi on matching nylium and huge mushrooms on suitable soil. Chorus grows through random ticks. See [Vanilla Bedrock plant behavior](docs/VANILLA_BEHAVIOR.md) for detailed rules and evidence.

## Leaf support

Natural leaves retain their nonpersistent block state. VanillaTrees extends the server's support check through face-connected leaves and rearms unsupported canopies after nearby wood or leaves are removed. This check also applies to natural leaves from other sources. Player-placed persistent leaves are never rearmed.

The check uses a bounded in-memory queue and does not require a database. Detached leaves cannot be associated with their original tree. See [Leaf support behavior](docs/VANILLA_BEHAVIOR.md#leaf-support) for limits and upgrade guidance, and [Performance measurements](docs/PERFORMANCE.md) for the placement comparison.

## World generation integration

VanillaTrees exposes placement transactions for callers that generate terrain. It does not replace the server's world generator. The caller selects the biome and position, ensures chunks are loaded and applies transactions in the intended order.

~~~php
$transaction = $plugin->getTreeGrower()->generateAt($world, $x, $y, $z, 'oak', 1, 'forest');
if($transaction !== null){
    $transaction->apply();
}
~~~

`generateAt()` derives a plugin seed from the world seed and position. Matching that seed does not guarantee the same placement as BDS. For feature-seed methods and placement details, see [Architecture](docs/ARCHITECTURE.md) and [Known limitations](docs/LIMITATIONS.md).

## Verification

The [controlled feature study](tests/bds/runs/2027-01-01-native-14-v26/summary.json) matched 480 of 480 held-out cases for each of 14 variants against BDS `1.26.71.1`, using shared feature RNG and positions within the captured volume. The study disabled random block ticks and a separate jungle vine decoration. It does not establish exact parity for independent natural growth or complete worlds.

The [selector study](tests/bds/runs/2027-01-01-selectors-v25/summary.json), [growth comparison](tests/bds/runs/2027-01-01-growth-holdout-v14/confirmation.json) and [runtime verification](tests/bds/runs/2027-01-01-runtime-network-v34/release-verification.json) cover separate parts of the implementation. The runtime report records the tested PHAR hash in its manifest.

The [network probe](tests/bds/runs/2027-01-01-runtime-network-v34/network-after.json) checks that chunk workers serialize all registered VanillaTrees block states like the main thread. This prevents plugin blocks from appearing as update placeholders in newly sent chunks.

The [particle probe](tests/bds/runs/2027-01-01-runtime-particles-v35/manifest.json) checks the bone-meal event and item consumption on the 2.3.0 PHAR with effects enabled and disabled. Client rendering and audio were not observed.

## Development and maintenance

- [Architecture](docs/ARCHITECTURE.md) explains the source layout and integration points.
- [Measurement methodology](docs/METHODOLOGY.md) describes the BDS studies and their scope.
- [Maintenance and troubleshooting](docs/MAINTENANCE.md) lists checks and steps for investigating differences.
- [Updating and releasing](docs/UPDATING.md) covers version changes and release verification.
- [Roadmap](docs/ROADMAP.md) records remaining work.
- [Upstream references](docs/UPSTREAM_REFERENCES.md) records the Helix and Unastar sources used for investigation.

BDS and runtime probes modify test worlds. Run them only on disposable installations as described in the maintenance and updating guides.

## References and licenses

The [Minecraft Tree](https://minecraft.wiki/w/Tree), [Sapling](https://minecraft.wiki/w/Sapling) and [Bone Meal](https://minecraft.wiki/w/Bone_meal) references provide background on plant behavior. The [Mojang Bedrock samples](https://github.com/Mojang/bedrock-samples) and [feature documentation](https://learn.microsoft.com/en-us/minecraft/creator/reference/content/featuresreference/examples/featuresintroduction) provide feature definitions and placement guidance.

Third-party license and notice files are in [`licenses/`](licenses/) and [`resources/third-party/`](resources/third-party/).
