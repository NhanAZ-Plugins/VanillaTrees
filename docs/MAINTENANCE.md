# Maintenance and troubleshooting

## Triage a report

Collect the plugin commit or PHAR hash, Axolotl-PM and PHP versions, BDS version if available, world seed, dimension, coordinates, plant, growth method, soil, light, nearby blocks and relevant logs. Record whether the tree came from a sapling or a world-generation caller. A screenshot helps identify the symptom. Save a minimal disposable reproduction with the expected and actual blocks and states.

| Symptom | First places to inspect |
| --- | --- |
| Sapling never grows | `TreeSapling`, `TreeGrower`, `TreeGrowthRules`, random ticks, light and 2×2 grouping. |
| Wrong height or branch shape | `SaplingFeatureSelector`, the relevant `Generation/Feature` class and the random draw order. |
| Wrong canopy or decorations | Feature code, `Generation/Shape`, model resources and decoration settings. |
| Leaves disappear before the wood is removed | Check `tree-leaves.sqlite3`, world folder names, whether the tree was recorded, and `TreeLeafController` decay and chunk-load handling. |
| Tree partly missing near a boundary | `NativeTreeGenerator::placeShape()`, loaded chunks, world bounds and replaceability. |
| Seeded world placement differs | Caller feature order, seed and salt, `FeatureSeeds`, offsets, biome rules and terrain. |
| Unknown block or startup failure | `Main` registration, class map, resource schema, server API and PHAR contents. |

For a discrepancy that resembles an upstream algorithm change, consult [Upstream references](UPSTREAM_REFERENCES.md). Compare the pinned Helix revision and the relevant Unastar source snapshot with the local implementation. Check BDS at the same version and position before attributing the mismatch to either upstream project.

## Reproduce and narrow the difference

1. Reproduce on a disposable world. Capture origin-relative block positions and states, including log axes and decorations. Check whether clipping, unloaded chunks or pre-existing blocks explain missing cells.
2. For a controlled feature, hold the seed, position and terrain constant. Compare RNG draws and the first differing decision. Inspect `FeatureRandom` and the feature-specific generator.
3. For natural growth, collect independent BDS and plugin samples under comparable conditions. Compare distributions against a BDS-versus-BDS baseline using `compare-growth-distributions.py`. Do not infer a seed mismatch from two independent trees.
4. For world generation, record the feature identifier, population and rule seed, draw offset and preceding placements. The plugin's `generateAt()` seed is independent of BDS seed derivation. Compare candidate selection separately from shape.
5. Add a focused regression fixture or probe. Preserve the original capture and record the hypothesis, scope and changed files.

## Validate a fix

Run the source checks and build a candidate PHAR from the project root.

~~~powershell
php tests/source-layout.php
php tests/leaf-support.php
php tests/generator.php
php tests/native-shapes.php > $null
php tests/cherry-crowns.php
php tests/chorus-shapes.php > $null
php tests/fungal-shapes.php > $null
php tests/model-validation.php
php tests/feature-fingerprint.php
php -d phar.readonly=0 "$env:DEVTOOLS_ROOT/bin/devtools.php" build --project=. --out=build --overwrite
~~~

The build follows the [DevTools](https://github.com/AxolotlBucketLabs/DevTools) `latest` tag. Set `DEVTOOLS_ROOT` to a checkout of that tag. The tested version is recorded in the runtime manifest. For local PHPStan, set `AXOLOTL_ROOT` to an Axolotl-PM source checkout at the workflow's pinned revision, and `VIRIONS_ROOT` to an existing directory for local virions. Install the DevTools locked dependencies and the Axolotl-PM Composer dependencies before running the commands below. Use Composer with scripts and plugins disabled for both checkouts.

~~~powershell
php "$env:DEVTOOLS_ROOT/bin/devtools-phpstan-config.php" --project=. --server="$env:AXOLOTL_ROOT" --virions="$env:VIRIONS_ROOT" --level=max --out="$env:TEMP/vanillatrees-phpstan.neon" --tmp-dir="$env:TEMP/vanillatrees-phpstan-cache"
php "$env:DEVTOOLS_ROOT/vendor/phpstan/phpstan/phpstan.phar" analyse -c "$env:TEMP/vanillatrees-phpstan.neon" --autoload-file="$env:AXOLOTL_ROOT/vendor/autoload.php" --memory-limit=2G
~~~

The workflow resolves the same server symbols and runs analysis before packaging. DevTools includes `src/` and `resources/` automatically. Additional runtime paths are listed in `devtools.yml`.

Replay affected frozen captures with the relevant comparator. For example:

~~~powershell
php tests/bds/instrumentation/compare-native-neighbors-v2.php tests/bds/runs/2027-01-01-native-14-v26/oak-spruce.json.gz C:\vt-runs\oak-spruce-check.json native --details
~~~

Compare the result with the stored report, including failures and block-state differences. Use a new independent holdout for changes fitted to existing data. Run the affected behavior and placement probes on a disposable Axolotl-PM server using the candidate PHAR.

When a fix changes an upstream-derived rule, record the source revision, affected files, local changes and BDS evidence. Follow [Updating](UPDATING.md) for dependency and packaged-worker changes.

## Evidence and rollback

`tests/bds/verify-release.py` checks frozen inputs, stored study results, runtime readback and the exact packaged PHAR. It does not rerun BDS or the runtime probe. The current PHAR hash must match the runtime manifest.

The [source layout migration record](../tests/bds/source-layout-migration.json) maps historical paths and hashes to the reorganized files. The [resource layout migration record](../tests/bds/resource-layout-migration.json) records subsequent path changes and the unchanged asset hashes. The [static analysis migration record](../tests/bds/static-analysis-migration.json) tracks subsequent source changes. Frozen inputs are checked against these records. Do not silently change historical manifests or expected scores to make a failing check pass.

Keep the last working PHAR and its matching source revision. If a release fails, stop the server, restore the previous compatible PHAR and configuration, and test on a world backup before reopening it. Back up production worlds before changing plugins that register block states.

Track unresolved behavior differences in [Known limitations](LIMITATIONS.md) and schedule follow-up work in the [Roadmap](ROADMAP.md).

## Leaf support checks

Run `php tests/leaf-support.php` with SQLite enabled. For a live check, build the [leaf probe](../tests/leaf-probe/build.php) to a new PHAR and load it alongside VanillaTrees on a disposable Axolotl-PM world. It modifies blocks and shuts down the server. Collect `leaf-probe-results.json` and record the probe source and PHAR hashes.

Back up the world and the plugin data directory together with the server stopped. SQLite may use WAL files while the server runs. Renaming a world changes its ownership key, so preserve the folder name when restoring a backup. Removing the database discards ownership records and leaves revert to normal server decay behavior.

## Chunk block display checks

If a tree displays update placeholders, compare the server's block state with its network state. Check the log for `VanillaTrees could not initialize chunk worker block mappings` and restart the server after installing a replacement PHAR.

Build the [network probe](../tests/network-probe/build.php) with `php -d phar.readonly=0 tests/network-probe/build.php C:\vt-runs\NetworkProbe.phar`. Load it alongside the candidate plugin on a disposable Axolotl-PM server with at least three async workers. It writes `network-probe-results.json` and shuts down the server. Each worker should report no failures and `chunk_matches` set to true. The probe compares state names, properties and serialized subchunks.
