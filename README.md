# VanillaTrees

VanillaTrees adds tree, giant fungus, mushroom and chorus growth to Axolotl-PM. The plugin is authored by NhanAZ and targets Axolotl-PM 5.53.0 with PHP 8.4.

## Installation

1. Build the PHAR or use `build/VanillaTrees.phar`.
2. Copy the PHAR to the server's `plugins/` directory.
3. Restart the server. The default configuration is written to the plugin data directory.

PHP requires zlib. Build from the project root with

~~~powershell
php -d phar.readonly=0 tools/build-phar.php
~~~

## Technical documentation

- [Architecture](docs/ARCHITECTURE.md)
- [Vanilla Bedrock plant behavior](docs/VANILLA_BEHAVIOR.md)
- [Known limitations](docs/LIMITATIONS.md)
- [Development roadmap](docs/ROADMAP.md)
- [Measurement and inference methodology](docs/METHODOLOGY.md)
- [Upstream algorithm references](docs/UPSTREAM_REFERENCES.md)
- [Maintenance and troubleshooting](docs/MAINTENANCE.md)
- [Updating and releasing](docs/UPDATING.md)

## Source layout

The public PHP namespace remains `VanillaTrees`. The class loader maps these names to the source directories and is registered by `Main.php`.

| Directory | Responsibility |
| --- | --- |
| `src/VanillaTrees/Block` | Custom blocks and tile data |
| `src/VanillaTrees/Decoration` | Tree decorations |
| `src/VanillaTrees/Generation/Feature` | Individual tree feature algorithms |
| `src/VanillaTrees/Generation/Shape` | Shape generation and model sampling |
| `src/VanillaTrees/Generation/Support` | Random streams and generation helpers |
| `src/VanillaTrees/Growth` | Growth rules, selection and block placement |
| `src/VanillaTrees/Worldgen` | World-generation selection and scatter rules |
| `src/VanillaTrees/Integration` | External engine integration |

## Configuration

The default configuration enables bee nests on eligible trees.

~~~yaml
tree-decorations:
  bee-nests: true
~~~

Set `bee-nests` to `false` to disable new nest decorations. Existing blocks are unaffected. The plugin registers the nest block and its tile data on Axolotl-PM.

## Tree growth

| Plant | Growth form |
| --- | --- |
| Oak | Single sapling, regular or branching tree |
| Spruce, jungle | Single sapling or 2×2 group |
| Birch, acacia, cherry, poplar | Single sapling |
| Dark oak, pale oak | 2×2 group |
| Mangrove | Propagule, roots, canopy and hanging propagules |
| Azalea, flowering azalea | Bone meal, with rooted dirt below the tree |

Growth checks soil, light and clearance. Dirt-family blocks, mud, moss and farmland are supported. Azalea and mangrove also accept clay. A failed attempt leaves the saplings in place. The selected shape and nearby blocks can affect placement.

Normal saplings use random ticks and a two-stage readiness state. Azaleas require bone meal. Mangrove propagules have separate growth rules. There is no fixed wall-clock growth time. Tick rates, loaded chunks, light and obstructions affect the wait. Growth probabilities and timing are approximations based on BDS observations.

The plugin also registers supporting blocks used by tree structures. Waterlogging and underwater growth are incomplete. Bee entities, creaking mobs and resin production are outside the plugin's scope.

## Fungi, mushrooms and chorus

| Plant | Behavior |
| --- | --- |
| Crimson and warped fungi | Bone meal can grow the corresponding huge fungus on matching nylium. |
| Red and brown mushrooms | Bone meal can grow the corresponding huge mushroom on suitable soil with sufficient clearance. |
| Chorus flower and plant | Chorus grows and branches on random ticks. Bone meal does not accelerate growth. |

Fungal placement, mushroom spread and chorus growth use observed BDS rules and procedural generators. Some timing and placement behavior remains approximate.

## World-generation integration

The plugin exposes placement transactions for callers that generate terrain. It does not replace the server's world generator. The caller is responsible for biome selection, loaded chunks, feature order and applying each transaction.

~~~php
$transaction = $plugin->getTreeGrower()->generateAt($world, $x, $y, $z, 'oak', 1, 'forest');
if($transaction !== null){ $transaction->apply(); }
~~~

`generateAt()` derives a deterministic plugin seed from the world seed and position. Its output does not guarantee the same placement as BDS. Explicit feature methods accept a feature seed and draw offset, including `generateSimpleFromFeatureSeed()`, `generateMegaFromFeatureSeed()` and `generateMangroveFromFeatureSeed()`.

The legacy forest integration exposes candidate selection and a shared random stream. The caller must apply successful transactions in order and handle separate decorations and failed placements.

## Verification

The [native-feature holdout](tests/bds/runs/2027-01-01-native-14-v26/summary.json) compares 14 variants against BDS 1.26.71.1. Each variant matched all 480 held-out chunks within the captured volume when the feature seed and position were shared. The metric covers the block types and states listed in the [feature specifications](tests/bds/instrumentation/native-feature-specs.json).

The test disables random block ticks and the independent jungle vine decoration. The [intervention report](tests/bds/runs/2027-01-01-jungle-vine-intervention/comparison.json) records the effect of that decoration. The tree feature's own vines remain enabled.

The [six selector holdouts](tests/bds/runs/2027-01-01-selectors-v25/summary.json) and [eight direct-feature replays](tests/bds/runs/2027-01-01-sapling-direct-v27) cover the sapling selectors. The replays use the frozen native-feature captures. These tests establish conditional feature parity within the measured volume. They do not establish per-tree parity for independent natural growth or full world-generation parity.

The [release verification](tests/bds/runs/2027-01-01-runtime-layout-v29/release-verification.json) records the tested PHAR and Axolotl-PM block readback. The [growth comparison](tests/bds/runs/2027-01-01-growth-holdout-v14/confirmation.json) compares independent natural and bone-meal samples at the population level.

Run the checks from the project root with a new report path.

~~~powershell
php tests/source-layout.php
php tests/generator.php
php tests/native-shapes.php > $null
php tests/cherry-crowns.php
php tests/chorus-shapes.php > $null
php tests/fungal-shapes.php > $null
python -B tests/bds/verify-release.py --output <new-release-report.json>
python -B tests/bds/verify-historical-documents.py
~~~

Release verification checks frozen input hashes and the exact PHAR tested by the runtime probe. The stored manifests retain their original paths and hashes. The source layout migration record maps historical inputs to their current locations and verifies their current content. Rebuild and rerun the runtime probe after changing the PHAR.

## Reproducing BDS tests

Use a disposable BDS installation and world. The probes change blocks and game rules and may open server ports. The native-feature runner expects a server directory containing `bedrock_server.exe`, the `OakVerify` behavior pack and the probe world pack configuration.

~~~powershell
python -B tests/bds/run-native-14-v26.py --source <bds-directory> --output <new-run-directory> --seed-base 674829319670421903 --workers 2
python -B tests/bds/run-selectors-v25.py --source <bds-directory> --output <new-selector-directory> --seed-base 674829319670421903 --workers 2
~~~

The [BedrockEngineeringSuite](https://github.com/NhanAZ/BedrockEngineeringSuite) setup script prepares the disposable collection environment. It requires PowerShell 7, Go and a local Suite checkout.

~~~powershell
./tests/bds/setup-native-training.ps1 -SuiteRoot <suite-checkout> -Root <new-install> -Go <go-executable>
~~~

The [runtime probe](tests/runtime-probe) clears a fixed test area and shuts down the server after writing its results. Use a disposable Axolotl-PM world with the spawn chunk and its eight neighbors generated. The reference world used chunks 15–17 on both axes.

~~~powershell
php -d phar.readonly=0 tests/runtime-probe/build.php <new-probe.phar>
~~~

Historical experiment notes are preserved in `tests/bds/historical-documentation.zip` for the original manifest hashes. Current usage and verification guidance are maintained in this README and the linked technical documentation.

## References and licenses

- [Minecraft tree reference](https://minecraft.wiki/w/Tree), [sapling reference](https://minecraft.wiki/w/Sapling) and [bone meal reference](https://minecraft.wiki/w/Bone_meal)
- [Mojang Bedrock samples](https://github.com/Mojang/bedrock-samples) and [feature placement documentation](https://learn.microsoft.com/en-us/minecraft/creator/reference/content/featuresreference/examples/featuresintroduction)
- [Pinned Helix feature data](https://github.com/helix-bedrock/helix-data/tree/224eb8d4d980d37ea191c221481918aaf88a62d6/data/files/vanilla/features)
- [Helix worldgen and Unastar references](docs/UPSTREAM_REFERENCES.md) with revision, usage and license notes

Third-party material retains its license and notice files under `licenses/` and `resources/third-party/`.
